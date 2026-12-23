@extends('layouts.admin')

@section('title', 'Executive Flight Operations Dashboard')

@php
    $i = $insights;
    $f = $i['flights'] ?? null;
    $s = $i['shop'] ?? null;
    $c = $i['customers'] ?? null;
    $series = array_values($i['series']);
    $days = $i['days'];
    $money = fn ($v) => 'A$'.number_format((float) $v, 0);
    $money2 = fn ($v) => 'A$'.number_format((float) $v, 2);
    $hour = (int) $i['now']->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $firstName = explode(' ', trim((string) auth()->user()->name))[0];
    $openItems = collect($i['attention'])->where('count', '>', 0);
    $openCount = (int) $openItems->sum('count');
    $tones = ['rose' => 'bg-rose-500', 'amber' => 'bg-amber-400', 'sky' => 'bg-sky-500'];
@endphp

@section('content')
<div class="space-y-6">

    @include('admin.inventory._dashboard_alert')

    {{-- HERO: greeting, period, quick actions --}}
    <div class="relative overflow-hidden rounded-3xl bg-[#011a52] text-white shadow-xl">
        <div class="absolute inset-0 opacity-40 pointer-events-none" style="background: radial-gradient(60% 120% at 100% 0%, #FFC631 0%, transparent 55%), radial-gradient(50% 90% at 0% 100%, #2563EB 0%, transparent 60%);"></div>
        <svg class="absolute right-8 top-1/2 -translate-y-1/2 w-64 h-64 text-white/[0.06] pointer-events-none hidden md:block" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21 16v-2l-8-5V3.5a1.5 1.5 0 00-3 0V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5l8 2.5z"/></svg>
        <div class="relative p-6 sm:p-8 flex flex-col lg:flex-row lg:items-end justify-between gap-6">
            <div class="space-y-2">
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-accent">{{ $i['now']->format('l j F Y') }} · {{ $i['now']->format('H:i') }} Naoero time</p>
                <h1 class="text-2xl sm:text-3xl font-extrabold">{{ $greeting }}, {{ $firstName }}</h1>
                <p class="text-sm text-white/75 max-w-xl">
                    @if ($openCount > 0)
                        {{ $openCount }} {{ $openCount === 1 ? 'thing is' : 'things are' }} waiting for the team.
                    @else
                        Nothing is waiting for the team.
                    @endif
                    Here is how Naoero Airlines is doing over the {{ strtolower($ranges[$days]) }}.
                </p>
            </div>
            <div class="flex flex-col items-start lg:items-end gap-3">
                <div class="inline-flex p-1 rounded-xl bg-white/10 backdrop-blur border border-white/10" aria-label="Period">
                    @foreach ($ranges as $d => $label)
                        <a href="{{ route('admin.dashboard', ['range' => $d]) }}" @if ($days === $d) aria-current="true" @endif
                           class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $days === $d ? 'bg-accent text-navy shadow' : 'text-white/80 hover:text-white hover:bg-white/10' }}">{{ $label }}</a>
                    @endforeach
                </div>
                <div class="flex flex-wrap gap-2">
                    @canroute('admin.announcements.create')
                    <a href="{{ route('admin.announcements.create') }}" class="px-3 py-2 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-xs font-bold">Notify customers</a>
                    @endcanroute
                    @canroute('admin.content-pages.index')
                    <a href="{{ route('admin.content-pages.index') }}" class="px-3 py-2 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-xs font-bold">Edit pages</a>
                    @endcanroute
                    @canroute('admin.flight-bookings.index')
                    <a href="{{ route('admin.flight-bookings.index') }}" class="px-3 py-2 rounded-xl bg-accent hover:bg-accent-hover text-navy text-xs font-extrabold shadow">Bookings</a>
                    @endcanroute
                </div>
            </div>
        </div>
    </div>

    {{-- KEY FIGURES --}}
    @if ($f || $s || $c)
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        @if ($f)
            @include('admin.dashboard._kpi', [
                'label' => 'Flight takings', 'icon' => '✈', 'iconClass' => 'bg-navy/10 text-navy',
                'value' => $money($f['revenue']), 'change' => \App\Services\Admin\DashboardInsights::change($f['revenue'], $f['prevRevenue']), 'days' => $days,
                'values' => array_column($series, 'flightRevenue'), 'color' => '#012169',
                'note' => $f['ticketed'].' tickets issued · '.$f['passengers'].' passengers'.($f['avgFare'] ? ' · avg '.$money($f['avgFare']) : ''),
            ])
            @include('admin.dashboard._kpi', [
                'label' => 'Booking conversion', 'icon' => '◎', 'iconClass' => 'bg-emerald-50 text-emerald-700',
                'value' => $f['conversion'] === null ? '—' : $f['conversion'].'%',
                'points' => ($f['conversion'] !== null && $f['prevConversion'] !== null) ? (int) ($f['conversion'] - $f['prevConversion']) : null, 'days' => $days,
                'values' => array_column($series, 'bookings'), 'color' => '#10B981',
                'note' => $f['ticketed'].' of '.$f['created'].' bookings paid · '.$f['expired'].' expired unpaid',
            ])
        @endif
        @if ($s)
            @include('admin.dashboard._kpi', [
                'label' => 'Shop sales', 'icon' => '🛍', 'iconClass' => 'bg-amber-50 text-amber-700',
                'value' => $money($s['revenue']), 'change' => \App\Services\Admin\DashboardInsights::change($s['revenue'], $s['prevRevenue']), 'days' => $days,
                'values' => array_column($series, 'shopRevenue'), 'color' => '#F59E0B',
                'note' => $s['orders'].' paid orders'.($s['avgOrder'] ? ' · avg '.$money2($s['avgOrder']) : '').', after refunds',
            ])
        @endif
        @if ($c)
            @include('admin.dashboard._kpi', [
                'label' => 'New customers', 'icon' => '☺', 'iconClass' => 'bg-sky-50 text-sky-700',
                'value' => number_format($c['new']), 'change' => \App\Services\Admin\DashboardInsights::change($c['new'], $c['prevNew']), 'days' => $days,
                'values' => array_column($series, 'signups'), 'color' => '#0EA5E9',
                'note' => number_format($c['total']).' accounts · '.number_format($c['active']).' signed in this period',
            ])
        @endif
    </div>
    @endif


    <!-- CMS & FLIGHT OPERATIONS QUICK ACCESS -->
    <div>
        <div class="flex items-center justify-between mb-4">
            <div>
                <h2 class="text-lg font-extrabold text-navy">Flight Network & Content Hub</h2>
                <p class="text-xs text-ink-muted">Quick shortcuts to manage public website modules and flight operations</p>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
            <!-- Destinations -->
            @canroute('admin.destinations.index')
            <a href="{{ route('admin.destinations.index') }}" class="naoero-card p-4 bg-white border border-slate-200 hover:border-accent group transition-all text-center">
                <div class="w-10 h-10 mx-auto rounded-xl bg-navy-50 text-navy group-hover:bg-accent group-hover:text-navy flex items-center justify-center transition-colors mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
                <span class="text-xs font-bold text-navy block">Destinations</span>
                <span class="text-[11px] text-slate-400 font-bold">{{ $aviationStats['total_destinations'] }} Places</span>
            </a>
            @endcanroute

            <!-- Fleet -->
            @canroute('admin.fleets.index')
            <a href="{{ route('admin.fleets.index') }}" class="naoero-card p-4 bg-white border border-slate-200 hover:border-accent group transition-all text-center">
                <div class="w-10 h-10 mx-auto rounded-xl bg-navy-50 text-navy group-hover:bg-accent group-hover:text-navy flex items-center justify-center transition-colors mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                    </svg>
                </div>
                <span class="text-xs font-bold text-navy block">Fleet Aircraft</span>
                <span class="text-[11px] text-slate-400 font-bold">{{ $aviationStats['fleet_aircraft'] }} Boeing Jets</span>
            </a>
            @endcanroute

            <!-- Timetables -->
            @canroute('admin.schedules.index')
            <a href="{{ route('admin.schedules.index') }}" class="naoero-card p-4 bg-white border border-slate-200 hover:border-accent group transition-all text-center">
                <div class="w-10 h-10 mx-auto rounded-xl bg-navy-50 text-navy group-hover:bg-accent group-hover:text-navy flex items-center justify-center transition-colors mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                </div>
                <span class="text-xs font-bold text-navy block">Timetables</span>
                <span class="text-[11px] text-slate-400 font-bold">{{ $aviationStats['total_schedules'] }} Schedules</span>
            </a>
            @endcanroute

            <!-- Special Offers -->
            @canroute('admin.specials.index')
            <a href="{{ route('admin.specials.index') }}" class="naoero-card p-4 bg-white border border-slate-200 hover:border-accent group transition-all text-center">
                <div class="w-10 h-10 mx-auto rounded-xl bg-amber-50 text-amber-600 group-hover:bg-accent group-hover:text-navy flex items-center justify-center transition-colors mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
                <span class="text-xs font-bold text-navy block">Flight Specials</span>
                <span class="text-[11px] text-slate-400 font-bold">{{ $aviationStats['active_specials'] }} Deals</span>
            </a>
            @endcanroute

            <!-- Media Gallery -->
            @canroute('admin.gallery.index')
            <a href="{{ route('admin.gallery.index') }}" class="naoero-card p-4 bg-white border border-slate-200 hover:border-accent group transition-all text-center">
                <div class="w-10 h-10 mx-auto rounded-xl bg-navy-50 text-navy group-hover:bg-accent group-hover:text-navy flex items-center justify-center transition-colors mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                </div>
                <span class="text-xs font-bold text-navy block">Media Gallery</span>
                <span class="text-[11px] text-slate-400 font-bold">{{ $aviationStats['total_gallery'] }} Photos</span>
            </a>
            @endcanroute

            <!-- Agency Contacts -->
            @canroute('admin.agencies.index')
            <a href="{{ route('admin.agencies.index') }}" class="naoero-card p-4 bg-white border border-slate-200 hover:border-accent group transition-all text-center">
                <div class="w-10 h-10 mx-auto rounded-xl bg-navy-50 text-navy group-hover:bg-accent group-hover:text-navy flex items-center justify-center transition-colors mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                    </svg>
                </div>
                <span class="text-xs font-bold text-navy block">Agency Directory</span>
                <span class="text-[11px] text-slate-400 font-bold">{{ $aviationStats['total_agencies'] }} Offices</span>
            </a>
            @endcanroute

            <!-- News & Blog -->
            @canroute('admin.posts.index')
            <a href="{{ route('admin.posts.index') }}" class="naoero-card p-4 bg-white border border-slate-200 hover:border-accent group transition-all text-center">
                <div class="w-10 h-10 mx-auto rounded-xl bg-navy-50 text-navy group-hover:bg-accent group-hover:text-navy flex items-center justify-center transition-colors mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/>
                    </svg>
                </div>
                <span class="text-xs font-bold text-navy block">News & Blog</span>
                <span class="text-[11px] text-slate-400 font-bold">{{ $aviationStats['total_posts'] }} Articles</span>
            </a>
            @endcanroute

            <!-- Customer Inquiries -->
            @canroute('admin.inquiries.index')
            <a href="{{ route('admin.inquiries.index') }}" class="naoero-card p-4 bg-white border border-slate-200 hover:border-accent group transition-all text-center relative">
                @if($aviationStats['new_inquiries'] > 0)
                    <span class="absolute top-2 right-2 w-2.5 h-2.5 bg-rose-500 rounded-full animate-ping"></span>
                @endif
                <div class="w-10 h-10 mx-auto rounded-xl bg-rose-50 text-rose-600 group-hover:bg-accent group-hover:text-navy flex items-center justify-center transition-colors mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                    </svg>
                </div>
                <span class="text-xs font-bold text-navy block">Inquiries Inbox</span>
                <span class="text-[11px] font-bold {{ $aviationStats['new_inquiries'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">
                    {{ $aviationStats['new_inquiries'] }} New
                </span>
            </a>
            @endcanroute

            <!-- Newsletter Leads -->
            @canroute('admin.newsletter.index')
            <a href="{{ route('admin.newsletter.index') }}" class="naoero-card p-4 bg-white border border-slate-200 hover:border-accent group transition-all text-center">
                <div class="w-10 h-10 mx-auto rounded-xl bg-navy-50 text-navy group-hover:bg-accent group-hover:text-navy flex items-center justify-center transition-colors mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                    </svg>
                </div>
                <span class="text-xs font-bold text-navy block">Newsletter Leads</span>
                <span class="text-[11px] text-slate-400 font-bold">{{ $aviationStats['total_subscribers'] }} Subscribers</span>
            </a>
            @endcanroute

            <!-- Careers -->
            @canroute('admin.careers.index')
            <a href="{{ route('admin.careers.index') }}" class="naoero-card p-4 bg-white border border-slate-200 hover:border-accent group transition-all text-center">
                <div class="w-10 h-10 mx-auto rounded-xl bg-navy-50 text-navy group-hover:bg-accent group-hover:text-navy flex items-center justify-center transition-colors mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                    </svg>
                </div>
                <span class="text-xs font-bold text-navy block">Careers</span>
                <span class="text-[11px] text-slate-400 font-bold">{{ $aviationStats['open_careers'] }} Roles</span>
            </a>
            @endcanroute
        </div>
    </div>

    {{-- TREND + NEEDS ATTENTION --}}
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
        @if ($f || $s)
        <div class="xl:col-span-8 naoero-card p-6 bg-white border border-slate-200">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-lg font-extrabold text-navy">Takings per day</h2>
                    <p class="text-xs text-slate-500">Paid flights and shop sales, with tickets issued each day (Naoero time)</p>
                </div>
                <div class="flex items-center gap-3 text-[11px] font-bold text-slate-600">
                    @if ($f)<span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-navy"></span>Flights</span>@endif
                    @if ($s)<span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm bg-accent"></span>Shop</span>@endif
                    @if ($f)<span class="flex items-center gap-1.5"><span class="w-3 h-0.5 bg-emerald-500"></span>Tickets</span>@endif
                </div>
            </div>
            <div class="h-72"><canvas id="takingsChart" aria-label="Takings per day" role="img"></canvas></div>

            @if ($f)
            @php $dest = $f['destinations']; @endphp
            <div class="mt-6 pt-6 border-t border-slate-100">
                <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
                    <div>
                        <h2 class="text-lg font-extrabold text-navy">Where people are flying</h2>
                        <p class="text-xs text-slate-500">Ticketed flights by destination, all time. A return trip counts once for each place it lands.</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-full bg-slate-100 text-navy text-[11px] font-black">{{ number_format($dest['total']) }} {{ $dest['total'] === 1 ? 'flight' : 'flights' }}</span>
                </div>
                @if ($dest['total'] === 0)
                    <p class="text-sm text-slate-500 py-8 text-center">No ticketed flights yet.</p>
                @else
                <div class="grid grid-cols-1 sm:grid-cols-5 gap-6 items-center">
                    <div class="sm:col-span-2 h-56"><canvas id="destinationsChart" aria-label="Flights by destination" role="img"></canvas></div>
                    <ul class="sm:col-span-3 space-y-2.5">
                        @foreach ($dest['slices'] as $n => $slice)
                            @php $pct = $dest['total'] ? round($slice['flights'] / $dest['total'] * 100) : 0; @endphp
                            <li>
                                <div class="flex items-center gap-2.5 text-sm">
                                    <span class="w-3 h-3 rounded-sm shrink-0" data-dest-swatch="{{ $n }}"></span>
                                    <span class="font-bold text-navy flex-1 min-w-0 truncate">{{ $slice['name'] }}@if ($slice['code'] && $slice['code'] !== $slice['name'])<span class="ml-1.5 text-[11px] font-bold text-slate-400">{{ $slice['code'] }}</span>@endif</span>
                                    <span class="font-black tabular-nums text-navy">{{ number_format($slice['flights']) }}</span>
                                    <span class="w-10 text-right text-xs font-bold tabular-nums text-slate-500">{{ $pct }}%</span>
                                </div>
                                <div class="mt-1 h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full" data-dest-bar="{{ $n }}" style="width: {{ $pct }}%"></div></div>
                            </li>
                        @endforeach
                    </ul>
                </div>
                @endif
            </div>
            @endif
        </div>
        @endif

        <div class="{{ ($f || $s) ? 'xl:col-span-4' : 'xl:col-span-12' }} naoero-card p-6 bg-white border border-slate-200 flex flex-col">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="text-lg font-extrabold text-navy">Needs attention</h2>
                    <p class="text-xs text-slate-500">Waiting for someone in the team</p>
                </div>
                @if ($openCount === 0)
                    <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-black">All clear</span>
                @else
                    <span class="px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 text-[11px] font-black">{{ $openCount }} open</span>
                @endif
            </div>
            <div class="space-y-1 flex-1">
                @forelse ($i['attention'] as $a)
                    <a href="{{ route($a['route']) }}" class="group flex items-center gap-3 p-2.5 -mx-2.5 rounded-xl hover:bg-slate-50 transition-colors {{ $a['count'] ? '' : 'opacity-50' }}">
                        <span class="w-1.5 self-stretch rounded-full {{ $a['count'] ? $tones[$a['tone']] : 'bg-slate-200' }}"></span>
                        <span class="flex-1 min-w-0">
                            <span class="block text-sm font-bold text-navy truncate">{{ $a['label'] }}</span>
                            <span class="block text-[11px] text-slate-500 truncate">{{ $a['hint'] }}</span>
                        </span>
                        <span class="text-lg font-black tabular-nums {{ $a['count'] ? 'text-navy' : 'text-slate-300' }}">{{ $a['count'] }}</span>
                        <svg class="w-4 h-4 text-slate-300 group-hover:text-navy group-hover:translate-x-0.5 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </a>
                @empty
                    <p class="text-sm text-slate-500">Nothing to follow up for your role.</p>
                @endforelse
            </div>
        </div>
    </div>

    @if ($f)
    {{-- FLIGHTS: funnel, routes, departures --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="naoero-card p-6 bg-white border border-slate-200">
            <h2 class="text-lg font-extrabold text-navy">Booking funnel</h2>
            <p class="text-xs text-slate-500 mb-5">From choosing flights to paying, app and website</p>
            @php $funnelColors = ['#2563EB', '#3B82F6', '#F59E0B', '#10B981']; @endphp
            <div class="space-y-4">
                @foreach ($f['funnel'] as $k => $step)
                    <div>
                        <div class="flex items-baseline justify-between text-sm">
                            <span class="font-bold text-navy">{{ $step['label'] }}</span>
                            <span class="tabular-nums"><b class="text-navy">{{ number_format($step['count']) }}</b> <span class="text-[11px] text-slate-400">{{ $step['percent'] }}%</span></span>
                        </div>
                        <div class="mt-1.5 h-2.5 rounded-full bg-slate-100 overflow-hidden">
                            <div class="h-full rounded-full" style="width: {{ max($step['percent'], $step['count'] ? 2 : 0) }}%; background: linear-gradient(90deg, #012169, {{ $funnelColors[$k] }});"></div>
                        </div>
                    </div>
                @endforeach
            </div>
            @php
                $drop = null;
                for ($k = 1; $k < count($f['funnel']); $k++) {
                    $lost = $f['funnel'][$k - 1]['count'] - $f['funnel'][$k]['count'];
                    if ($lost > 0 && (! $drop || $lost > $drop['lost'])) {
                        $drop = ['from' => $f['funnel'][$k - 1]['label'], 'to' => $f['funnel'][$k]['label'], 'lost' => $lost];
                    }
                }
            @endphp
            @if ($drop)
                <p class="mt-5 p-3 rounded-xl bg-amber-50 text-xs text-amber-900"><b>Biggest drop:</b> {{ number_format($drop['lost']) }} between "{{ $drop['from'] }}" and "{{ $drop['to'] }}".</p>
            @endif
        </div>

        <div class="naoero-card p-6 bg-white border border-slate-200">
            <h2 class="text-lg font-extrabold text-navy">Top routes</h2>
            <p class="text-xs text-slate-500 mb-5">Paid bookings this period</p>
            @php $topRoute = max(1, (int) collect($f['routes'])->max('bookings')); @endphp
            <div class="space-y-3">
                @forelse ($f['routes'] as $r)
                    <div>
                        <div class="flex items-center justify-between text-sm gap-3">
                            <span class="font-bold text-navy truncate">{{ $r['route'] }}</span>
                            <span class="text-[11px] text-slate-500 shrink-0 tabular-nums">{{ $r['bookings'] }} · {{ $r['passengers'] }} pax · {{ $money($r['revenue']) }}</span>
                        </div>
                        <div class="mt-1.5 h-1.5 rounded-full bg-slate-100"><div class="h-full rounded-full bg-navy" style="width: {{ round($r['bookings'] / $topRoute * 100) }}%"></div></div>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No paid bookings in this period.</p>
                @endforelse
            </div>
            @if ($f['channels'])
                @php $chTotal = max(1, array_sum($f['channels'])); $chColors = ['#012169', '#FFC631', '#0EA5E9', '#10B981', '#94A3B8']; $chNames = array_keys($f['channels']); @endphp
                <div class="mt-5 pt-4 border-t border-slate-100">
                    <p class="text-[11px] font-black uppercase tracking-wider text-slate-500 mb-2">Where bookings were made</p>
                    <div class="flex h-2.5 rounded-full overflow-hidden">
                        @foreach ($chNames as $k => $name)<div style="width: {{ $f['channels'][$name] / $chTotal * 100 }}%; background: {{ $chColors[$k % 5] }}"></div>@endforeach
                    </div>
                    <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-slate-600">
                        @foreach ($chNames as $k => $name)<span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full" style="background: {{ $chColors[$k % 5] }}"></span>{{ $name }} <b class="text-navy">{{ round($f['channels'][$name] / $chTotal * 100) }}%</b></span>@endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="naoero-card p-6 bg-white border border-slate-200">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-extrabold text-navy">Departing in the next 7 days</h2>
                    <p class="text-xs text-slate-500 mb-5">Ticketed bookings</p>
                </div>
                <div class="text-right shrink-0">
                    <p class="text-2xl font-black text-navy tabular-nums">{{ $f['upcomingPassengers'] }}</p>
                    <p class="text-[11px] text-slate-500">passengers</p>
                </div>
            </div>
            <div class="space-y-2">
                @forelse ($f['upcoming'] as $b)
                    @php $dep = \Carbon\Carbon::parse($b->departure_at, 'UTC')->timezone(\App\Services\Admin\DashboardInsights::TIMEZONE); @endphp
                    <div class="flex items-center gap-3 p-2.5 rounded-xl bg-slate-50">
                        <div class="w-11 text-center shrink-0">
                            <p class="text-[10px] font-black uppercase text-slate-500">{{ $dep->format('D') }}</p>
                            <p class="text-lg font-black text-navy leading-none">{{ $dep->format('j') }}</p>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold text-navy truncate">{{ $b->route }}</p>
                            <p class="text-[11px] text-slate-500 truncate">{{ $dep->format('H:i') }} · {{ $b->pnr }} · {{ $b->customer_name }}</p>
                        </div>
                        <span class="text-xs font-black text-navy shrink-0">{{ $b->passenger_count }} pax</span>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No ticketed departures in the next 7 days.</p>
                @endforelse
                @if ($f['upcomingCount'] > 5)
                    <p class="text-[11px] text-slate-500 text-center pt-1">and {{ $f['upcomingCount'] - 5 }} more</p>
                @endif
            </div>
        </div>
    </div>
    @endif

    @if ($s || $c || $f)
    {{-- SHOP, CUSTOMERS, LATEST --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        @if ($s)
        <div class="naoero-card p-6 bg-white border border-slate-200">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-extrabold text-navy">Best sellers</h2>
                <a href="{{ route('admin.sales.index') }}" class="text-xs font-bold text-navy hover:underline">All sales</a>
            </div>
            <p class="text-xs text-slate-500 mb-5">Units sold in paid orders this period</p>
            <ol class="space-y-3">
                @forelse ($s['top'] as $k => $p)
                    <li class="flex items-center gap-3">
                        <span class="w-7 h-7 rounded-lg {{ $k === 0 ? 'bg-accent text-navy' : 'bg-slate-100 text-slate-600' }} text-xs font-black flex items-center justify-center shrink-0">{{ $k + 1 }}</span>
                        <span class="flex-1 min-w-0 text-sm font-bold text-navy truncate">{{ $p['title'] }}</span>
                        <span class="text-[11px] text-slate-500 tabular-nums shrink-0">{{ $p['qty'] }} sold · {{ $money($p['revenue']) }}</span>
                    </li>
                @empty
                    <li class="text-sm text-slate-500">No shop sales in this period.</li>
                @endforelse
            </ol>
        </div>
        @endif

        @if ($c)
        <div class="naoero-card p-6 bg-white border border-slate-200">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-extrabold text-navy">Customers & the app</h2>
                <a href="{{ route('admin.customers.index') }}" class="text-xs font-bold text-navy hover:underline">Customers</a>
            </div>
            <p class="text-xs text-slate-500 mb-5">Accounts and how they use them</p>
            @php
                $appShare = $c['total'] ? min(100, round($c['withApp'] / $c['total'] * 100)) : 0;
                $activeShare = $c['total'] ? min(100, round($c['active'] / $c['total'] * 100)) : 0;
            @endphp
            <div class="grid grid-cols-2 gap-3">
                @foreach ([
                    ['Accounts', number_format($c['total']), null],
                    ['New this period', number_format($c['new']), null],
                    ['Signed in', number_format($c['active']), $activeShare],
                    ['Use the app', number_format($c['withApp']), $appShare],
                ] as [$k, $v, $pct])
                    <div class="p-3 rounded-xl bg-slate-50">
                        <p class="text-[11px] font-bold text-slate-500">{{ $k }}</p>
                        <p class="text-xl font-black text-navy tabular-nums">{{ $v }}</p>
                        @if ($pct !== null)
                            <div class="mt-1.5 h-1 rounded-full bg-slate-200"><div class="h-full rounded-full bg-sky-500" style="width: {{ $pct }}%"></div></div>
                            <p class="mt-1 text-[10px] text-slate-500">{{ $pct }}% of accounts</p>
                        @endif
                    </div>
                @endforeach
            </div>
            @if ($c['failedLogins'] > 0)
                <p class="mt-4 text-[11px] text-slate-500">{{ number_format($c['failedLogins']) }} failed sign-in {{ $c['failedLogins'] === 1 ? 'attempt' : 'attempts' }} this period.</p>
            @endif
        </div>
        @endif

        @if ($f || $s)
        <div class="naoero-card p-6 bg-white border border-slate-200">
            <h2 class="text-lg font-extrabold text-navy">Latest</h2>
            <p class="text-xs text-slate-500 mb-4">Newest bookings and shop orders</p>
            @php
                $latest = collect($f['recent'] ?? [])->map(fn ($b) => ['kind' => 'Booking', 'ref' => $b->pnr, 'who' => $b->customer_name, 'what' => $b->route ?: 'Flight booking', 'amount' => $b->total_amount, 'status' => $b->status, 'at' => $b->created_at])
                    ->merge(collect($s['recent'] ?? [])->map(fn ($o) => ['kind' => 'Order', 'ref' => $o->order_number, 'who' => $o->customer_name, 'what' => 'Shop order', 'amount' => $o->total, 'status' => $o->status, 'at' => $o->created_at]))
                    ->sortByDesc('at')->take(7);
                $statusChip = fn ($st) => match ($st) {
                    'ticketed', 'paid', 'delivered' => 'bg-emerald-50 text-emerald-700',
                    'pending_payment', 'pending', 'processing' => 'bg-amber-50 text-amber-700',
                    'expired', 'cancelled', 'refunded' => 'bg-slate-100 text-slate-500',
                    default => 'bg-sky-50 text-sky-700',
                };
            @endphp
            <div class="divide-y divide-slate-100">
                @forelse ($latest as $e)
                    <div class="py-2.5 flex items-center gap-3">
                        <span class="w-8 h-8 rounded-xl {{ $e['kind'] === 'Booking' ? 'bg-navy/10 text-navy' : 'bg-amber-50 text-amber-700' }} flex items-center justify-center text-sm shrink-0">{{ $e['kind'] === 'Booking' ? '✈' : '🛍' }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold text-navy truncate">{{ $e['what'] }} <span class="font-mono text-[11px] text-slate-500">{{ $e['ref'] }}</span></p>
                            <p class="text-[11px] text-slate-500 truncate">{{ $e['who'] ?: 'Guest' }} · {{ \Carbon\Carbon::parse($e['at'])->diffForHumans() }}</p>
                        </div>
                        <div class="text-right shrink-0">
                            <p class="text-xs font-black text-navy tabular-nums">{{ $money2($e['amount']) }}</p>
                            <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded text-[10px] font-bold {{ $statusChip($e['status']) }}">{{ str_replace('_', ' ', $e['status']) }}</span>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-500 py-2">Nothing yet.</p>
                @endforelse
            </div>
        </div>
        @endif
    </div>
    @endif

    <!-- WEBSITE & APP PAGES: the client edits these; the website and the app update within seconds -->
    @canroute('admin.content-pages.index')
    <div class="naoero-card p-6 bg-white border border-slate-200">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-5">
            <div>
                <h2 class="text-lg font-extrabold text-navy">Website & App Pages</h2>
                <p class="text-xs text-ink-muted">Edit the text, pictures and lists of Charter, Freight, Baggage and every other page. A save shows on the website and in the app within seconds.</p>
            </div>
            <div class="flex items-center gap-2">
                @canroute('admin.content-pages.create')
                <a href="{{ route('admin.content-pages.create') }}" class="px-3.5 py-2 text-xs font-bold text-navy bg-slate-100 hover:bg-slate-200 rounded-xl">+ New page</a>
                @endcanroute
                <a href="{{ route('admin.content-pages.index') }}" class="px-3.5 py-2 text-xs font-bold text-navy bg-accent hover:bg-accent-hover rounded-xl shadow-sm">Manage all pages &rarr;</a>
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-5">
            <div class="rounded-xl bg-navy-50 p-3.5">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Pages</div>
                <div class="text-2xl font-extrabold text-navy">{{ $pageStats['total'] }}</div>
            </div>
            <div class="rounded-xl bg-emerald-50 p-3.5">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Live</div>
                <div class="text-2xl font-extrabold text-emerald-700">{{ $pageStats['published'] }}</div>
            </div>
            <div class="rounded-xl {{ $pageStats['hidden'] ? 'bg-amber-50' : 'bg-slate-50' }} p-3.5">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Hidden</div>
                <div class="text-2xl font-extrabold {{ $pageStats['hidden'] ? 'text-amber-700' : 'text-slate-400' }}">{{ $pageStats['hidden'] }}</div>
            </div>
            <div class="rounded-xl bg-slate-50 p-3.5">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Travel Info</div>
                <div class="text-2xl font-extrabold text-navy">{{ $pageStats['by_group']['travel-info'] ?? 0 }}</div>
            </div>
        </div>

        <div class="text-xs font-extrabold uppercase tracking-wider text-slate-500 mb-2">Recently edited</div>
        <div class="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden">
            @forelse($recentPages as $recent)
                <div class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-slate-50/60">
                    <div class="min-w-0">
                        <a href="{{ route('admin.content-pages.edit', $recent) }}" class="font-bold text-navy hover:underline">{{ $recent->title }}</a>
                        <div class="text-[11px] text-slate-400">
                            {{ $recent->sections_count }} sections &middot; version {{ $recent->version }} &middot; {{ $recent->updated_at?->diffForHumans() }}@if($recent->editor) by {{ $recent->editor->name }}@endif
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $recent->is_published ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $recent->is_published ? 'Live' : 'Hidden' }}</span>
                        @canroute('admin.content-pages.edit')
                        <a href="{{ route('admin.content-pages.edit', $recent) }}" class="px-3 py-1.5 text-xs font-bold text-navy bg-slate-100 hover:bg-slate-200 rounded-lg">Edit</a>
                        @endcanroute
                    </div>
                </div>
            @empty
                <div class="px-4 py-6 text-sm text-slate-500 text-center">No pages yet. Run <span class="font-mono">php artisan content:pages</span> to add them.</div>
            @endforelse
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-1 text-[11px] text-slate-500">
            <span>Team, check-in times, dangerous goods, terms, specials and schedules keep their own screens in the menu.</span>
            <a href="{{ url('/api/docs') }}" target="_blank" class="font-bold text-navy hover:underline">API reference &nearr;</a>
        </div>
    </div>
    @endcanroute

    {{-- AUDIT TRAIL + SYSTEM --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        @canroute('admin.activity-logs.index')
        <div class="lg:col-span-8 naoero-card p-6 bg-white border border-slate-200">
            <div class="flex items-center justify-between mb-5">
                <div>
                    <h2 class="text-lg font-extrabold text-navy">Audit Trail Stream</h2>
                    <p class="text-xs text-slate-500">What staff changed most recently</p>
                </div>
                <a href="{{ route('admin.activity-logs.index') }}" class="text-xs font-bold text-navy hover:underline">Full log</a>
            </div>
            <ol class="relative border-l-2 border-slate-100 ml-3 space-y-4">
                @forelse ($recentActivities as $log)
                    @php
                        $dot = match ($log->action) {
                            'deleted', 'delete' => 'bg-rose-500',
                            'created', 'create' => 'bg-emerald-500',
                            'login', 'logout' => 'bg-sky-500',
                            default => 'bg-accent',
                        };
                    @endphp
                    <li class="pl-5 relative">
                        <span class="absolute -left-[7px] top-1.5 w-3 h-3 rounded-full ring-4 ring-white {{ $dot }}"></span>
                        <p class="text-sm font-semibold text-slate-800 leading-snug">{{ $log->description }}</p>
                        <p class="mt-0.5 text-[11px] text-slate-400"><b class="text-navy">{{ $log->user?->name ?? 'System' }}</b> · {{ $log->created_at->diffForHumans() }}</p>
                    </li>
                @empty
                    <li class="pl-5 text-xs text-slate-400">No activity logged yet.</li>
                @endforelse
            </ol>
        </div>
        @endcanroute

        <div class="lg:col-span-4 naoero-card p-6 bg-white border border-slate-200">
            <h2 class="text-lg font-extrabold text-navy">System</h2>
            <p class="text-xs text-slate-500 mb-5">Behind the website and the app</p>
            @php
                $q = $system['queue'];
                $checks = [
                    ['Database', $system['db'], $system['db'] === 'Connected'],
                    ['Background tasks waiting', number_format($q['queued']), $q['queued'] < 50],
                    ['Background tasks failed', number_format($q['failed']), $q['failed'] === 0],
                    ['Live page banners', number_format($system['banners']), true],
                    ['Active staff accounts', number_format($system['staff']).' in '.$system['roles'].' roles', true],
                ];
            @endphp
            <ul class="space-y-3">
                @foreach ($checks as [$k, $v, $ok])
                    <li class="flex items-center justify-between gap-3 text-sm">
                        <span class="flex items-center gap-2 text-slate-600"><span class="w-2 h-2 rounded-full {{ $ok ? 'bg-emerald-500' : 'bg-rose-500 animate-pulse' }}"></span>{{ $k }}</span>
                        <span class="font-bold text-navy text-right">{{ $v }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

</div>

@if ($f || $s)
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const el = document.getElementById('takingsChart');
    if (!el || typeof Chart === 'undefined') return;
    const series = @json($series);
    const showFlights = @json((bool) $f);
    const showShop = @json((bool) $s);
    const aud = (v) => 'A$' + Math.round(v).toLocaleString('en-AU');
    const datasets = [];
    if (showFlights) datasets.push({ type: 'bar', label: 'Flights', data: series.map(d => d.flightRevenue), backgroundColor: '#012169', borderRadius: 4, stack: 'money', yAxisID: 'y', order: 2 });
    if (showShop) datasets.push({ type: 'bar', label: 'Shop', data: series.map(d => d.shopRevenue), backgroundColor: '#FFC631', borderRadius: 4, stack: 'money', yAxisID: 'y', order: 2 });
    if (showFlights) datasets.push({ type: 'line', label: 'Tickets', data: series.map(d => d.bookings), borderColor: '#10B981', backgroundColor: '#10B981', tension: 0.35, pointRadius: 0, pointHoverRadius: 4, borderWidth: 2, yAxisID: 'y1', order: 1 });
    new Chart(el.getContext('2d'), {
        data: { labels: series.map(d => d.label), datasets },
        options: {
            responsive: true, maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: (c) => c.dataset.yAxisID === 'y1' ? ` ${c.dataset.label}: ${c.raw}` : ` ${c.dataset.label}: ${aud(c.raw)}` } },
            },
            scales: {
                x: { stacked: true, grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 12, color: '#94A3B8', font: { size: 11 } } },
                y: { stacked: true, beginAtZero: true, grid: { color: '#F1F5F9' }, ticks: { color: '#94A3B8', font: { size: 11 }, callback: (v) => aud(v) } },
                y1: { display: showFlights, position: 'right', beginAtZero: true, grid: { display: false }, ticks: { precision: 0, color: '#10B981', font: { size: 11 } } },
            },
        },
    });

    const pie = document.getElementById('destinationsChart');
    const slices = @json($f['destinations']['slices'] ?? []);
    const palette = ['#012169', '#FFC631', '#10B981', '#0EA5E9', '#F43F5E', '#8B5CF6', '#F97316'];
    const colour = (s, n) => s.code === '' ? '#CBD5E1' : palette[n % palette.length];
    slices.forEach((s, n) => {
        document.querySelectorAll(`[data-dest-swatch="${n}"], [data-dest-bar="${n}"]`).forEach(e => e.style.backgroundColor = colour(s, n));
    });
    if (pie && slices.length) {
        const total = slices.reduce((t, s) => t + s.flights, 0);
        new Chart(pie.getContext('2d'), {
            type: 'pie',
            data: {
                labels: slices.map(s => s.name),
                datasets: [{ data: slices.map(s => s.flights), backgroundColor: slices.map(colour), borderColor: '#fff', borderWidth: 2, hoverOffset: 8 }],
            },
            options: {
                responsive: true, maintainAspectRatio: false, layout: { padding: 8 },
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: (c) => ` ${c.raw.toLocaleString('en-AU')} ${c.raw === 1 ? 'flight' : 'flights'} (${Math.round(c.raw / total * 100)}%)` } },
                },
            },
        });
    }
});
</script>
@endpush
@endif
@endsection
