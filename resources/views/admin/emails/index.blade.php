@extends('layouts.admin')

@section('title', 'Email Alerts')

@php
    $tz = config('app.timezone');
    $ago = fn ($v) => $v ? \Carbon\Carbon::parse($v)->diffForHumans() : null;
    $when = fn ($v) => $v ? \Carbon\Carbon::parse($v)->timezone($tz)->format('j M Y, H:i') : '—';
    $statusBadge = [
        'sent' => ['Sent', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
        'failed' => ['Failed', 'bg-rose-50 text-rose-700 border-rose-200'],
        'queued' => ['Sending', 'bg-sky-50 text-sky-700 border-sky-200'],
        'retrying' => ['Retrying', 'bg-amber-50 text-amber-800 border-amber-200'],
    ];
    $categoryIcons = [
        'Website forms' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
        'Careers' => 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
        'Shop & gift cards' => 'M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z',
        'Bookings & customers' => 'M12 19l9 2-9-18-9 18 9-2zm0 0v-8',
        'System' => 'M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01',
    ];
    $defaultTo = $settings['alert_to'] ?? [];
    $tabs = [
        'emails' => ['Emails & alerts', $stats['total']],
        'log' => ['Sent log', null],
        'settings' => ['Settings', null],
    ];
@endphp

@section('content')
@include('admin.emails._chips-script')
<div class="max-w-7xl mx-auto space-y-6">

    {{-- Header --}}
    <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-4">
        <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-2xl bg-navy text-accent grid place-items-center shadow-lg shadow-navy/20 shrink-0">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
            </div>
            <div>
                <h1 class="text-2xl font-extrabold text-navy tracking-tight">Email Alerts</h1>
                <p class="text-sm text-ink-muted mt-1 max-w-2xl">Every email the website, the app and the server send: who receives it, who it comes from and what it says. Switch each one on or off, and see every email that went out.</p>
            </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            @if ($server['sending'])
                <span class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold">
                    <span class="relative flex w-2 h-2"><span class="absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75 animate-ping"></span><span class="relative inline-flex rounded-full w-2 h-2 bg-emerald-500"></span></span>
                    Sending through {{ $server['host'] ?? $server['mailer'] }}
                </span>
            @else
                <span class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-bold">
                    <span class="w-2 h-2 rounded-full bg-amber-500"></span> Not sending: emails are only logged
                </span>
            @endif
        </div>
    </div>

    @if (! $settings['enabled'])
        <div class="flex items-center gap-3 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
            <p><strong>All emails are switched off.</strong> Nothing is sent until "Send emails" is switched on again in <a href="{{ route('admin.emails.index', ['tab' => 'settings']) }}" class="underline font-bold">Settings</a>.</p>
        </div>
    @endif
    @if ($settings['redirect_to'])
        <div class="flex items-center gap-3 p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-sm">
            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            <p><strong>Test mode is on.</strong> Every email, customer emails included, goes only to <strong>{{ $settings['redirect_to'] }}</strong>. The real recipients are kept in the sent log.</p>
        </div>
    @endif

    {{-- Stats --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach ([
            ['Sent (7 days)', number_format($stats['sent7']), 'delivered to the mail server', 'text-navy', 'bg-navy/5 text-navy', 'M5 13l4 4L19 7'],
            ['Failed (7 days)', number_format($stats['failed7']), $stats['failed7'] ? 'see the sent log' : 'nothing failed', $stats['failed7'] ? 'text-rose-600' : 'text-navy', $stats['failed7'] ? 'bg-rose-50 text-rose-600' : 'bg-slate-100 text-slate-500', 'M6 18L18 6M6 6l12 12'],
            ['Emails switched on', $stats['active'].' / '.$stats['total'], 'alerts and customer emails', 'text-navy', 'bg-accent/20 text-navy', 'M13 10V3L4 14h7v7l9-11h-7z'],
            ['Default alert recipients', count($defaultTo), $defaultTo[0] ?? 'nobody yet', 'text-navy', 'bg-indigo-50 text-indigo-600', 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
        ] as [$label, $value, $sub, $valueClass, $iconClass, $icon])
            <div class="naoero-card p-4 bg-white border border-slate-200 flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl grid place-items-center shrink-0 {{ $iconClass }}">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $icon }}"/></svg>
                </div>
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-ink-muted">{{ $label }}</p>
                    <p class="mt-0.5 text-2xl font-black {{ $valueClass }}">{{ $value }}</p>
                    <p class="text-xs text-ink-muted truncate">{{ $sub }}</p>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Tabs --}}
    <div class="border-b border-slate-200 flex gap-1 overflow-x-auto">
        @foreach ($tabs as $key => [$label, $count])
            <a href="{{ route('admin.emails.index', ['tab' => $key]) }}"
               class="px-4 py-3 text-sm font-bold whitespace-nowrap border-b-2 -mb-px transition-colors {{ $tab === $key ? 'border-accent text-navy' : 'border-transparent text-slate-500 hover:text-navy hover:border-slate-300' }}">
                {{ $label }}
                @if ($count !== null)<span class="ml-1.5 px-1.5 py-0.5 rounded-md text-[11px] {{ $tab === $key ? 'bg-navy text-white' : 'bg-slate-100 text-slate-600' }}">{{ $count }}</span>@endif
                @if ($key === 'log' && $stats['failed7'])<span class="ml-1.5 px-1.5 py-0.5 rounded-md text-[11px] bg-rose-100 text-rose-700">{{ $stats['failed7'] }} failed</span>@endif
            </a>
        @endforeach
    </div>

    {{-- ============================================================ EMAILS --}}
    @if ($tab === 'emails')
        <div x-data="{
                q: '',
                show: 'all',
                visible(el) {
                    const q = this.q.trim().toLowerCase();
                    if (q && !el.dataset.search.includes(q)) return false;
                    if (this.show === 'staff') return el.dataset.audience === 'staff';
                    if (this.show === 'customer') return el.dataset.audience === 'customer';
                    if (this.show === 'off') return el.dataset.active === '0';
                    return true;
                },
                count(section) { return [...section.querySelectorAll('[data-search]')].filter((el) => this.visible(el)).length; },
             }" class="space-y-7">
            <div class="flex flex-col md:flex-row gap-3 md:items-center md:justify-between">
                <div class="relative flex-1 max-w-xl">
                    <svg class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="search" x-model="q" placeholder="Search emails, forms or recipients…" class="w-full pl-10 pr-4 py-2.5 text-sm rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-accent/40">
                </div>
                <div class="inline-flex p-1 rounded-xl bg-slate-100 text-xs font-bold self-start">
                    @foreach (['all' => 'All', 'staff' => 'Staff alerts', 'customer' => 'Customer emails', 'off' => 'Switched off'] as $value => $label)
                        <button type="button" @click="show = '{{ $value }}'" class="px-3.5 py-2 rounded-lg transition-all" :class="show === '{{ $value }}' ? 'bg-white text-navy shadow-sm' : 'text-slate-500 hover:text-navy'">{{ $label }}</button>
                    @endforeach
                </div>
            </div>

            @foreach ($groups as $category => $items)
                <section x-show="count($el) > 0" class="space-y-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-lg bg-navy/5 text-navy grid place-items-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $categoryIcons[$category] ?? $categoryIcons['System'] }}"/></svg>
                        </div>
                        <h2 class="text-sm font-black uppercase tracking-wider text-navy">{{ $category }}</h2>
                        <span class="text-xs font-bold text-slate-400" x-text="count($el.closest('section'))"></span>
                    </div>
                    <div class="grid grid-cols-1 xl:grid-cols-2 gap-3">
                        @foreach ($items as $item)
                            @php
                                $t = $item['template'];
                                $e = $item['entry'];
                                $isCustomer = $e['audience'] === \App\Services\Email\EmailCatalog::CUSTOMER;
                                $to = $item['recipients']['to'];
                                $usesDefault = ! $isCustomer && empty($t->to);
                                $search = mb_strtolower(implode(' ', [$e['name'], $e['group'], $e['description'], $e['trigger'], $category, implode(' ', $to), implode(' ', $t->cc ?? []), implode(' ', $t->bcc ?? [])]));
                            @endphp
                            <article data-search="{{ $search }}" data-audience="{{ $e['audience'] }}" data-active="{{ $t->is_active ? '1' : '0' }}" x-show="visible($el)"
                                     class="group naoero-card bg-white border border-slate-200 hover:border-accent/60 hover:shadow-lg hover:shadow-navy/5 transition-all p-5 flex flex-col gap-3 {{ $t->is_active ? '' : 'opacity-75' }}">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            @if ($isCustomer)
                                                <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-black uppercase tracking-wider">Customer email</span>
                                            @else
                                                <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-black uppercase tracking-wider">Staff alert</span>
                                            @endif
                                            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ $e['group'] }}</span>
                                        </div>
                                        <a href="{{ route('admin.emails.templates.show', $t) }}" class="mt-1.5 block text-[15px] font-extrabold text-navy hover:text-navy-700 leading-snug">{{ $e['name'] }}</a>
                                    </div>
                                    @if ($canManage)
                                        <form method="POST" action="{{ route('admin.emails.templates.toggle', $t) }}" class="shrink-0">
                                            @csrf @method('PATCH')
                                            <button type="submit" role="switch" aria-checked="{{ $t->is_active ? 'true' : 'false' }}" title="{{ $t->is_active ? 'On: click to switch off' : 'Off: click to switch on' }}"
                                                    class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors {{ $t->is_active ? 'bg-emerald-500' : 'bg-slate-300' }}">
                                                <span class="inline-block h-5 w-5 rounded-full bg-white shadow transform transition-transform {{ $t->is_active ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                                            </button>
                                        </form>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $t->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $t->is_active ? 'On' : 'Off' }}</span>
                                    @endif
                                </div>
                                <p class="text-sm text-slate-600 leading-relaxed line-clamp-2">{{ $e['description'] }}</p>
                                <div class="flex items-center gap-2 text-xs text-slate-500">
                                    <svg class="w-3.5 h-3.5 shrink-0 text-accent-hover" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                    <span class="truncate">{{ $e['trigger'] }}</span>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-[11px] font-black uppercase tracking-wider text-slate-400 mr-0.5">To</span>
                                    @if ($isCustomer)
                                        <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-800 text-xs font-bold">The customer</span>
                                    @endif
                                    @foreach (array_slice($isCustomer ? ($t->to ?? []) : $to, 0, 2) as $address)
                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-xs font-semibold">{{ $address }}</span>
                                    @endforeach
                                    @php $more = count($isCustomer ? ($t->to ?? []) : $to) - 2 + count($t->cc ?? []) + count($t->bcc ?? []); @endphp
                                    @if ($more > 0)<span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-500 text-xs font-bold">+{{ $more }} more</span>@endif
                                    @if ($usesDefault)
                                        @if ($to)
                                            <span class="text-[11px] text-slate-400">(default recipients)</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 text-xs font-bold">Nobody yet: add recipients</span>
                                        @endif
                                    @endif
                                </div>
                                <div class="mt-auto pt-3 border-t border-slate-100 flex items-center justify-between gap-3">
                                    <p class="text-xs text-slate-500">
                                        @if ($item['sent30'])<strong class="text-navy">{{ number_format($item['sent30']) }}</strong> sent in 30 days · @endif
                                        {{ $t->last_sent_at ? 'last '.$ago($t->last_sent_at) : 'not sent yet' }}
                                    </p>
                                    <a href="{{ route('admin.emails.templates.show', $t) }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-navy text-white text-xs font-bold hover:bg-navy-700 transition-colors">
                                        {{ $canManage ? 'Edit' : 'View' }}
                                        <svg class="w-3.5 h-3.5 group-hover:translate-x-0.5 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                                    </a>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach

            <div x-show="[...$root.querySelectorAll('[data-search]')].every((el) => !visible(el))" x-cloak class="naoero-card bg-white border border-dashed border-slate-300 p-10 text-center">
                <p class="text-sm font-bold text-navy">No email matches</p>
                <p class="text-xs text-slate-500 mt-1">Try another word, or show all emails.</p>
            </div>
        </div>
    @endif

    {{-- ============================================================ SENT LOG --}}
    @if ($tab === 'log')
        <div x-data="{
                open: false, loading: false, email: null,
                async view(id) {
                    this.open = true; this.loading = true; this.email = null;
                    const res = await fetch(@js(url('admin/emails/log')) + '/' + id, { headers: { Accept: 'application/json' } });
                    this.email = res.ok ? await res.json() : { error: 'Could not open this email.' };
                    this.loading = false;
                },
             }" @keydown.escape.window="open = false" class="space-y-4">
            <form method="GET" class="flex flex-col md:flex-row gap-2">
                <input type="hidden" name="tab" value="log">
                <div class="relative flex-1">
                    <svg class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="Search subject or recipient" class="w-full pl-10 pr-4 py-2.5 text-sm rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-accent/40">
                </div>
                <select name="status" onchange="this.form.submit()" class="px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 bg-white font-semibold text-navy">
                    <option value="">Every status</option>
                    @foreach (['sent' => 'Sent', 'failed' => 'Failed', 'queued' => 'Sending', 'retrying' => 'Retrying', 'test' => 'Tests only'] as $v => $l)
                        <option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>
                    @endforeach
                </select>
                <select name="email" onchange="this.form.submit()" class="px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 bg-white font-semibold text-navy md:max-w-xs">
                    <option value="">Every email</option>
                    @foreach (collect($catalog)->groupBy('category', preserveKeys: true) as $category => $entries)
                        <optgroup label="{{ $category }}">
                            @foreach ($entries as $key => $entry)
                                <option value="{{ $key }}" @selected($filters['email'] === $key)>{{ $entry['name'] }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <button class="px-5 py-2.5 rounded-xl bg-navy text-white text-xs font-bold">Search</button>
                @if ($filters['search'] !== '' || $filters['status'] || $filters['email'])
                    <a href="{{ route('admin.emails.index', ['tab' => 'log']) }}" class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 text-center">Clear</a>
                @endif
            </form>

            <div class="naoero-card bg-white border border-slate-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="text-left px-5 py-3">Status</th>
                                <th class="text-left px-5 py-3">Email</th>
                                <th class="text-left px-5 py-3">To</th>
                                <th class="text-left px-5 py-3 whitespace-nowrap">Time</th>
                                <th class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($logs as $log)
                                @php [$label, $cls] = $statusBadge[$log->status] ?? [ucfirst($log->status), 'bg-slate-50 text-slate-600 border-slate-200']; @endphp
                                <tr class="hover:bg-slate-50/70 cursor-pointer" @click="view({{ $log->id }})">
                                    <td class="px-5 py-3.5 align-top">
                                        <span class="inline-flex px-2 py-0.5 rounded-md border text-[11px] font-black uppercase tracking-wider {{ $cls }}">{{ $label }}</span>
                                        @if ($log->is_test)<span class="ml-1 inline-flex px-1.5 py-0.5 rounded-md bg-violet-50 text-violet-700 text-[10px] font-black uppercase">Test</span>@endif
                                    </td>
                                    <td class="px-5 py-3.5 align-top min-w-[260px]">
                                        <p class="font-bold text-navy line-clamp-1">{{ $log->subject }}</p>
                                        <p class="text-xs text-slate-500">{{ $catalog[$log->template_key]['name'] ?? ($log->is_test ? 'Test email' : 'Email') }}</p>
                                        @if ($log->status === 'failed' && $log->error)
                                            <p class="mt-1 text-xs text-rose-600 line-clamp-1">{{ $log->error }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5 align-top text-xs text-slate-600">
                                        {{ implode(', ', array_slice($log->to ?? [], 0, 2)) }}
                                        @php $extra = count($log->to ?? []) - 2 + count($log->cc ?? []) + count($log->bcc ?? []); @endphp
                                        @if ($extra > 0)<span class="text-slate-400">+{{ $extra }}</span>@endif
                                    </td>
                                    <td class="px-5 py-3.5 align-top text-xs text-slate-500 whitespace-nowrap" title="{{ $when($log->created_at) }}">{{ $ago($log->created_at) }}</td>
                                    <td class="px-5 py-3.5 align-top text-right whitespace-nowrap">
                                        <span class="text-xs font-bold text-navy hover:underline">View</span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-5 py-14 text-center">
                                    <p class="text-sm font-bold text-navy">No emails yet</p>
                                    <p class="text-xs text-slate-500 mt-1">Emails appear here as soon as one is sent.</p>
                                </td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($logs->hasPages())
                    <div class="px-5 py-3 border-t border-slate-100">{{ $logs->links() }}</div>
                @endif
            </div>

            {{-- Viewer --}}
            <div x-show="open" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-navy-950/60 backdrop-blur-sm" @click="open = false"></div>
                <div x-show="open" x-transition class="relative w-full max-w-4xl max-h-[92vh] bg-white rounded-3xl shadow-2xl flex flex-col overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-100 flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <p class="text-[11px] font-black uppercase tracking-wider text-slate-400" x-text="email?.name || 'Email'"></p>
                            <h3 class="text-lg font-extrabold text-navy truncate" x-text="email?.subject || (loading ? 'Opening…' : '')"></h3>
                        </div>
                        <button type="button" @click="open = false" class="w-9 h-9 rounded-xl grid place-items-center text-slate-500 hover:bg-slate-100 shrink-0" aria-label="Close">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <template x-if="loading"><div class="p-16 grid place-items-center"><div class="w-8 h-8 border-4 border-slate-200 border-t-navy rounded-full animate-spin"></div></div></template>
                    <template x-if="email && !loading">
                        <div class="flex-1 overflow-y-auto">
                            <div class="px-6 py-4 grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-2 text-sm bg-slate-50/60 border-b border-slate-100">
                                <p><span class="text-slate-400 font-bold w-16 inline-block">Status</span> <span class="font-bold" :class="{ 'text-emerald-700': email.status === 'sent', 'text-rose-600': email.status === 'failed', 'text-amber-700': email.status === 'retrying', 'text-sky-700': email.status === 'queued' }" x-text="({ sent: 'Sent', failed: 'Failed', queued: 'Sending', retrying: 'Retrying' })[email.status] || email.status"></span> <span class="text-slate-400 text-xs" x-show="email.attempts > 1" x-text="'(' + email.attempts + ' tries)'"></span></p>
                                <p><span class="text-slate-400 font-bold w-16 inline-block">Time</span> <span x-text="email.sent || email.created"></span></p>
                                <p class="truncate"><span class="text-slate-400 font-bold w-16 inline-block">From</span> <span x-text="email.from"></span></p>
                                <p class="truncate" x-show="email.replyTo"><span class="text-slate-400 font-bold w-16 inline-block">Reply to</span> <span x-text="email.replyTo"></span></p>
                                <p class="md:col-span-2"><span class="text-slate-400 font-bold w-16 inline-block">To</span> <span x-text="(email.to || []).join(', ')"></span></p>
                                <p class="md:col-span-2" x-show="(email.cc || []).length"><span class="text-slate-400 font-bold w-16 inline-block">CC</span> <span x-text="(email.cc || []).join(', ')"></span></p>
                                <p class="md:col-span-2" x-show="(email.bcc || []).length"><span class="text-slate-400 font-bold w-16 inline-block">BCC</span> <span x-text="(email.bcc || []).join(', ')"></span></p>
                                <p class="md:col-span-2 text-amber-800" x-show="email.intended"><span class="font-bold">Test mode:</span> meant for <span x-text="email.intended ? [...(email.intended.to || []), ...(email.intended.cc || [])].join(', ') : ''"></span></p>
                            </div>
                            <div x-show="email.error" class="mx-6 mt-4 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-800"><strong>Why it failed:</strong> <span x-text="email.error"></span></div>
                            <div class="p-6">
                                <iframe sandbox="" :srcdoc="email.html || '<p style=&quot;font-family:sans-serif;color:#64748b&quot;>No content</p>'" class="w-full h-[56vh] rounded-2xl border border-slate-200 bg-[#eef2f8]" title="The email as sent"></iframe>
                            </div>
                        </div>
                    </template>
                    @if ($canManage)
                        <div class="px-6 py-3.5 border-t border-slate-100 flex justify-end" x-show="email && email.id">
                            <form method="POST" :action="@js(url('admin/emails/log')) + '/' + (email?.id || 0) + '/resend'" onsubmit="return confirm('Send this email again to the same people?')">
                                @csrf
                                <button class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-accent hover:bg-accent-hover text-navy text-xs font-extrabold">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                    Send again
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- ============================================================ SETTINGS --}}
    @if ($tab === 'settings')
        <div class="grid grid-cols-1 xl:grid-cols-5 gap-6 items-start">
            <form method="POST" action="{{ route('admin.emails.settings') }}" class="xl:col-span-3 space-y-5" x-data="{ enabled: @js((bool) $settings['enabled']) }">
                @csrf @method('PUT')
                <fieldset @disabled(! $canManage) class="space-y-5">
                    <div class="naoero-card bg-white border border-slate-200 p-6">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h3 class="text-base font-extrabold text-navy">Send emails</h3>
                                <p class="text-sm text-slate-500 mt-1">The main switch. Off: no email of any kind is sent (each email's own switch is kept).</p>
                            </div>
                            <input type="hidden" name="enabled" :value="enabled ? 1 : 0">
                            <button type="button" role="switch" :aria-checked="enabled" @click="enabled = !enabled" class="relative inline-flex h-7 w-12 items-center rounded-full transition-colors shrink-0" :class="enabled ? 'bg-emerald-500' : 'bg-slate-300'">
                                <span class="inline-block h-6 w-6 rounded-full bg-white shadow transform transition-transform" :class="enabled ? 'translate-x-5' : 'translate-x-0.5'"></span>
                            </button>
                        </div>
                        <div class="mt-5 pt-5 border-t border-slate-100">
                            <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Test mode: send every email only to</label>
                            <div class="flex gap-2">
                                <input type="email" name="redirect_to" x-ref="redirectTo" value="{{ old('redirect_to', $settings['redirect_to']) }}" placeholder="Leave empty to send emails to their real recipients" class="flex-1 min-w-0 px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40">
                                @if ($canManage)
                                    <button type="submit" form="send-test-now" title="Send a test email to this address now"
                                            @click="document.getElementById('send-test-now-to').value = $refs.redirectTo.value.trim() || @js($settings['alert_to'][0] ?? auth()->user()->email)"
                                            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-navy hover:bg-navy-700 text-white text-xs font-bold whitespace-nowrap">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                                        Send
                                    </button>
                                @endif
                            </div>
                            <p class="text-xs text-slate-500 mt-1.5">While testing, every email (customer emails too) goes to this one address instead, marked "[Test mode]". Leave empty for normal sending. <strong class="text-slate-600">Send</strong> emails a test to this address straight away.</p>
                        </div>
                    </div>

                    <div class="naoero-card bg-white border border-slate-200 p-6 space-y-4">
                        <div>
                            <h3 class="text-base font-extrabold text-navy">Default sender</h3>
                            <p class="text-sm text-slate-500 mt-1">Who emails come from, unless an email has its own sender. The address must be one the mail server may send from.</p>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">From name</label>
                                <input type="text" name="from_name" required maxlength="120" value="{{ old('from_name', $settings['from_name']) }}" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40">
                            </div>
                            <div>
                                <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">From address</label>
                                <input type="email" name="from_address" required value="{{ old('from_address', $settings['from_address']) }}" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Reply to <span class="normal-case font-semibold text-slate-400">(optional)</span></label>
                                <input type="email" name="reply_to" value="{{ old('reply_to', $settings['reply_to']) }}" placeholder="Replies go to the From address" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40">
                            </div>
                        </div>
                    </div>

                    <div class="naoero-card bg-white border border-slate-200 p-6 space-y-4">
                        <div>
                            <h3 class="text-base font-extrabold text-navy">Default alert recipients</h3>
                            <p class="text-sm text-slate-500 mt-1">Staff alerts with no To of their own go to these people. Give an alert its own recipients on its page to send it somewhere else.</p>
                        </div>
                        @foreach (['alert_to' => 'To', 'alert_cc' => 'CC', 'alert_bcc' => 'BCC'] as $field => $label)
                            <div>
                                <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">{{ $label }}</label>
                                @include('admin.emails._chips', ['name' => $field, 'values' => old($field, $settings[$field] ?? []), 'disabled' => ! $canManage])
                            </div>
                        @endforeach
                    </div>

                    <div class="naoero-card bg-white border border-slate-200 p-6 space-y-3">
                        <div>
                            <h3 class="text-base font-extrabold text-navy">Email footer</h3>
                            <p class="text-sm text-slate-500 mt-1">The small print at the bottom of every email.</p>
                        </div>
                        <textarea name="footer" rows="3" maxlength="1000" data-quill="false" class="no-editor w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40">{{ old('footer', $settings['footer']) }}</textarea>
                    </div>
                </fieldset>
                @if ($canManage)
                    <div class="flex justify-end">
                        <button class="px-6 py-3 rounded-xl bg-accent hover:bg-accent-hover text-navy font-extrabold text-sm shadow-md shadow-accent/20">Save settings</button>
                    </div>
                @endif
            </form>

            @if ($canManage)
                <form id="send-test-now" method="POST" action="{{ route('admin.emails.server.test') }}" class="hidden">
                    @csrf
                    <input type="hidden" name="test_to" id="send-test-now-to">
                </form>
            @endif
            <div class="xl:col-span-2 space-y-5 xl:sticky xl:top-24">
                <div class="naoero-card bg-white border border-slate-200 overflow-hidden" x-data="{ mailer: @js($savedServer['mailer'] ?? 'env') }">
                    <div class="p-6 bg-gradient-to-br from-navy to-[#0a2f86] text-white">
                        <p class="text-[11px] font-black uppercase tracking-wider text-accent">Mail server</p>
                        <p class="mt-1 text-lg font-extrabold">{{ $server['sending'] ? ($server['host'] ?? strtoupper($server['mailer'])) : 'Not sending' }}</p>
                        <dl class="mt-3 grid grid-cols-2 gap-y-1.5 text-xs">
                            <dt class="text-white/60">Settings from</dt><dd class="font-bold">{{ $server['source'] === 'admin' ? 'This page' : 'Server settings file' }}</dd>
                            @if ($server['host'])
                                <dt class="text-white/60">Port</dt><dd class="font-bold">{{ $server['port'] }} ({{ strtoupper($server['encryption']) }})</dd>
                                <dt class="text-white/60">Signs in as</dt><dd class="font-bold truncate">{{ $server['username'] ?: '—' }}</dd>
                                <dt class="text-white/60">Password</dt><dd class="font-bold">{{ $server['has_password'] ? 'Saved' : 'None' }}</dd>
                            @else
                                <dt class="text-white/60">Mailer</dt><dd class="font-bold">{{ $server['mailer'] }}</dd>
                            @endif
                        </dl>
                    </div>
                    <form method="POST" action="{{ route('admin.emails.server.test') }}" class="p-5 border-b border-slate-100 space-y-3">
                        @csrf
                        <div class="flex gap-2">
                            <input type="email" name="test_to" value="{{ auth()->user()->email }}" placeholder="Send a test email to…" class="flex-1 min-w-0 px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40" @disabled(! $canManage)>
                            <button class="px-4 py-2.5 rounded-xl bg-navy text-white text-xs font-bold whitespace-nowrap" @disabled(! $canManage)>Send test</button>
                        </div>
                        <button type="submit" onclick="this.form.test_to.value=''" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-navy hover:bg-slate-50" @disabled(! $canManage)>Test the connection only</button>
                    </form>
                    <form method="POST" action="{{ route('admin.emails.server') }}" class="p-5 space-y-3">
                        @csrf @method('PUT')
                        <fieldset @disabled(! $canServer) class="space-y-3">
                            <div>
                                <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Use</label>
                                <select name="mailer" x-model="mailer" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 bg-white font-semibold text-navy">
                                    <option value="env">The server settings file (.env)</option>
                                    <option value="smtp">This SMTP server</option>
                                    <option value="log">Pause: write emails to the log only</option>
                                </select>
                            </div>
                            <div x-show="mailer === 'smtp'" x-cloak class="space-y-3">
                                <div class="grid grid-cols-3 gap-2">
                                    <div class="col-span-2">
                                        <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Host</label>
                                        <input type="text" name="host" value="{{ old('host', $savedServer['host'] ?? $server['host']) }}" placeholder="smtp.example.com" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Port</label>
                                        <input type="number" name="port" value="{{ old('port', $savedServer['port'] ?? ($server['port'] ?: 465)) }}" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40">
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Security</label>
                                        <select name="encryption" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 bg-white">
                                            @foreach (['ssl' => 'SSL (port 465)', 'tls' => 'STARTTLS (port 587)', 'none' => 'None'] as $v => $l)
                                                <option value="{{ $v }}" @selected(($savedServer['encryption'] ?? 'ssl') === $v)>{{ $l }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Timeout (s)</label>
                                        <input type="number" name="timeout" min="5" max="120" value="{{ old('timeout', $savedServer['timeout'] ?? 20) }}" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Username</label>
                                    <input type="text" name="username" autocomplete="off" value="{{ old('username', $savedServer['username'] ?? $server['username']) }}" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40">
                                </div>
                                <div>
                                    <label class="block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5">Password</label>
                                    <input type="password" name="password" autocomplete="new-password" placeholder="{{ ! empty($savedServer['password']) ? 'Saved: leave empty to keep it' : 'The mailbox password' }}" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40">
                                    <p class="text-[11px] text-slate-400 mt-1">Kept encrypted. It is never shown again.</p>
                                </div>
                            </div>
                        </fieldset>
                        @if ($canServer)
                            <button class="w-full px-4 py-2.5 rounded-xl bg-accent hover:bg-accent-hover text-navy text-xs font-extrabold">Save mail server</button>
                        @else
                            <p class="text-xs text-slate-500">Changing the mail server needs the "integrations" permission.</p>
                        @endif
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
