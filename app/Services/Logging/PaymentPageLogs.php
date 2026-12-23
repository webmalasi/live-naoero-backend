<?php

namespace App\Services\Logging;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What the apps report about the secure payment page (flights and shop):
 * pages that failed to load, HTTP errors, plain-http links that had to be
 * upgraded, links no app could open, and payment checks that never got an
 * answer. Read from app_logs and tied back to the booking or shop order.
 */
class PaymentPageLogs
{
    /** Events that mean something went wrong on the payment page. */
    public const PROBLEMS = [
        'payment.page_error',
        'payment.page_http_error',
        'payment.popup_error',
        'payment.popup_http_error',
        'payment.http_upgraded',
        'payment.external_link_failed',
        'shop.payment_check_failed',
    ];

    /** Every payment page event, problems or not (the whole trail). */
    public const ALL = [
        ...self::PROBLEMS,
        'payment.page_opened',
        'payment.popup_opened',
        'payment.external_link',
        'payment.page_closed',
        'payment.finished',
        'payment.started',
    ];

    /** What each event means, for the admin panel. */
    public const LABELS = [
        'payment.page_error' => 'Page failed to load',
        'payment.page_http_error' => 'Page answered with an HTTP error',
        'payment.popup_error' => 'Bank pop-up failed to load',
        'payment.popup_http_error' => 'Bank pop-up answered with an HTTP error',
        'payment.http_upgraded' => 'Plain-http link opened over https',
        'payment.external_link_failed' => 'Link no app could open',
        'shop.payment_check_failed' => 'Shop payment result not received',
        'payment.page_opened' => 'Payment page opened',
        'payment.popup_opened' => 'Bank pop-up opened',
        'payment.external_link' => 'Link handed to another app',
        'payment.page_closed' => 'Payment page closed',
        'payment.finished' => 'Payment finished',
        'payment.started' => 'Payment started',
    ];

    /** @param  list<string>  $events */
    public static function query(array $events = self::PROBLEMS): Builder
    {
        return DB::table('app_logs as l')->select('l.*')->whereIn('l.event', $events);
    }

    /** The payment ids of a flight booking's payments. */
    public static function forBooking(string $bookingId, array $events = self::PROBLEMS): Builder
    {
        $ids = DB::table('booking_payments')->where('booking_id', $bookingId)->pluck('id')->map(fn ($id) => (string) $id)->all();

        return self::query($events)->whereIn('l.detail->payment', $ids ?: ['-']);
    }

    /**
     * Adds to each row its decoded detail and, through the payment id, the
     * flight booking (PNR, way of paying, payment status) or shop order.
     */
    public static function withContext(Collection $rows): Collection
    {
        $rows->each(function ($row) {
            $row->d = is_array($row->detail) ? $row->detail : (json_decode((string) $row->detail, true) ?: []);
        });
        $ids = $rows->map(fn ($r) => $r->d['payment'] ?? null)->filter(fn ($id) => is_string($id) && Str::isUuid($id))->unique()->values();
        $flights = $ids->isEmpty() ? collect() : DB::table('booking_payments')->whereIn('id', $ids)
            ->get(['id', 'pnr', 'booking_id', 'fop_code', 'status', 'amount', 'currency'])->keyBy(fn ($p) => (string) $p->id);
        $shop = $ids->isEmpty() ? collect() : DB::table('shop_payment_attempts as a')->join('shop_orders as o', 'o.id', '=', 'a.shop_order_id')
            ->whereIn('a.id', $ids)->get(['a.id', 'a.status', 'o.id as order_id', 'o.order_number'])->keyBy(fn ($p) => (string) $p->id);
        foreach ($rows as $row) {
            $id = $row->d['payment'] ?? null;
            $row->flight = is_string($id) ? $flights->get($id) : null;
            $row->shop = is_string($id) ? $shop->get($id) : null;
        }

        return $rows;
    }
}
