<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\Guests\GuestVisits;
use App\Services\Guests\IpLocations;
use App\Services\Support\Js;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Guest Visits: every hit on the website's /return-main, where guests open
 * their booking without signing in. Read only: records are never changed.
 */
class GuestVisitController extends Controller
{
    /** The visit's own location, or its IP's first for visits stored before locations. */
    private const LOCATION = 'coalesce(v.location_id, (select min(x.id) from guest_ip_locations x where x.ip = v.ip))';

    private const LOCATION_COLUMNS = ['l.city', 'l.region', 'l.country', 'l.country_code', 'l.latitude', 'l.longitude', 'l.isp', 'l.asn', 'l.build as location_build'];

    public function index(Request $request, GuestVisits $visits): View
    {
        // Up to the moment, not up to the last scheduled minute.
        try {
            $visits->import();
        } catch (Throwable $e) {
            report($e);
        }
        $rows = $this->filtered($request)->orderByDesc('v.visited_at')->orderByDesc('v.id')->paginate(50)->withQueryString();

        $day = Js::dbTime(CarbonImmutable::now()->subDay());
        $people = fn (string $since) => DB::table('guest_visits')->where('kind', 'page')->whereNotIn('device_type', ['bot', 'tool'])->where('visited_at', '>=', $since);
        $stats = [
            'Page opens, 24 h' => $people($day)->count(),
            'Visitors, 24 h' => $people($day)->distinct()->count('visitor_key'),
            'With a reference, 24 h' => $people($day)->whereNotNull('reference')->count(),
            'Page opens, 7 days' => $people(Js::dbTime(CarbonImmutable::now()->subDays(7)))->count(),
            'All records' => DB::table('guest_visits')->count(),
        ];
        $suspects = DB::table('guest_visits')->where('visited_at', '>=', $day)->whereNotNull('ip')->whereNotNull('reference')
            ->where('kind', '!=', 'redirect')->groupBy('ip')->havingRaw('count(distinct reference) >= ?', [GuestVisits::GUESSING])
            ->selectRaw('ip, count(distinct reference) as refs, count(*) as hits, max(visited_at) as last')->orderByDesc('refs')->limit(20)->get();

        // Where each suspect is, as its latest location says.
        $places = DB::table('guest_ip_locations')->whereIn('ip', $suspects->pluck('ip'))->orderBy('id')->get()->keyBy('ip');

        return view('admin.guest_visits.index', [
            'places' => $places, 'located' => app(IpLocations::class)->available(),
            'rows' => $rows, 'stats' => $stats, 'suspects' => $suspects, 'health' => $visits->health(),
            'kind' => $this->kind($request), 'kinds' => GuestVisits::KINDS, 'devices' => GuestVisits::DEVICES,
        ]);
    }

    public function show(int $visit): View
    {
        $v = DB::table('guest_visits as v')->leftJoin('guest_ip_locations as l', 'l.id', '=', DB::raw(self::LOCATION))
            ->where('v.id', $visit)->select('v.*')->addSelect(self::LOCATION_COLUMNS)->first();
        abort_unless($v, 404);
        $others = fn (string $column) => $v->{$column} === null || $v->{$column} === '' ? collect()
            : DB::table('guest_visits')->where($column, $v->{$column})->where('id', '!=', $v->id)
                ->orderByDesc('visited_at')->limit(20)->get();

        return view('admin.guest_visits.show', [
            'v' => $v,
            'params' => (array) json_decode($v->params, true),
            'details' => (array) json_decode($v->details, true),
            'booking' => $v->booking_id ? DB::table('bookings')->where('id', $v->booking_id)->first(['id', 'pnr', 'customer_id', 'customer_name', 'route']) : null,
            'related' => ['Same visitor (IP, browser and language)' => $others('visitor_key'), 'Same reference' => $others('reference'), 'Same IP address' => $others('ip')],
            'kinds' => GuestVisits::KINDS,
        ]);
    }

    /** Every time the guest page asked for a booking. */
    public function lookups(Request $request): View
    {
        $outcomes = ['found' => 'Shown', 'wrong_or_unknown' => 'Wrong or unknown', 'limited' => 'Too many tries', 'invalid' => 'Invalid input',
            'expired' => 'Trip ended', 'busy' => 'Airline busy', 'unavailable' => 'Airline unavailable', 'error' => 'Error'];
        $query = DB::table('guest_lookups as g')->leftJoin('guest_ip_locations as l', 'l.id', '=', 'g.location_id')->select('g.*')->addSelect(self::LOCATION_COLUMNS);
        if (is_string($request->input('outcome')) && isset($outcomes[$request->input('outcome')])) {
            $query->where('g.outcome', $request->input('outcome'));
        }
        if (is_string($request->input('search')) && ($search = trim($request->input('search'))) !== '') {
            $like = '%'.addcslashes(mb_strtolower($search), '\\%_').'%';
            $query->where(function ($q) use ($search, $like) {
                $q->where('g.ip', $search);
                foreach (['g.reference', 'g.pnr', 'g.surname', 'l.city', 'l.region', 'l.country', 'l.isp'] as $column) {
                    $q->orWhereRaw("lower(coalesce({$column}, '')) like ? escape '\\'", [$like]);
                }
            });
        }

        return view('admin.guest_visits.lookups', [
            'rows' => $query->orderByDesc('g.looked_up_at')->orderByDesc('g.id')->paginate(50)->withQueryString(),
            'outcomes' => $outcomes,
            'stats' => DB::table('guest_lookups')->where('looked_up_at', '>=', Js::dbTime(CarbonImmutable::now()->subDay()))->selectRaw('outcome, count(*) as n')->groupBy('outcome')->pluck('n', 'outcome'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        ActivityLog::log('export', 'Guest Visit Logs', 'Exported the guest visits log'.($request->getQueryString() ? ' ('.mb_substr(urldecode($request->getQueryString()), 0, 200).')' : ''));
        $columns = ['id', 'visited_at', 'kind', 'lookup_type', 'reference', 'surname', 'ip', 'city', 'region', 'country', 'latitude', 'longitude', 'isp', 'asn', 'port', 'device_type', 'device_brand', 'device_model', 'os', 'os_version',
            'browser', 'browser_version', 'language', 'method', 'scheme', 'host', 'url', 'status', 'bytes_sent', 'duration_ms', 'protocol', 'tls', 'referer',
            'forwarded_for', 'user_agent', 'visitor_key', 'pnr', 'source', 'visit_key', 'details'];

        return response()->streamDownload(function () use ($request, $columns) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $columns);
            foreach ($this->filtered($request)->orderByDesc('v.id')->lazyByIdDesc(500, 'v.id', 'id') as $row) {
                // Guests choose these texts: a spreadsheet must not run them as formulas.
                fputcsv($out, array_map(fn ($c) => preg_match('/^[=+\-@\t\r]/', (string) $row->{$c}) ? "'".$row->{$c} : $row->{$c}, $columns));
            }
            fclose($out);
        }, 'guest_visits_'.date('Y_m_d_His').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function kind(Request $request): string
    {
        $kind = (string) $request->input('kind', 'page');

        return $kind === 'all' || isset(GuestVisits::KINDS[$kind]) ? $kind : 'page';
    }

    private function filtered(Request $request): Builder
    {
        $kind = $this->kind($request);
        $text = fn (string $key) => is_string($request->input($key)) ? trim($request->input($key)) : '';
        $date = function (string $key) use ($text): ?CarbonImmutable {
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $text($key)) ? rescue(fn () => CarbonImmutable::parse($text($key), config('app.timezone')), null, false) : null;
        };
        $query = DB::table('guest_visits as v')->leftJoin('bookings as b', 'b.id', '=', 'v.booking_id')
            ->leftJoin('guest_ip_locations as l', 'l.id', '=', DB::raw(self::LOCATION))
            ->select('v.*', 'b.pnr as booking_pnr', 'b.customer_id as booking_customer_id')
            // The booking's PNR: ours, or the one the guest's lookup found for this reference.
            ->selectRaw('coalesce(b.pnr, (select g.pnr from guest_lookups g where g.reference = v.reference and g.pnr is not null order by g.id desc limit 1)) as pnr')->addSelect(self::LOCATION_COLUMNS)
            ->when($kind !== 'all', fn ($q) => $q->where('v.kind', $kind))
            ->when(in_array($text('device'), GuestVisits::DEVICES, true), fn ($q) => $q->where('v.device_type', $text('device')))
            ->when($text('device') === 'people', fn ($q) => $q->whereNotIn('v.device_type', ['bot', 'tool']))
            ->when($text('with') === 'reference', fn ($q) => $q->whereNotNull('v.reference'))
            ->when($date('from'), fn ($q, $from) => $q->where('v.visited_at', '>=', Js::dbTime($from)))
            ->when($date('to'), fn ($q, $to) => $q->where('v.visited_at', '<', Js::dbTime($to->addDay())));
        if (($search = $text('search')) !== '') {
            $like = '%'.addcslashes(mb_strtolower($search), '\\%_').'%';
            $query->where(function ($q) use ($search, $like) {
                $q->where('v.ip', $search)->orWhere('v.visitor_key', $search)->orWhere('v.visit_key', $search);
                foreach (['reference', 'surname', 'url', 'user_agent', 'referer'] as $column) {
                    $q->orWhereRaw("lower(coalesce(v.{$column}, '')) like ? escape '\\'", [$like]);
                }
                foreach (['city', 'region', 'country', 'isp'] as $column) {
                    $q->orWhereRaw("lower(coalesce(l.{$column}, '')) like ? escape '\\'", [$like]);
                }
            });
        }

        return $query;
    }
}
