<?php

namespace App\Services\Admin;

use App\Models\User;
use App\Services\Auth\AdminAccess;
use App\Services\Flights\FlightConfigService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The figures on the admin dashboard, from what really happened: flight
 * bookings and their takings, shop sales, customers and the app, the
 * booking funnel, top routes and products, and what is waiting for staff.
 * Each part is shown only to staff who may open the screen behind it.
 */
class DashboardInsights
{
    /** Days are counted in Naoero time. */
    public const TIMEZONE = 'Pacific/Nauru';

    public const RANGES = [7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'];

    private const TICKETED = ['ticketed'];

    private const SHOP_PAID = ['paid', 'partially_refunded', 'refunded'];

    /** Places on the network, by airport code, for when Zenith has no name. */
    private const PLACES = [
        'INU' => 'Naoero', 'BNE' => 'Brisbane', 'NAN' => 'Nadi', 'SUV' => 'Suva', 'TRW' => 'Tarawa',
        'MAJ' => 'Majuro', 'PNI' => 'Pohnpei', 'KSA' => 'Kosrae', 'HIR' => 'Honiara', 'FUN' => 'Funafuti',
        'GUM' => 'Guam', 'KWA' => 'Kwajalein', 'CXI' => 'Kiritimati', 'POM' => 'Port Moresby',
    ];

    /** How many places the pie shows before the rest go into "Other". */
    private const PIE_SLICES = 7;

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, int $days): array
    {
        $days = array_key_exists($days, self::RANGES) ? $days : 30;
        $now = CarbonImmutable::now(self::TIMEZONE);
        $from = $now->startOfDay()->subDays($days - 1);
        $prevFrom = $from->subDays($days);
        $can = fn (string $route) => AdminAccess::allows($user, $route);

        $out = ['days' => $days, 'from' => $from, 'now' => $now, 'series' => $this->emptySeries($from, $days)];

        if ($can('admin.flight-bookings.index')) {
            $out['flights'] = $this->flights($from, $prevFrom, $now, $out['series']);
        }
        if ($can('admin.sales.index')) {
            $out['shop'] = $this->shop($from, $prevFrom, $out['series']);
        }
        if ($can('admin.customers.index')) {
            $out['customers'] = $this->customers($from, $prevFrom, $out['series']);
        }
        $out['attention'] = $this->attention($can);

        return $out;
    }

    /** @return array<string, array{label: string, bookings: int, flightRevenue: float, shopRevenue: float, signups: int}> */
    private function emptySeries(CarbonImmutable $from, int $days): array
    {
        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $from->addDays($i);
            $series[$d->toDateString()] = ['label' => $d->format('j M'), 'bookings' => 0, 'flightRevenue' => 0.0, 'shopRevenue' => 0.0, 'signups' => 0];
        }

        return $series;
    }

    private function day(mixed $at): string
    {
        return CarbonImmutable::parse($at, 'UTC')->timezone(self::TIMEZONE)->toDateString();
    }

    /** @return array<string, mixed> */
    private function flights(CarbonImmutable $from, CarbonImmutable $prevFrom, CarbonImmutable $now, array &$series): array
    {
        $rows = DB::table('bookings')->where('created_at', '>=', $prevFrom->utc())
            ->get(['status', 'total_amount', 'currency', 'route', 'source', 'passenger_count', 'created_at']);
        [$current, $previous] = $rows->partition(fn ($r) => CarbonImmutable::parse($r->created_at, 'UTC')->gte($from));
        $ticketed = $current->whereIn('status', self::TICKETED);
        $prevTicketed = $previous->whereIn('status', self::TICKETED);
        foreach ($ticketed as $r) {
            $key = $this->day($r->created_at);
            if (isset($series[$key])) {
                $series[$key]['bookings']++;
                $series[$key]['flightRevenue'] += (float) $r->total_amount;
            }
        }

        $routes = $ticketed->groupBy(fn ($r) => $r->route ?: 'Other')
            ->map(fn (Collection $g, $route) => ['route' => $route, 'bookings' => $g->count(), 'passengers' => (int) $g->sum('passenger_count'), 'revenue' => (float) $g->sum('total_amount')])
            ->sortByDesc('bookings')->take(5)->values()->all();
        $channels = $current->groupBy(fn ($r) => match ($r->source) {
            'app' => 'App',
            'account', 'website' => 'Website',
            'guest', 'reference' => 'Found by reference',
            default => ucfirst((string) ($r->source ?: 'Other')),
        })->map->count()->sortDesc()->all();

        $upcoming = DB::table('bookings')->whereIn('status', self::TICKETED)
            ->whereBetween('departure_at', [$now->utc(), $now->addDays(7)->utc()])
            ->orderBy('departure_at')->get(['pnr', 'route', 'departure_at', 'passenger_count', 'customer_name']);

        return [
            'revenue' => (float) $ticketed->sum('total_amount'),
            'prevRevenue' => (float) $prevTicketed->sum('total_amount'),
            'ticketed' => $ticketed->count(),
            'prevTicketed' => $prevTicketed->count(),
            'passengers' => (int) $ticketed->sum('passenger_count'),
            'created' => $current->count(),
            'expired' => $current->where('status', 'expired')->count(),
            'conversion' => $current->count() ? round($ticketed->count() / $current->count() * 100) : null,
            'prevConversion' => $previous->count() ? round($prevTicketed->count() / $previous->count() * 100) : null,
            'avgFare' => $ticketed->count() ? (float) $ticketed->avg('total_amount') : null,
            'currencies' => $ticketed->pluck('currency')->filter()->unique()->values()->all(),
            'routes' => $routes,
            'channels' => $channels,
            'upcomingCount' => $upcoming->count(),
            'upcomingPassengers' => (int) $upcoming->sum('passenger_count'),
            'upcoming' => $upcoming->take(5)->all(),
            'funnel' => $this->funnel($from),
            'destinations' => $this->destinations(),
            'recent' => DB::table('bookings')->latest('created_at')->take(6)->get(['id', 'pnr', 'status', 'route', 'total_amount', 'currency', 'customer_name', 'created_at'])->all(),
        ];
    }

    /**
     * Ticketed flights by the place they land, since the start: each leg of
     * a route like "BNE → INU → BNE" is one flight, to Naoero then Brisbane.
     *
     * @return array{total: int, slices: list<array{code: string, name: string, flights: int}>}
     */
    private function destinations(): array
    {
        $counts = [];
        foreach (DB::table('bookings')->whereIn('status', self::TICKETED)->whereNotNull('route')->pluck('route') as $route) {
            $stops = array_values(array_filter(array_map('trim', preg_split('/\s*(?:→|->|\/)\s*/u', strtoupper((string) $route)))));
            foreach (array_slice($stops, 1) as $code) {
                $counts[$code] = ($counts[$code] ?? 0) + 1;
            }
        }
        arsort($counts);
        $names = $this->placeNames(array_map('strval', array_keys($counts)));
        $slices = [];
        $other = 0;
        foreach ($counts as $code => $flights) {
            if (count($slices) < self::PIE_SLICES) {
                $slices[] = ['code' => (string) $code, 'name' => $names[$code] ?? (string) $code, 'flights' => $flights];
            } else {
                $other += $flights;
            }
        }
        if ($other > 0) {
            $slices[] = ['code' => '', 'name' => 'Other places', 'flights' => $other];
        }

        return ['total' => array_sum($counts), 'slices' => $slices];
    }

    /**
     * City names for airport codes, from the list above, then Zenith.
     *
     * @param  list<string>  $codes
     * @return array<string, string>
     */
    private function placeNames(array $codes): array
    {
        $names = array_intersect_key(self::PLACES, array_flip($codes));
        if (count($names) === count($codes)) {
            return $names;
        }
        try {
            $airports = app(FlightConfigService::class)->valueCodes('Airport');
            foreach ((array) ($airports['Codes'] ?? []) as $airport) {
                $code = (string) ($airport['Code'] ?? '');
                if (in_array($code, $codes, true) && ! isset($names[$code]) && is_string($airport['Label'] ?? null)) {
                    $names[$code] = $airport['Label'];
                }
            }
        } catch (Throwable) {
            // The code is shown when Zenith cannot be reached.
        }

        return $names;
    }

    /** From choosing flights to paying, in the app and on the website. */
    private function funnel(CarbonImmutable $from): array
    {
        $counts = DB::table('auth_events')->where('created_at', '>=', $from->utc())->where('success', true)
            ->whereIn('event', ['booking_prepare', 'booking_create', 'payment_start', 'payment_result'])
            ->groupBy('event')->selectRaw('event, count(*) as n')->pluck('n', 'event');
        $steps = [
            ['Flights chosen', (int) ($counts['booking_prepare'] ?? 0)],
            ['Booking made', (int) ($counts['booking_create'] ?? 0)],
            ['Went to pay', (int) ($counts['payment_start'] ?? 0)],
            ['Paid', (int) ($counts['payment_result'] ?? 0)],
        ];
        $top = max(1, $steps[0][1]);

        return array_map(fn ($s) => ['label' => $s[0], 'count' => $s[1], 'percent' => (int) round($s[1] / $top * 100)], $steps);
    }

    /** @return array<string, mixed> */
    private function shop(CarbonImmutable $from, CarbonImmutable $prevFrom, array &$series): array
    {
        $rows = DB::table('shop_orders')->whereIn('status', self::SHOP_PAID)->whereNotNull('paid_at')
            ->where('paid_at', '>=', $prevFrom->utc())
            ->get(['id', 'total', 'refunded_amount', 'paid_at', 'channel']);
        [$current, $previous] = $rows->partition(fn ($r) => CarbonImmutable::parse($r->paid_at, 'UTC')->gte($from));
        $net = fn (Collection $c) => (float) $c->sum(fn ($r) => (float) $r->total - (float) ($r->refunded_amount ?? 0));
        foreach ($current as $r) {
            $key = $this->day($r->paid_at);
            if (isset($series[$key])) {
                $series[$key]['shopRevenue'] += (float) $r->total - (float) ($r->refunded_amount ?? 0);
            }
        }
        $top = $current->isEmpty() ? [] : DB::table('shop_order_items')->whereIn('shop_order_id', $current->pluck('id'))
            ->groupBy('title')->selectRaw('title, sum(quantity) as qty, sum(line_total) as revenue')
            ->orderByDesc('qty')->limit(5)->get()->map(fn ($r) => ['title' => $r->title, 'qty' => (int) $r->qty, 'revenue' => (float) $r->revenue])->all();

        return [
            'revenue' => $net($current),
            'prevRevenue' => $net($previous),
            'orders' => $current->count(),
            'prevOrders' => $previous->count(),
            'avgOrder' => $current->count() ? $net($current) / $current->count() : null,
            'top' => $top,
            'channels' => $current->groupBy(fn ($r) => ucfirst((string) ($r->channel ?: 'other')))->map->count()->sortDesc()->all(),
            'recent' => DB::table('shop_orders')->latest('created_at')->take(6)->get(['id', 'order_number', 'status', 'total', 'currency', 'customer_name', 'created_at'])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function customers(CarbonImmutable $from, CarbonImmutable $prevFrom, array &$series): array
    {
        $signups = DB::table('customers')->where('created_at', '>=', $prevFrom->utc())->pluck('created_at');
        $current = 0;
        $previous = 0;
        foreach ($signups as $at) {
            if (CarbonImmutable::parse($at, 'UTC')->gte($from)) {
                $current++;
                $key = $this->day($at);
                if (isset($series[$key])) {
                    $series[$key]['signups']++;
                }
            } else {
                $previous++;
            }
        }
        $active = DB::table('auth_events')->where('event', 'login')->where('success', true)->where('created_at', '>=', $from->utc())
            ->whereNotNull('customer_id')->distinct()->count('customer_id');

        return [
            'total' => DB::table('customers')->where('status', 'active')->count(),
            'new' => $current,
            'prevNew' => $previous,
            'active' => $active,
            'withApp' => DB::table('customer_devices')->whereNotNull('customer_id')->distinct()->count('customer_id'),
            'failedLogins' => DB::table('auth_events')->where('event', 'login')->where('success', false)->where('created_at', '>=', $from->utc())->count(),
        ];
    }

    /**
     * What is waiting for someone, most urgent first; only what this person may open.
     *
     * @return list<array{label: string, count: int, route: string, tone: string, hint: string}>
     */
    private function attention(callable $can): array
    {
        $items = [
            ['Refund requests to decide', 'admin.refund-requests.index', 'rose', 'Customers waiting for a refund decision',
                fn () => DB::table('refund_requests')->whereIn('status', ['submitted', 'in_review'])->count()],
            ['Shop orders to send', 'admin.sales.index', 'amber', 'Paid, with goods to post',
                fn () => DB::table('shop_orders')->whereIn('status', self::SHOP_PAID)->where('item_types', 'like', '%merch%')
                    ->whereNull('shipped_at')->whereNull('delivered_at')->count()],
            ['Returns to handle', 'admin.sales.returns', 'amber', 'Requested, approved or received',
                fn () => DB::table('shop_return_requests')->whereIn('status', ['requested', 'approved', 'received'])->count()],
            ['Shop help requests', 'admin.sales.support', 'amber', 'Waiting for our reply',
                fn () => DB::table('shop_support_requests')->where('status', 'open')->count()],
            ['New enquiries', 'admin.inquiries.index', 'sky', 'Contact, charter, freight and feedback forms',
                fn () => DB::table('inquiries')->where('status', 'new')->count()],
            ['Account deletion requests', 'admin.customers.index', 'rose', 'Customers asking to close their account',
                fn () => DB::table('account_deletion_requests')->where('status', 'pending')->count()],
            ['Low stock', 'admin.inventory.index', 'amber', 'Variants at or below their low-stock level',
                fn () => DB::table('shop_product_variants')->where('is_active', true)->where('track_inventory', true)
                    ->whereRaw('(on_hand - reserved) <= coalesce(low_stock_threshold, 0)')->count()],
            ['Reviews without a reply', 'admin.sales.reviews', 'sky', 'Product reviews from the last 30 days',
                fn () => DB::table('shop_product_reviews')->where('status', 'published')->whereNull('staff_reply')->where('created_at', '>=', now()->subDays(30))->count()],
            ['New job applications', 'admin.job-applications.index', 'sky', 'Not looked at yet',
                fn () => DB::table('job_applications')->where('status', 'pending')->count()],
            ['Airline events that failed', 'admin.zenith-events.index', 'rose', 'Flight changes from Zenith not processed',
                fn () => DB::table('zenith_events')->where('status', 'failed')->count()],
        ];
        $out = [];
        foreach ($items as [$label, $route, $tone, $hint, $count]) {
            if (! $can($route)) {
                continue;
            }
            try {
                $n = (int) $count();
            } catch (Throwable) {
                continue;
            }
            $out[] = ['label' => $label, 'count' => $n, 'route' => $route, 'tone' => $tone, 'hint' => $hint];
        }
        usort($out, fn ($a, $b) => ($b['count'] > 0) <=> ($a['count'] > 0));

        return $out;
    }

    /** @return array{queued: int, failed: int} */
    public static function queue(): array
    {
        return [
            'queued' => Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0,
            'failed' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
        ];
    }

    /** Percentage change, or null when there is nothing to compare with. */
    public static function change(float|int|null $now, float|int|null $before): ?int
    {
        if ($now === null || $before === null || (float) $before === 0.0) {
            return null;
        }

        return (int) round(($now - $before) / $before * 100);
    }
}
