{{-- Payment page events from the apps, with their booking or shop order. Needs $rows (PaymentPageLogs::withContext), $when, and $showCustomer. --}}
@php
    $labels = \App\Services\Logging\PaymentPageLogs::LABELS;
    $problem = fn ($e) => in_array($e, \App\Services\Logging\PaymentPageLogs::PROBLEMS, true);
@endphp
@forelse ($rows as $l)
    @php $d = $l->d; @endphp
    <tr class="align-top hover:bg-slate-50/70" data-payment-log="{{ $l->event }}">
        <td class="px-4 py-2.5 whitespace-nowrap text-slate-600">{{ $when($l->client_time ?? $l->received_at) }}<div class="text-[10px] text-slate-400">received {{ $when($l->received_at) }}</div></td>
        <td class="px-4 py-2.5">
            <div class="font-bold {{ $problem($l->event) ? 'text-rose-700' : 'text-slate-700' }}">{{ $labels[$l->event] ?? $l->event }}</div>
            <div class="font-mono text-[10px] text-slate-400">{{ $l->event }}</div>
            @if (isset($d['outcome']))<div class="text-[11px] text-slate-500">Outcome: <b>{{ $d['outcome'] }}</b></div>@endif
        </td>
        <td class="px-4 py-2.5 text-slate-700 max-w-md">
            @if (! empty($d['url']))<div class="font-mono text-[11px] break-all">@if (! empty($d['method']))<span class="font-bold text-slate-500">{{ $d['method'] }}</span> @endif{{ $d['url'] }}</div>@endif
            @if (! empty($d['upgradedTo']))<div class="text-[11px] text-emerald-700">opened as <span class="font-mono break-all">{{ $d['upgradedTo'] }}</span></div>@endif
            @if (str_ends_with($l->event, 'http_error'))<div class="text-[11px]"><b>HTTP {{ $d['status'] ?? '?' }}</b> {{ $d['reason'] ?? '' }}</div>@endif
            @if (! empty($d['typeName']) || ! empty($d['type']))<div class="text-[11px]">Error: <b>{{ $d['typeName'] ?? $d['type'] }}</b>@if (! empty($d['type']) && ($d['typeName'] ?? null) !== $d['type']) <span class="text-slate-400">(code {{ $d['type'] }})</span>@endif</div>@endif
            @if (! empty($d['description']))<div class="text-[11px] text-rose-700">{{ $d['description'] }}</div>@endif
            @if (! empty($d['scheme']) && empty($d['host']))<div class="text-[11px]">Link type: <b>{{ $d['scheme'] }}</b></div>@endif
            @if (! empty($d['lastPage']))<div class="text-[10px] text-slate-400 mt-1">Last page loaded: <span class="font-mono break-all">{{ $d['lastPage'] }}</span></div>@endif
            <details class="mt-1"><summary class="text-[10px] text-navy cursor-pointer">full report</summary><pre class="mt-1 whitespace-pre-wrap text-[10px] text-slate-500">{{ json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre></details>
        </td>
        <td class="px-4 py-2.5 text-slate-600">
            @if ($l->flight)
                <a href="{{ route('admin.flight-bookings.show', $l->flight->booking_id) }}" class="font-mono font-bold text-navy hover:underline">{{ $l->flight->pnr }}</a>
                <div class="text-[11px]">{{ $l->flight->fop_code }} · {{ $l->flight->currency }} {{ number_format((float) $l->flight->amount, 2) }}</div>
                <div class="text-[11px]">Payment now: <b>{{ $l->flight->status }}</b></div>
            @elseif ($l->shop)
                <a href="{{ route('admin.shop.orders', ['search' => $l->shop->order_number]) }}" class="font-mono font-bold text-navy hover:underline">{{ $l->shop->order_number }}</a>
                <div class="text-[11px]">Shop payment now: <b>{{ $l->shop->status }}</b></div>
            @elseif (! empty($d['pnr']) || ! empty($d['order']))
                <span class="font-mono font-bold text-slate-700">{{ $d['pnr'] ?? $d['order'] }}</span>
            @else
                <span class="text-slate-300">—</span>
            @endif
            <div class="text-[10px] text-slate-400 mt-1">
                @if (! empty($d['kind'])){{ $d['kind'] === 'shop' ? 'Shop' : 'Flight' }} @endif
                @if (isset($d['amount']))· {{ $d['currency'] ?? '' }} {{ $d['amount'] }} @endif
                @if (isset($d['secondsOpen']))· open {{ $d['secondsOpen'] }}s @endif
                @if (! empty($d['popupOpen']))· bank pop-up open @endif
            </div>
            @if (! empty($d['payment']))<div class="font-mono text-[10px] text-slate-300">{{ \Illuminate\Support\Str::limit($d['payment'], 8, '') }}</div>@endif
        </td>
        <td class="px-4 py-2.5 text-slate-500"><a href="{{ route('admin.system-logs.index', ['tab' => 'app', 'search' => $l->device_id]) }}" class="font-mono hover:text-navy">{{ \Illuminate\Support\Str::limit($l->device_id, 12) }}</a><div>{{ $l->platform }} {{ $l->app_version }}</div><div class="font-mono text-[10px]">{{ $l->ip }}</div></td>
        @if ($showCustomer)
            <td class="px-4 py-2.5">@if ($l->customer_id)<a href="{{ route('admin.customers.show', $l->customer_id) }}" class="text-navy font-semibold">{{ $l->customer_email }}</a>@else<span class="text-slate-300">signed out / guest</span>@endif</td>
        @endif
    </tr>
@empty
    <tr><td colspan="{{ $showCustomer ? 6 : 5 }}" class="px-4 py-12 text-center text-slate-400">No payment page problems reported.</td></tr>
@endforelse
