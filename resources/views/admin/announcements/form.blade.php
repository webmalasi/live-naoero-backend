@extends('layouts.admin')

@php
    $a = $announcement;
    $tz = config('app.timezone');
    $local = fn ($v) => $v ? \Carbon\Carbon::parse($v)->timezone($tz)->format('Y-m-d\TH:i') : '';
    $input = 'w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40';
    $label = 'block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5';
@endphp

@section('title', $a ? 'Edit customer notification' : 'New customer notification')

@section('content')
<div class="max-w-6xl mx-auto space-y-6" x-data="{
    title: @js(old('title', $a->title ?? '')),
    body: @js(old('body', $a->body ?? '')),
    linkLabel: @js(old('link_label', $a->link_label ?? '')),
    link: @js(old('link_url', $a->link_url ?? '')),
}">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <a href="{{ route('admin.announcements.index') }}" class="text-xs font-bold text-ink-muted hover:text-navy">&larr; Customer Notifications</a>
            <h1 class="text-2xl font-extrabold text-navy tracking-tight mt-1">{{ $a ? 'Edit notification' : 'New notification for every customer' }}</h1>
            <p class="text-sm text-ink-muted mt-1">It goes into every customer's notifications on the website and in the app, and to their phones if you tick it.</p>
        </div>
        @if ($a)
            <div class="flex gap-3 text-xs font-bold">
                <span class="px-3 py-2 rounded-xl bg-slate-100 text-navy">Received by {{ number_format($a->stats['sent']) }}</span>
                <span class="px-3 py-2 rounded-xl bg-emerald-50 text-emerald-800">Read by {{ number_format($a->stats['read']) }}</span>
            </div>
        @endif
    </div>

    @if ($errors->any())
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-sm text-rose-800">
            @foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-[1fr_360px] gap-6 items-start">
        <form method="POST" action="{{ $a ? route('admin.announcements.update', $a->id) : route('admin.announcements.store') }}" class="naoero-card p-6 bg-white border border-slate-200 shadow-sm space-y-5">
            @csrf
            @if ($a) @method('PUT') @endif

            <div>
                <label class="{{ $label }}" for="title">Title <span class="text-rose-500">*</span></label>
                <input id="title" name="title" x-model="title" maxlength="200" required class="{{ $input }} font-bold" placeholder="e.g. New Brisbane flights from March">
            </div>
            <div>
                <label class="{{ $label }}" for="body">Message <span class="text-rose-500">*</span></label>
                <textarea id="body" name="body" x-model="body" maxlength="2000" rows="5" required class="{{ $input }}" placeholder="What customers need to know."></textarea>
                <p class="mt-1 text-[11px] text-ink-muted"><span x-text="body.length"></span>/2000. Phones show about the first 150 characters.</p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-[2fr_1fr] gap-4">
                <div>
                    <label class="{{ $label }}" for="link_url">Opens (optional)</label>
                    <input id="link_url" name="link_url" x-model="link" class="{{ $input }} font-mono" placeholder="/specials or https://...">
                    <p class="mt-1 text-[11px] text-ink-muted">A page on our website starting with /, or a whole web address.</p>
                </div>
                <div>
                    <label class="{{ $label }}" for="link_label">Button text</label>
                    <input id="link_label" name="link_label" x-model="linkLabel" maxlength="60" class="{{ $input }}" placeholder="View details">
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="{{ $label }}" for="starts_at">Send at</label>
                    <input id="starts_at" type="datetime-local" name="starts_at" value="{{ old('starts_at', $local($a->starts_at ?? null)) }}" class="{{ $input }}">
                    <p class="mt-1 text-[11px] text-ink-muted">Empty: straight away. Times are {{ $tz }}.</p>
                </div>
                <div>
                    <label class="{{ $label }}" for="ends_at">Remove at</label>
                    <input id="ends_at" type="datetime-local" name="ends_at" value="{{ old('ends_at', $local($a->ends_at ?? null)) }}" class="{{ $input }}">
                    <p class="mt-1 text-[11px] text-ink-muted">Empty: stays until deleted. After this it leaves every inbox.</p>
                </div>
            </div>
            <div class="flex flex-col sm:flex-row gap-3">
                <label class="flex items-start gap-3 p-3 rounded-xl border border-slate-200 flex-1 cursor-pointer">
                    <input type="hidden" name="send_push" value="0">
                    <input type="checkbox" name="send_push" value="1" class="mt-0.5 rounded" @checked(old('send_push', $a->send_push ?? true))>
                    <span><span class="block text-sm font-bold text-navy">Phone notification</span><span class="block text-xs text-ink-muted">Also pops up on phones with the app.</span></span>
                </label>
                <label class="flex items-start gap-3 p-3 rounded-xl border border-slate-200 flex-1 cursor-pointer">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="mt-0.5 rounded" @checked(old('is_active', $a->is_active ?? true))>
                    <span><span class="block text-sm font-bold text-navy">Switched on</span><span class="block text-xs text-ink-muted">Off: taken out of every inbox.</span></span>
                </label>
            </div>
            <div class="flex items-center justify-end gap-3 pt-2 border-t border-slate-100">
                <a href="{{ route('admin.announcements.index') }}" class="px-4 py-2.5 rounded-xl text-xs font-bold text-navy hover:bg-slate-100">Cancel</a>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-accent hover:bg-accent-hover text-navy font-extrabold text-xs shadow-md shadow-accent/20">
                    {{ $a ? 'Save changes' : 'Send to every customer' }}
                </button>
            </div>
        </form>

        {{-- How it looks in the inbox --}}
        <div class="lg:sticky lg:top-6 space-y-3">
            <p class="text-xs font-bold uppercase tracking-wider text-ink-muted">Preview</p>
            <div class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4 flex gap-3">
                <span class="w-10 h-10 shrink-0 rounded-full bg-[#EEF1FC] text-navy flex items-center justify-center">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/></svg>
                </span>
                <div class="min-w-0">
                    <p class="text-sm font-bold text-navy break-words" x-text="title || 'Your title'"></p>
                    <p class="mt-1 text-sm text-navy/75 whitespace-pre-line break-words" x-text="body || 'Your message'"></p>
                    <p class="mt-2 text-xs font-bold text-navy underline" x-show="link" x-text="linkLabel || 'View details'"></p>
                </div>
            </div>
            <div class="rounded-2xl bg-slate-900 text-white p-3 flex gap-3 shadow-lg">
                <img src="{{ asset('assets/logo.png') }}" alt="" class="w-9 h-9 rounded-lg bg-white object-contain p-1">
                <div class="min-w-0">
                    <p class="text-[11px] text-white/60">Naoero Airlines · now</p>
                    <p class="text-sm font-bold truncate" x-text="title || 'Your title'"></p>
                    <p class="text-xs text-white/80 line-clamp-2" x-text="body || 'Your message'"></p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
