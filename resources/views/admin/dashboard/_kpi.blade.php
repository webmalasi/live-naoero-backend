{{-- A key figure: the value, its change on the period before, and a small line of the period's days. --}}
@php
    $values = $values ?? [];
    $max = max(1, max($values ?: [0]));
    $n = max(1, count($values) - 1);
    $pts = collect($values)->values()->map(fn ($v, $k) => round($k / $n * 100, 2).','.round(28 - ($v / $max) * 26, 2))->implode(' ');
    $change = $change ?? null;
    $points = $points ?? null;
    $shown = $points ?? $change;
@endphp
<div class="naoero-card p-5 bg-white border border-slate-200 hover:shadow-md transition-shadow">
    <div class="flex items-center justify-between">
        <p class="text-[11px] font-black uppercase tracking-wider text-slate-500">{{ $label }}</p>
        <span class="w-8 h-8 rounded-xl {{ $iconClass }} flex items-center justify-center" aria-hidden="true">{{ $icon }}</span>
    </div>
    <p class="mt-2 text-3xl font-black text-navy tabular-nums">{{ $value }}</p>
    <div class="mt-1 flex items-center gap-1">
        @if ($shown === null)
            <span class="text-[11px] font-bold text-slate-400">No earlier figure to compare</span>
        @else
            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[11px] font-black {{ $shown === 0 ? 'bg-slate-100 text-slate-600' : ($shown > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700') }}">
                {{ $shown > 0 ? '▲' : ($shown < 0 ? '▼' : '•') }} {{ abs($shown) }}{{ $points !== null ? ' pts' : '%' }}
            </span>
            <span class="text-[11px] text-slate-400">vs the {{ $days }} days before</span>
        @endif
    </div>
    @if ($pts !== '')
        <svg viewBox="0 0 100 30" preserveAspectRatio="none" class="mt-2 w-full h-10" aria-hidden="true">
            <polygon fill="{{ $color }}" opacity=".08" points="0,30 {{ $pts }} 100,30"/>
            <polyline fill="none" stroke="{{ $color }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" points="{{ $pts }}"/>
        </svg>
    @endif
    <p class="mt-1 text-xs text-slate-500">{{ $note }}</p>
</div>
