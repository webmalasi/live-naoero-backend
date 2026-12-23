@extends('layouts.admin')

@section('title', 'Guest Booking Lookups')

@section('content')
@php
    $when = fn ($v, $format = 'j M Y, H:i:s') => \Carbon\Carbon::parse($v)->timezone(config('app.timezone'))->format($format);
    $tags = ['found' => 'success', 'wrong_or_unknown' => 'failed', 'limited' => 'review', 'expired' => 'cancelled', 'invalid' => 'cancelled', 'busy' => 'pending', 'unavailable' => 'failed', 'error' => 'failed'];
    $field = 'rounded-xl border border-slate-200 px-3 py-2 text-sm';
@endphp
<div class="max-w-7xl mx-auto space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold text-ink-muted mb-1"><span>Access & Users</span><span>/</span><a href="{{ route('admin.guest-visits.index') }}" class="hover:text-navy">Guest Visit Logs</a></div>
            <h1 class="text-2xl font-extrabold text-navy tracking-tight">Guest booking lookups</h1>
            <p class="text-sm text-ink-muted mt-0.5">Every time the guest page asked for a booking, and what came of it. Records can't be edited or deleted.</p>
        </div>
        <a href="{{ route('admin.guest-visits.index') }}" class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-navy hover:bg-slate-50">Page hits</a>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        @foreach ($outcomes as $k => $label)
            <div class="naoero-card p-4"><div class="text-[10px] uppercase tracking-wider text-slate-500 mb-1">{{ $label }}, 24 h</div><div class="text-2xl font-extrabold text-navy">{{ $stats[$k] ?? 0 }}</div></div>
        @endforeach
    </div>

    <form method="GET" class="naoero-card p-4 grid grid-cols-1 md:grid-cols-4 gap-2.5">
        <input name="search" value="{{ is_string(request('search')) ? request('search') : '' }}" placeholder="Reference, PNR, surname, IP, city or country" class="md:col-span-2 {{ $field }}">
        <select name="outcome" class="{{ $field }}">
            <option value="">Any result</option>
            @foreach ($outcomes as $k => $label)<option value="{{ $k }}" @selected(request('outcome') === $k)>{{ $label }}</option>@endforeach
        </select>
        <button class="px-4 py-2 rounded-xl bg-navy text-white text-xs font-bold">Filter</button>
    </form>

    <div class="naoero-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500"><tr>
                    @foreach (['When', 'Looked up', 'Surname', 'Result', 'IP and place', 'Device', 'Details'] as $h)<th class="{{ $loop->first ? 'w-px pl-4 pr-2' : 'px-4' }} py-2.5 text-left whitespace-nowrap">{{ $h }}</th>@endforeach
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $r)
                        <tr class="align-top">
                            <td class="w-px pl-4 pr-2 py-2 whitespace-nowrap text-slate-600">{{ $when($r->looked_up_at, 'j M Y') }}<div class="text-[11px] text-slate-400">{{ $when($r->looked_up_at, 'H:i:s') }}</div><div class="text-[10px] text-slate-400">{{ $r->duration_ms }} ms</div></td>
                            <td class="px-4 py-2 font-mono font-bold text-navy whitespace-nowrap">{{ $r->reference ?? '—' }}<div class="text-[10px] font-normal text-slate-400">{{ $r->search_type }}</div>@if ($r->pnr && strcasecmp($r->pnr, (string) $r->reference) !== 0)<div class="text-[11px] font-bold text-emerald-600">PNR: {{ $r->pnr }}</div>@endif</td>
                            <td class="px-4 py-2 whitespace-nowrap">{{ $r->surname ?? '—' }}</td>
                            <td class="px-4 py-2">@include('admin.sales._tag', ['tag' => $tags[$r->outcome] ?? 'info', 'text' => $outcomes[$r->outcome] ?? $r->outcome])<div class="text-[10px] text-slate-500 mt-1 max-w-[14rem]">{{ $r->reason }}</div></td>
                            <td class="px-4 py-2"><span class="font-mono">{{ $r->ip ?? '—' }}</span><div class="text-[11px] font-semibold text-slate-600">{{ \App\Services\Guests\IpLocations::label($r) ?? 'Location unknown' }}</div><div class="text-[10px] text-slate-400">{{ $r->isp }}</div></td>
                            <td class="px-4 py-2">{{ ucfirst($r->device_type) }}<div class="text-[10px] text-slate-500">{{ trim("{$r->device_brand} {$r->device_model} {$r->os} {$r->os_version}") }}</div><div class="text-[10px] text-slate-400">{{ trim("{$r->browser} {$r->browser_version}") }} {{ $r->language }}</div></td>
                            <td class="px-4 py-2 max-w-xs"><details><summary class="cursor-pointer font-bold text-navy">Everything</summary><dl class="mt-1 text-[10px] text-slate-600 break-all">
                                @foreach (['Request id' => $r->request_id, 'Status' => $r->status, 'Origin' => $r->origin, 'Referrer' => $r->referer, 'User agent' => $r->user_agent] + (array) json_decode($r->client, true) + (array) json_decode($r->headers, true) as $k => $v)
                                    @if ($v !== null && $v !== '')<div><b>{{ $k }}:</b> {{ is_bool($v) ? ($v ? 'yes' : 'no') : $v }}</div>@endif
                                @endforeach
                            </dl></details></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-12 text-center text-slate-400">No lookups.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-slate-100">{{ $rows->links() }}</div>
        <div class="px-4 pb-3 text-[10px] text-slate-400">Locations are approximate. <a href="https://db-ip.com" target="_blank" rel="noopener" class="underline">IP Geolocation by DB-IP</a></div>
    </div>
</div>
@endsection
