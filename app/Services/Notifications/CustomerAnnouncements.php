<?php

namespace App\Services\Notifications;

use App\Services\Support\Js;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * General notifications (customer_announcements) staff send to every
 * customer. Each goes into every inbox as an 'announcement' notice (category
 * general), the same on the website and in the app:
 *
 * - when it goes live, to every customer at once, pushed to their phones
 *   (fanOut, from the DeliverAnnouncement job or the scheduler);
 * - to anyone who opens their inbox later while it is still live, accounts
 *   made since included (deliverTo; no push, they are looking at it).
 *
 * Editing it updates the notices already sent; switching it off, deleting
 * it or its end date passing takes it out of every inbox.
 */
class CustomerAnnouncements
{
    public function __construct(private readonly CustomerNotices $notices) {}

    public static function dedupeKey(int $announcementId): string
    {
        return "announcement:{$announcementId}";
    }

    /** Live now: switched on, started, not ended. */
    public static function live(): Builder
    {
        $now = Js::dbTime();

        return DB::table('customer_announcements')
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now));
    }

    /**
     * Puts every live announcement this customer has not had yet in their inbox.
     *
     * @return int how many were added
     */
    public function deliverTo(string $customerId, bool $push = false): int
    {
        $missing = self::live()
            ->whereNotExists(fn ($q) => $q->from('customer_announcement_deliveries as d')
                ->whereColumn('d.announcement_id', 'customer_announcements.id')->where('d.customer_id', $customerId))
            ->orderBy('id')
            ->get();
        $added = 0;
        foreach ($missing as $a) {
            $added += $this->deliver($a, $customerId, $push) ? 1 : 0;
        }

        return $added;
    }

    /**
     * Sends a live announcement to every active customer, pushed to their
     * phones when it says so. Runs once per announcement.
     *
     * @return int customers it was added for
     */
    public function fanOut(int $announcementId): int
    {
        $claimed = DB::table('customer_announcements')->where('id', $announcementId)->whereNull('fanned_out_at')
            ->update(['fanned_out_at' => Js::dbTime()]);
        $a = self::live()->where('id', $announcementId)->first();
        if (! $claimed || ! $a) {
            return 0;
        }
        $added = 0;
        DB::table('customers')->where('status', 'active')->select('id')->orderBy('id')
            ->chunk(500, function ($customers) use ($a, &$added) {
                foreach ($customers as $c) {
                    $added += $this->deliver($a, $c->id, (bool) $a->send_push) ? 1 : 0;
                }
            });

        return $added;
    }

    /** Live announcements that have not been sent to everyone yet (a later start date has come). */
    public function due(): array
    {
        return self::live()->whereNull('fanned_out_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Takes it out of every inbox; it may be sent again (switched back on). */
    public function withdraw(int $announcementId): int
    {
        DB::table('customer_announcement_deliveries')->where('announcement_id', $announcementId)->delete();
        DB::table('customer_announcements')->where('id', $announcementId)->update(['fanned_out_at' => null]);

        return DB::table('customer_notifications')->where('type', 'announcement')
            ->where('dedupe_key', self::dedupeKey($announcementId))->delete();
    }

    /** Announcements whose end date has passed leave the inboxes. */
    public function removeEnded(): int
    {
        $ended = DB::table('customer_announcements')->whereNotNull('ends_at')->where('ends_at', '<=', Js::dbTime())
            ->pluck('id');
        if ($ended->isEmpty()) {
            return 0;
        }

        return DB::table('customer_notifications')->where('type', 'announcement')
            ->whereIn('dedupe_key', $ended->map(fn ($id) => self::dedupeKey((int) $id))->all())->delete();
    }

    /** After an edit: the notices already sent show the new words and link. */
    public function refreshSent(object $a): int
    {
        return DB::table('customer_notifications')->where('type', 'announcement')
            ->where('dedupe_key', self::dedupeKey((int) $a->id))
            ->update(['title' => mb_substr($a->title, 0, 200), 'body' => mb_substr($a->body, 0, 2000), 'data' => Js::encode(self::data($a))]);
    }

    /** @return array{sent: int, read: int} */
    public function stats(int $announcementId): array
    {
        $row = DB::table('customer_notifications')->where('type', 'announcement')
            ->where('dedupe_key', self::dedupeKey($announcementId))
            ->selectRaw('count(*) as sent, count(read_at) as read')->first();

        return ['sent' => (int) ($row->sent ?? 0), 'read' => (int) ($row->read ?? 0)];
    }

    /** @return array<string, mixed> */
    private static function data(object $a): array
    {
        return array_filter([
            'announcementId' => (int) $a->id,
            // A page on our website ("/specials") is sent as its whole address, for the app.
            'url' => $a->link_url ? (str_starts_with($a->link_url, '/') ? rtrim((string) config('app.website_url'), '/').$a->link_url : $a->link_url) : null,
            'linkLabel' => $a->link_label ?: null,
        ], fn ($v) => $v !== null);
    }

    private function deliver(object $a, string $customerId, bool $push): bool
    {
        $claimed = DB::table('customer_announcement_deliveries')->insertOrIgnore([
            'announcement_id' => $a->id,
            'customer_id' => $customerId,
            'created_at' => Js::dbTime(),
        ]) > 0;
        if (! $claimed) {
            return false;
        }

        return $this->notices->send($customerId, 'announcement', (string) $a->title, (string) $a->body, self::data($a),
            dedupeKey: self::dedupeKey((int) $a->id), push: $push);
    }
}
