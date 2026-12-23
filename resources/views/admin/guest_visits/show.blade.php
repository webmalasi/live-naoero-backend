@extends('layouts.admin')

@section('title', 'Guest Visit')

@section('content')
@php
    $when = fn ($t) => $t ? \Carbon\Carbon::parse($t)->timezone(config('app.timezone'))->format('j M Y, H:i:s') : '—';
    $show = fn ($x) => is_array($x) ? json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $x;
    $cards = [
        'Guest' => ['Reference' => $v->reference, 'Looked up by' => $v->lookup_type, 'Surname' => $v->surname, 'Came from' => $v->referer ?? 'Direct (no referrer)', 'Language' => $v->language, 'Visitor' => $v->visitor_key],
        'Device' => ['Type' => ucfirst($v->device_type), 'Brand' => $v->device_brand, 'Model' => $v->device_model, 'System' => trim("{$v->os} {$v->os_version}"), 'Browser' => trim("{$v->browser} {$v->browser_version}"), 'User agent' => $v->user_agent],
        'Connection' => ['IP address' => $v->ip, 'Nearest location (approximate)' => \App\Services\Guests\IpLocations::label($v), 'Coordinates (approximate)' => $v->latitude === null ? null : (float) $v->latitude.', '.(float) $v->longitude, 'Internet provider' => trim("{$v->isp} {$v->asn}"), 'Port' => $v->port, 'Protocol' => $v->protocol, 'Encryption' => $v->tls, 'Claimed forwarded for (not verified)' => $v->forwarded_for],
        'Request' => ['Result' => ($kinds[$v->kind] ?? $v->kind)." ({$v->status})", 'Method' => $v->method, 'Site' => $v->host ? "{$v->scheme}://{$v->host}" : null, 'Sent' => $v->bytes_sent === null ? null : number_format($v->bytes_sent).' bytes', 'Took' => $v->duration_ms === null ? null : "{$v->duration_ms} ms", 'Request id' => $v->visit_key, 'Recorded' => $v->source === 'live' ? 'Live' : 'Recovered from an older access log', 'Stored at' => $when($v->imported_at)],
    ];
@endphp
<div class="max-w-7xl mx-auto space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <div class="flex items-center gap-2 text-xs font-semibold text-ink-muted mb-1"><span>Access & Users</span><span>/</span><a href="{{ route('admin.guest-visits.index') }}" class="hover:text-navy">Guest Visit Logs</a></div>
            <h1 class="text-xl font-extrabold text-navy tracking-tight">Guest visit, {{ $when($v->visited_at) }}</h1>
            <p class="text-xs text-ink-muted mt-0.5 font-mono break-all">{{ $v->url }}</p>
        </div>
        <a href="{{ route('admin.guest-visits.index') }}" class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-navy hover:bg-slate-50">Back to Guest Visit Logs</a>
    </div>

    @if ($booking)
        <div class="naoero-card p-4 border-l-4 border-emerald-500 text-sm">The reference belongs to booking
            @if (\App\Services\Auth\AdminAccess::allows(auth()->user(), 'admin.flight-bookings.show'))
                <a class="font-mono font-bold text-navy underline" href="{{ route('admin.flight-bookings.show', $booking->id) }}">{{ $booking->pnr }}</a> {{ $booking->route }}, held by {{ $booking->customer_name ?? 'a registered customer' }}.
            @else
                <span class="font-mono font-bold">{{ $booking->pnr }}</span>.
            @endif
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        @foreach ($cards as $title => $lines)
            <div class="naoero-card overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100 text-sm font-extrabold text-navy">{{ $title }}</div>
                <table class="min-w-full text-xs">
                    @foreach ($lines as $label => $value)
                        <tr class="border-b border-slate-50"><td class="px-4 py-1.5 text-slate-500 align-top w-40">{{ $label }}</td><td class="px-4 py-1.5 font-semibold text-slate-800 break-all">{{ $value === null || $value === '' ? '—' : $value }}</td></tr>
                    @endforeach
                </table>
            </div>
        @endforeach
    </div>

    @foreach ($related as $title => $visits)
        @if ($visits->isNotEmpty())
            <div class="naoero-card overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100 text-sm font-extrabold text-navy">{{ $title }}: latest {{ $visits->count() }} other hits</div>
                <table class="min-w-full text-xs">
                    @foreach ($visits as $o)
                        <tr class="border-b border-slate-50">
                            <td class="px-4 py-1.5 whitespace-nowrap"><a class="text-navy font-bold underline" href="{{ route('admin.guest-visits.show', $o->id) }}">{{ $when($o->visited_at) }}</a></td>
                            <td class="px-4 py-1.5">{{ $kinds[$o->kind] ?? $o->kind }}</td><td class="px-4 py-1.5 font-mono break-all">{{ $o->reference ?? '—' }}</td><td class="px-4 py-1.5 break-all">{{ $o->surname ?? '—' }}</td>
                            <td class="px-4 py-1.5 font-mono">{{ $o->ip }}</td><td class="px-4 py-1.5">{{ ucfirst($o->device_type) }} · {{ $o->os }} · {{ $o->browser }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endif
    @endforeach

    @foreach (['Everything in the address' => $params, 'Everything the web server recorded' => array_filter($details, fn ($x) => $x !== '' && $x !== null)] as $title => $lines)
        <div class="naoero-card overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100 text-sm font-extrabold text-navy">{{ $title }}</div>
            <table class="min-w-full text-[11px]">
                @forelse ($lines as $name => $value)
                    <tr class="border-b border-slate-50"><td class="px-4 py-1.5 font-mono font-bold text-slate-600 align-top whitespace-nowrap">{{ $name }}</td><td class="px-4 py-1.5 font-mono text-slate-700 break-all">{{ $show($value) }}</td></tr>
                @empty
                    <tr><td class="px-4 py-4 text-slate-400">Nothing</td></tr>
                @endforelse
            </table>
        </div>
    @endforeach

    <div class="text-[10px] text-slate-400"><a href="https://db-ip.com" target="_blank" rel="noopener" class="underline">IP Geolocation by DB-IP</a>@if ($v->location_build), database of {{ $v->location_build }}@endif</div>

    <div class="naoero-card overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 text-sm font-extrabold text-navy">The log line as recorded</div>
        <pre class="p-4 text-[11px] text-slate-700 bg-slate-50 whitespace-pre-wrap break-all max-h-96 overflow-y-auto">{{ $v->raw }}</pre>
    </div>
</div>
@endsection
