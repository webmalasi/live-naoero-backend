@extends('layouts.admin')

@section('title', 'Guest Visit Logs')

@section('content')
@php
    $local = fn ($v) => \Carbon\Carbon::parse($v)->timezone(config('app.timezone'));
    $day = fn ($v) => $local($v)->format('j M Y');
    $time = fn ($v) => $local($v)->format('H:i:s');
    $when = fn ($v) => $v ? \Carbon\Carbon::parse($v)->timezone(config('app.timezone'))->format('j M Y, H:i:s') : '—';
    $stale = ! $health['imported_at'] || \Carbon\Carbon::parse($health['imported_at'])->lt(now()->subMinutes(10));
    $field = 'rounded-xl border border-slate-200 px-3 py-2 text-sm';
@endphp
<div class="max-w-7xl mx-auto space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold text-ink-muted mb-1"><span>Access & Users</span><span>/</span><span class="text-navy font-bold">Guest Visit Logs</span></div>
            <h1 class="text-2xl font-extrabold text-navy tracking-tight">Guest Visit Logs</h1>
            <p class="text-sm text-ink-muted mt-0.5">Every hit on the website's /return-main, where guests open their booking without signing in. Times in {{ config('app.timezone') }}. Records can't be edited or deleted.</p>
        </div>
        <a href="{{ route('admin.guest-visits.lookups') }}" class="ml-auto px-4 py-2 rounded-xl bg-navy text-white text-xs font-bold">Booking lookups</a>
        @canroute('admin.guest-visits.export')
            <a href="{{ route('admin.guest-visits.export', request()->except('page')) }}" class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-navy hover:bg-slate-50">Export CSV</a>
        @endcanroute
    </div>

    @if (! $health['file'])
        <div class="naoero-card p-4 border-l-4 border-rose-500 text-sm text-rose-800"><b>The web server's log can't be read,</b> so new hits are not arriving here. Check nginx and storage/guest-visits on the server.</div>
    @elseif ($stale || $health['waiting'] > 1048576)
        <div class="naoero-card p-4 border-l-4 border-amber-500 text-sm text-amber-900"><b>Reading the log is behind.</b> Hits are still being recorded ({{ number_format($health['waiting']) }} bytes waiting); last read {{ $when($health['imported_at']) }}.</div>
    @endif

    <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
        @foreach ($stats as $label => $n)
            <div class="naoero-card p-4"><div class="text-[10px] uppercase tracking-wider text-slate-500 mb-1">{{ $label }}</div><div class="text-2xl font-extrabold text-navy">{{ number_format($n) }}</div></div>
        @endforeach
    </div>

    @if ($suspects->isNotEmpty())
        <div class="naoero-card p-4 border-l-4 border-rose-500 space-y-2">
            <div class="text-sm font-extrabold text-rose-800">Possible guessing: one IP tried many different references in the last 24 hours</div>
            @foreach ($suspects as $s)
                <div class="text-xs text-slate-700"><a class="font-mono font-bold text-navy underline" href="{{ route('admin.guest-visits.index', ['kind' => 'all', 'search' => $s->ip]) }}">{{ $s->ip }}</a> @if (isset($places[$s->ip]))({{ \App\Services\Guests\IpLocations::label($places[$s->ip]) ?? 'location unknown' }})@endif: {{ $s->refs }} references, {{ $s->hits }} hits, last {{ $when($s->last) }}</div>
            @endforeach
        </div>
    @endif

    <form method="GET" class="naoero-card p-4 grid grid-cols-1 md:grid-cols-4 gap-2.5">
        <input name="search" value="{{ is_string(request('search')) ? request('search') : '' }}" placeholder="Reference, surname, IP, city, country, URL or browser" class="md:col-span-2 {{ $field }}">
        <select name="kind" class="{{ $field }}">
            <option value="all" @selected($kind === 'all')>Every hit</option>
            @foreach ($kinds as $k => $label)<option value="{{ $k }}" @selected($kind === $k)>{{ $label }}</option>@endforeach
        </select>
        <select name="device" class="{{ $field }}">
            <option value="">Any device</option>
            <option value="people" @selected(request('device') === 'people')>No bots or tools</option>
            @foreach ($devices as $d)<option value="{{ $d }}" @selected(request('device') === $d)>{{ ucfirst($d) }}</option>@endforeach
        </select>
        <label class="text-xs text-slate-500">From <input type="date" name="from" value="{{ is_string(request('from')) ? request('from') : '' }}" class="w-full {{ $field }}"></label>
        <label class="text-xs text-slate-500">To <input type="date" name="to" value="{{ is_string(request('to')) ? request('to') : '' }}" class="w-full {{ $field }}"></label>
        <label class="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="with" value="reference" @checked(request('with') === 'reference')> Only with a reference</label>
        <button class="px-4 py-2 rounded-xl bg-navy text-white text-xs font-bold">Filter</button>
    </form>

    <div class="naoero-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500"><tr>
                    @foreach (['When', 'Looked up', 'Surname', 'IP address', 'Device', 'Browser', 'Came from', 'Result', ''] as $h)<th class="{{ $loop->first ? 'w-px pl-4 pr-2' : 'px-4' }} py-2.5 text-left whitespace-nowrap">{{ $h }}</th>@endforeach
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $r)
                        <tr class="align-top hover:bg-slate-50/70">
                            <td class="w-px pl-4 pr-2 py-2 whitespace-nowrap text-slate-600">{{ $day($r->visited_at) }}<div class="text-[11px] text-slate-400">{{ $time($r->visited_at) }}</div>@if ($r->source !== 'live')<div class="text-[10px] text-slate-400">recovered from older log</div>@endif</td>
                            <td class="px-4 py-2"><div class="font-mono font-bold text-navy whitespace-nowrap">{{ $r->reference ?? '—' }}</div>
                                <div class="text-[10px] text-slate-400">{{ $r->lookup_type }}</div>
                                @if ($r->pnr && strcasecmp($r->pnr, (string) $r->reference) !== 0)<div class="font-mono text-[11px] font-bold text-emerald-600 whitespace-nowrap">PNR: {{ $r->pnr }}</div>@endif</td>
                            <td class="px-4 py-2 text-slate-700 whitespace-nowrap">{{ $r->surname ?? '—' }}</td>
                            <td class="px-4 py-2 font-mono text-slate-700 whitespace-nowrap">{{ $r->ip ?? '—' }}
                                @if ($r->ip)<div class="font-sans text-[11px] font-semibold text-slate-600 whitespace-normal min-w-[9rem]">{{ \App\Services\Guests\IpLocations::label($r) ?? 'Location unknown' }}</div>@endif
                                @if ($r->isp)<div class="font-sans text-[10px] text-slate-400 whitespace-normal">{{ $r->isp }}</div>@endif</td>
                            <td class="px-4 py-2"><div class="font-bold text-slate-700">{{ ucfirst($r->device_type) }}</div><div class="text-[10px] text-slate-500">{{ trim("{$r->device_brand} {$r->device_model}") }} {{ trim("{$r->os} {$r->os_version}") }}</div></td>
                            <td class="px-4 py-2 text-slate-600">{{ $r->browser ?? '—' }} <span class="text-[10px] text-slate-400">{{ $r->browser_version }}</span><div class="text-[10px] text-slate-400">{{ $r->language }}</div></td>
                            <td class="px-4 py-2 text-slate-500 max-w-[12rem] break-all">{{ \Illuminate\Support\Str::limit($r->referer ?? 'Direct', 60) }}</td>
                            <td class="px-4 py-2 whitespace-nowrap">{{ $kinds[$r->kind] ?? $r->kind }}<div class="text-[10px] text-slate-400">{{ $r->method }} {{ $r->status }}</div></td>
                            <td class="px-4 py-2 text-right"><a href="{{ route('admin.guest-visits.show', $r->id) }}" class="px-2.5 py-1 rounded-lg border border-slate-200 text-[11px] font-bold text-navy hover:bg-slate-50">Details</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-4 py-12 text-center text-slate-400">No hits match.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-slate-100">{{ $rows->links() }}</div>
        <div class="px-4 pb-3 text-[10px] text-slate-400">@unless ($located)<b class="text-rose-700">The location database is missing: run naoero:geoip-update.</b> @endunless Locations are approximate (the provider's nearest city; a VPN shows the VPN's). <a href="https://db-ip.com" target="_blank" rel="noopener" class="underline">IP Geolocation by DB-IP</a></div>
    </div>
</div>
@endsection
