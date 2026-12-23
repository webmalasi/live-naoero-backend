@extends('layouts.admin')

@section('title', 'Customer Notifications')

@php
    $badge = [
        'live' => ['Live', 'bg-emerald-100 text-emerald-800 border-emerald-200'],
        'scheduled' => ['Scheduled', 'bg-sky-100 text-sky-800 border-sky-200'],
        'ended' => ['Ended', 'bg-slate-100 text-slate-600 border-slate-200'],
        'off' => ['Off', 'bg-rose-100 text-rose-700 border-rose-200'],
    ];
    $tz = config('app.timezone');
    $when = fn ($v) => $v ? \Carbon\Carbon::parse($v)->timezone($tz)->format('j M Y, H:i') : null;
    $readRate = $stats['sent30'] ? round($stats['read30'] / $stats['sent30'] * 100) : 0;
@endphp

@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-navy tracking-tight">Customer Notifications</h1>
            <p class="text-sm text-ink-muted mt-1">General notifications for every customer: their notifications on the website and in the app, and on their phones. Booking, flight and order notices are sent automatically.</p>
        </div>
        <a href="{{ route('admin.announcements.create') }}" class="px-5 py-2.5 rounded-xl bg-accent hover:bg-accent-hover text-navy font-extrabold text-xs shadow-md shadow-accent/20 flex items-center gap-2 shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
            New notification
        </a>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach ([
            ['Customers reached', number_format($stats['customers']), 'active accounts'],
            ['With the app on a phone', number_format($stats['phones']), 'get phone notifications'],
            ['Live now', number_format($stats['live']), 'in every inbox'],
            ['Read (30 days)', $readRate.'%', number_format($stats['read30']).' of '.number_format($stats['sent30']).' received'],
        ] as [$k, $v, $sub])
            <div class="naoero-card p-4 bg-white border border-slate-200">
                <p class="text-[11px] font-bold uppercase tracking-wider text-ink-muted">{{ $k }}</p>
                <p class="mt-1 text-2xl font-black text-navy">{{ $v }}</p>
                <p class="text-xs text-ink-muted">{{ $sub }}</p>
            </div>
        @endforeach
    </div>

    <form method="GET" class="flex gap-2">
        <input type="search" name="search" value="{{ $search }}" placeholder="Search title or message" class="flex-1 px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40">
        <button class="px-4 py-2.5 rounded-xl bg-navy text-white text-xs font-bold">Search</button>
    </form>

    <div class="naoero-card bg-white border border-slate-200 overflow-hidden">
        @forelse ($announcements as $a)
            @php $rate = $a->stats['sent'] ? round($a->stats['read'] / $a->stats['sent'] * 100) : 0; @endphp
            <div class="p-5 flex flex-col md:flex-row md:items-center gap-4 border-b border-slate-100 last:border-0">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="px-2 py-0.5 rounded-full border text-[11px] font-black uppercase tracking-wider {{ $badge[$a->state][1] }}">{{ $badge[$a->state][0] }}</span>
                        @if ($a->send_push)<span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 text-[11px] font-bold">Phone push</span>@endif
                        <h2 class="text-sm font-extrabold text-navy truncate">{{ $a->title }}</h2>
                    </div>
                    <p class="mt-1 text-sm text-slate-600 line-clamp-2">{{ $a->body }}</p>
                    <p class="mt-1 text-[11px] text-ink-muted">
                        Created {{ $when($a->created_at) }}
                        @if ($a->starts_at) · sends {{ $when($a->starts_at) }} @endif
                        @if ($a->ends_at) · removed {{ $when($a->ends_at) }} @endif
                        @if ($a->link_url) · opens <span class="font-mono">{{ $a->link_url }}</span> @endif
                    </p>
                </div>
                <div class="w-full md:w-48 shrink-0">
                    <div class="flex justify-between text-[11px] font-bold text-slate-600"><span>Read {{ $rate }}%</span><span>{{ number_format($a->stats['read']) }}/{{ number_format($a->stats['sent']) }}</span></div>
                    <div class="mt-1 h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full bg-emerald-500 rounded-full" style="width: {{ $rate }}%"></div></div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <a href="{{ route('admin.announcements.edit', $a->id) }}" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-navy hover:bg-slate-50">Edit</a>
                    <form method="POST" action="{{ route('admin.announcements.toggle', $a->id) }}">
                        @csrf @method('PATCH')
                        <button class="px-3 py-2 rounded-xl border text-xs font-bold {{ $a->is_active ? 'border-rose-200 text-rose-700 hover:bg-rose-50' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' }}">{{ $a->is_active ? 'Switch off' : 'Switch on' }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.announcements.destroy', $a->id) }}" onsubmit="return confirm('Delete this notification? It is taken out of every customer\'s inbox.')">
                        @csrf @method('DELETE')
                        <button class="px-3 py-2 rounded-xl text-xs font-bold text-rose-600 hover:bg-rose-50">Delete</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="p-12 text-center">
                <p class="text-sm font-bold text-navy">No general notifications yet</p>
                <p class="text-sm text-ink-muted mt-1">Tell every customer about a new route, a sale or a travel advisory.</p>
                <a href="{{ route('admin.announcements.create') }}" class="inline-block mt-4 px-5 py-2.5 rounded-xl bg-accent text-navy font-extrabold text-xs">New notification</a>
            </div>
        @endforelse
    </div>
    {{ $announcements->links() }}
</div>
@endsection
