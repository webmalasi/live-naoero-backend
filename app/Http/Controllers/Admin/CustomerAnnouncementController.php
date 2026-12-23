<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\DeliverAnnouncement;
use App\Models\ActivityLog;
use App\Services\Notifications\CustomerAnnouncements;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Customer Notifications: general notifications sent to every customer's
 * inbox on the website and in the app (and pushed to their phones), with
 * how many received and read each one. See CustomerAnnouncements.
 */
class CustomerAnnouncementController extends Controller
{
    public function __construct(private readonly CustomerAnnouncements $announcements) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search'));
        $rows = DB::table('customer_announcements')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(title) like ?', ['%'.mb_strtolower($search).'%'])
                ->orWhereRaw('lower(body) like ?', ['%'.mb_strtolower($search).'%'])))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();
        $rows->getCollection()->transform(function ($a) {
            $a->stats = $this->announcements->stats((int) $a->id);
            $a->state = self::state($a);

            return $a;
        });

        $since = now()->subDays(30);
        $customers = DB::table('customers')->where('status', 'active')->count();
        $stats = [
            'customers' => $customers,
            'live' => CustomerAnnouncements::live()->count(),
            'sent30' => DB::table('customer_notifications')->where('type', 'announcement')->where('created_at', '>=', $since)->count(),
            'read30' => DB::table('customer_notifications')->where('type', 'announcement')->where('created_at', '>=', $since)->whereNotNull('read_at')->count(),
            'phones' => DB::table('customer_devices')->whereNotNull('customer_id')->whereNotNull('push_token')->whereNull('token_invalid_at')
                ->where('notifications_enabled', true)->where('push_enabled', true)->distinct()->count('customer_id'),
        ];

        return view('admin.announcements.index', ['announcements' => $rows, 'stats' => $stats, 'search' => $search]);
    }

    public function create(): View
    {
        return view('admin.announcements.form', ['announcement' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validated($request);
        $id = DB::table('customer_announcements')->insertGetId($input + [
            'created_by' => $request->user()?->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        ActivityLog::log('created', 'announcement', "Created the customer notification \"{$input['title']}\"");
        $this->sendIfLive($id);

        return redirect()->route('admin.announcements.index')->with('success', $this->sentMessage($id, 'Notification saved.'));
    }

    public function edit(int $announcement): View
    {
        $row = DB::table('customer_announcements')->where('id', $announcement)->first() ?? abort(404);
        $row->stats = $this->announcements->stats((int) $row->id);

        return view('admin.announcements.form', ['announcement' => $row]);
    }

    public function update(Request $request, int $announcement): RedirectResponse
    {
        $before = DB::table('customer_announcements')->where('id', $announcement)->first() ?? abort(404);
        $input = $this->validated($request);
        DB::table('customer_announcements')->where('id', $announcement)->update($input + ['updated_at' => now()]);
        $after = DB::table('customer_announcements')->where('id', $announcement)->first();
        if (! $after->is_active) {
            $this->announcements->withdraw($announcement);
        } else {
            $this->announcements->refreshSent($after);
            $this->sendIfLive($announcement);
        }
        ActivityLog::log('updated', 'announcement', "Updated the customer notification \"{$after->title}\"".($before->is_active && ! $after->is_active ? ', switched off' : ''));

        return redirect()->route('admin.announcements.index')->with('success', $this->sentMessage($announcement, 'Notification updated. Inboxes that have it show the new version.'));
    }

    /** Switches it on (sent to everyone again) or off (taken out of every inbox). */
    public function toggle(int $announcement): RedirectResponse
    {
        $row = DB::table('customer_announcements')->where('id', $announcement)->first() ?? abort(404);
        $on = ! $row->is_active;
        DB::table('customer_announcements')->where('id', $announcement)->update(['is_active' => $on, 'updated_at' => now()]);
        if ($on) {
            $this->sendIfLive($announcement);
        } else {
            $this->announcements->withdraw($announcement);
        }
        ActivityLog::log('updated', 'announcement', ($on ? 'Switched on' : 'Switched off')." the customer notification \"{$row->title}\"");

        return back()->with('success', $on ? $this->sentMessage($announcement, 'Switched on.') : 'Switched off and taken out of every inbox.');
    }

    public function destroy(int $announcement): RedirectResponse
    {
        $row = DB::table('customer_announcements')->where('id', $announcement)->first() ?? abort(404);
        $this->announcements->withdraw($announcement);
        DB::table('customer_announcements')->where('id', $announcement)->delete();
        ActivityLog::log('deleted', 'announcement', "Deleted the customer notification \"{$row->title}\"");

        return redirect()->route('admin.announcements.index')->with('success', 'Deleted and taken out of every inbox.');
    }

    /** live / scheduled / ended / off */
    public static function state(object $a): string
    {
        if (! $a->is_active) {
            return 'off';
        }
        if ($a->ends_at && Carbon::parse($a->ends_at)->isPast()) {
            return 'ended';
        }
        if ($a->starts_at && Carbon::parse($a->starts_at)->isFuture()) {
            return 'scheduled';
        }

        return 'live';
    }

    private function sendIfLive(int $id): void
    {
        if (CustomerAnnouncements::live()->where('id', $id)->whereNull('fanned_out_at')->exists()) {
            DeliverAnnouncement::dispatch($id);
        }
    }

    private function sentMessage(int $id, string $saved): string
    {
        $a = DB::table('customer_announcements')->where('id', $id)->first();

        return match (self::state($a)) {
            'live' => $saved.' It is being sent to every customer now'.($a->send_push ? ', with a phone notification.' : '.'),
            'scheduled' => $saved.' It will be sent on '.Carbon::parse($a->starts_at)->timezone(config('app.timezone'))->format('j M Y, H:i').'.',
            default => $saved,
        };
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $input = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:2000'],
            'link_url' => ['nullable', 'string', 'max:500', 'regex:/^(https?:\/\/|\/)/i'],
            'link_label' => ['nullable', 'string', 'max:60'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ], [
            'link_url.regex' => 'The link starts with https:// or with / for a page on our website (for example /specials).',
            'ends_at.after' => 'The end must be after the start.',
        ]);

        return [
            'title' => trim($input['title']),
            'body' => trim($input['body']),
            'link_url' => filled($input['link_url'] ?? null) ? trim($input['link_url']) : null,
            'link_label' => filled($input['link_label'] ?? null) ? trim($input['link_label']) : null,
            'send_push' => $request->boolean('send_push'),
            'is_active' => $request->boolean('is_active'),
            'starts_at' => filled($input['starts_at'] ?? null) ? Carbon::parse($input['starts_at'], config('app.timezone'))->utc() : null,
            'ends_at' => filled($input['ends_at'] ?? null) ? Carbon::parse($input['ends_at'], config('app.timezone'))->utc() : null,
        ];
    }
}
