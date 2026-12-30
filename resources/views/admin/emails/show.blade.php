@extends('layouts.admin')

@section('title', $entry['name'].' - Email Alerts')

@php
    $isCustomer = $entry['audience'] === \App\Services\Email\EmailCatalog::CUSTOMER;
    $defaultTo = $settings['alert_to'] ?? [];
    $tz = config('app.timezone');
    $field = 'w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 bg-white focus:outline-none focus:border-accent focus:ring-2 focus:ring-accent/30 disabled:bg-slate-50 disabled:text-slate-500';
    $label = 'block text-xs font-black uppercase tracking-wider text-slate-500 mb-1.5';
    $state = [
        'is_active' => (bool) old('is_active', $template->is_active),
        'from_name' => old('from_name', $template->from_name),
        'from_address' => old('from_address', $template->from_address),
        'reply_to' => old('reply_to', $template->reply_to),
        'subject' => old('subject', $template->subject),
        'heading' => old('heading', $template->heading),
        'body' => old('body', $template->body),
        'button_label' => old('button_label', $template->button_label),
        'button_url' => old('button_url', $template->button_url),
    ];
    $open = '&#123;&#123;';
    $close = '&#125;&#125;';
    $statusDot = ['sent' => 'bg-emerald-500', 'failed' => 'bg-rose-500', 'queued' => 'bg-sky-500', 'retrying' => 'bg-amber-500'];
@endphp

@section('content')
@include('admin.emails._chips-script')
@include('admin.content_pages._rich_editor')
<div class="max-w-7xl mx-auto" x-data="emailEditor(@js($state), @js($preview['html']), @js($preview['subject']))" x-init="init()">

    {{-- Header --}}
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 mb-6">
        <div class="min-w-0">
            <a href="{{ route('admin.emails.index') }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-navy">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                Email Alerts
            </a>
            <div class="mt-2 flex items-center gap-2 flex-wrap">
                @if ($isCustomer)
                    <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-black uppercase tracking-wider">Customer email</span>
                @else
                    <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-black uppercase tracking-wider">Staff alert</span>
                @endif
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ $entry['category'] }} · {{ $entry['group'] }}</span>
            </div>
            <h1 class="mt-1 text-2xl font-extrabold text-navy tracking-tight">{{ $entry['name'] }}</h1>
            <p class="text-sm text-ink-muted mt-1 max-w-3xl">{{ $entry['description'] }}</p>
            <p class="mt-2 inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500">
                <svg class="w-3.5 h-3.5 text-accent-hover" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                Sent when: {{ $entry['trigger'] }}
            </p>
        </div>
        <div class="flex items-center gap-3 shrink-0">
            <div class="flex items-center gap-2.5 px-4 py-2.5 rounded-2xl bg-white border border-slate-200">
                <span class="text-sm font-bold" :class="f.is_active ? 'text-emerald-700' : 'text-slate-500'" x-text="f.is_active ? 'On' : 'Off'"></span>
                <button type="button" role="switch" :aria-checked="f.is_active" @click="f.is_active = !f.is_active; dirty = true" @disabled(! $canManage)
                        class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors" :class="f.is_active ? 'bg-emerald-500' : 'bg-slate-300'">
                    <span class="inline-block h-5 w-5 rounded-full bg-white shadow transform transition-transform" :class="f.is_active ? 'translate-x-5' : 'translate-x-0.5'"></span>
                </button>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        {{-- ======================================================= FORM --}}
        <form x-ref="form" method="POST" action="{{ route('admin.emails.templates.update', $template) }}" class="xl:col-span-7 space-y-5"
              @input.debounce.500ms="dirty = true; refresh()" @chips-changed="dirty = true; refresh()" @submit="dirty = false">
            @csrf @method('PUT')
            <input type="hidden" name="is_active" :value="f.is_active ? 1 : 0">
            <fieldset @disabled(! $canManage) class="space-y-5">

                {{-- Recipients --}}
                <section class="naoero-card bg-white border border-slate-200 p-6 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 grid place-items-center shrink-0"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg></div>
                        <div>
                            <h2 class="text-base font-extrabold text-navy">Recipients</h2>
                            <p class="text-sm text-slate-500">
                                @if ($isCustomer)
                                    Goes to the person who filled in the form. Add staff below to get a copy.
                                @else
                                    Leave To empty to use the <a href="{{ route('admin.emails.index', ['tab' => 'settings']) }}" class="font-bold text-navy underline decoration-accent">default alert recipients</a>{{ $defaultTo ? ' ('.implode(', ', array_slice($defaultTo, 0, 2)).(count($defaultTo) > 2 ? '…' : '').')' : '' }}.
                                @endif
                            </p>
                        </div>
                    </div>
                    <div>
                        <label class="{{ $label }}">To</label>
                        @include('admin.emails._chips', [
                            'name' => 'to',
                            'values' => old('to', $template->to ?? []),
                            'locked' => $isCustomer ? ['The customer'] : [],
                            'placeholder' => $isCustomer ? 'Add more people (optional)' : ($defaultTo ? 'Default recipients: type to send elsewhere' : 'Type an email address and press Enter'),
                            'disabled' => ! $canManage,
                            'emptyLabel' => $isCustomer ? 'The customer' : 'Default alert recipients',
                        ])
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="{{ $label }}">CC</label>
                            @include('admin.emails._chips', ['name' => 'cc', 'values' => old('cc', $template->cc ?? []), 'placeholder' => 'Copy to…', 'disabled' => ! $canManage])
                        </div>
                        <div>
                            <label class="{{ $label }}">BCC <span class="normal-case font-semibold text-slate-400">(hidden copy)</span></label>
                            @include('admin.emails._chips', ['name' => 'bcc', 'values' => old('bcc', $template->bcc ?? []), 'placeholder' => 'Hidden copy to…', 'disabled' => ! $canManage])
                        </div>
                    </div>
                </section>

                {{-- Sender --}}
                <section class="naoero-card bg-white border border-slate-200 p-6 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-9 h-9 rounded-xl bg-accent/20 text-navy grid place-items-center shrink-0"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg></div>
                        <div>
                            <h2 class="text-base font-extrabold text-navy">Sender</h2>
                            <p class="text-sm text-slate-500">Empty fields use the default sender: <strong class="text-navy">{{ $settings['from_name'] }} &lt;{{ $settings['from_address'] }}&gt;</strong>.</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="{{ $label }}">From name</label>
                            <input type="text" name="from_name" x-model="f.from_name" maxlength="120" placeholder="{{ $settings['from_name'] }}" class="{{ $field }}">
                        </div>
                        <div>
                            <label class="{{ $label }}">From address</label>
                            <input type="email" name="from_address" x-model="f.from_address" placeholder="{{ $settings['from_address'] }}" class="{{ $field }}">
                        </div>
                        <div class="md:col-span-2">
                            <label class="{{ $label }}">Reply to</label>
                            <input type="text" name="reply_to" x-model="f.reply_to" @focus="last = 'reply_to'" maxlength="190" placeholder="{{ $settings['reply_to'] ?: 'Replies go to the From address' }}" class="{{ $field }}">
                            @unless ($isCustomer)
                                <p class="text-xs text-slate-500 mt-1.5">Use a placeholder such as <code class="px-1 py-0.5 rounded bg-slate-100 text-navy">@{{email}}</code> so pressing Reply answers the customer directly.</p>
                            @endunless
                        </div>
                    </div>
                </section>

                {{-- Message --}}
                <section class="naoero-card bg-white border border-slate-200 p-6 space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 grid place-items-center shrink-0"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg></div>
                        <div>
                            <h2 class="text-base font-extrabold text-navy">Message</h2>
                            <p class="text-sm text-slate-500">Click a placeholder below to insert it where your cursor is. It is replaced with the real details when the email is sent.</p>
                        </div>
                    </div>

                    <div class="rounded-2xl bg-slate-50 border border-slate-200 p-3.5">
                        <p class="text-[11px] font-black uppercase tracking-wider text-slate-500 mb-2">Placeholders</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($samples as $key => $sample)
                                <button type="button" @click="insert('{{ $key }}')" title="Example: {{ is_array($sample) ? 'a table of every field' : $sample }}"
                                        class="group/ph inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:border-accent hover:bg-accent/10 text-xs font-mono font-semibold text-navy transition-colors">
                                    <span class="text-slate-400">{!! $open !!}</span>{{ $key }}<span class="text-slate-400">{!! $close !!}</span>
                                </button>
                            @endforeach
                        </div>
                        <p class="text-[11px] text-slate-500 mt-2"><code class="text-navy">@{{details}}</code> on a line of its own becomes a neat table of everything the person filled in.</p>
                        <p x-show="copied" x-transition x-cloak class="text-[11px] font-bold text-emerald-700 mt-1" x-text="copied"></p>
                    </div>

                    <div>
                        <label class="{{ $label }}">Subject</label>
                        <input type="text" name="subject" x-ref="subject" x-model="f.subject" @focus="last = 'subject'" required maxlength="250" class="{{ $field }} font-semibold">
                    </div>
                    <div>
                        <label class="{{ $label }}">Heading <span class="normal-case font-semibold text-slate-400">(the large title inside the email)</span></label>
                        <input type="text" name="heading" x-ref="heading" x-model="f.heading" @focus="last = 'heading'" maxlength="250" class="{{ $field }}">
                    </div>
                    <div @focusin="last = 'body'">
                        <label class="{{ $label }}">Message</label>
                        <div x-ref="body" x-rich="f.body" class="email-body-editor"></div>
                        <input type="hidden" name="body" :value="f.body">
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                        <div class="md:col-span-2">
                            <label class="{{ $label }}">Button text</label>
                            <input type="text" name="button_label" x-ref="button_label" x-model="f.button_label" @focus="last = 'button_label'" maxlength="80" placeholder="No button" class="{{ $field }}">
                        </div>
                        <div class="md:col-span-3">
                            <label class="{{ $label }}">Button link</label>
                            <input type="text" name="button_url" x-ref="button_url" x-model="f.button_url" @focus="last = 'button_url'" maxlength="500" placeholder="https://… or @{{admin_link}}" class="{{ $field }} font-mono text-xs">
                        </div>
                    </div>
                    <p x-show="unknown.length" x-cloak class="text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2">
                        Unknown placeholder: <span x-text="unknown.map((u) => '@{{' + u + '}}').join(', ')"></span>. It will show as typed. Check the spelling against the list above.
                    </p>
                </section>
            </fieldset>

            @if ($canManage)
                <div class="sticky bottom-4 z-20">
                    <div class="flex items-center justify-between gap-3 p-3 pl-5 rounded-2xl bg-navy text-white shadow-2xl shadow-navy/30">
                        <p class="text-sm font-semibold">
                            <span x-show="dirty" class="inline-flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-accent animate-pulse"></span> Unsaved changes</span>
                            <span x-show="!dirty" class="text-white/70">All changes saved</span>
                        </p>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="if (confirm('Put back the original wording and recipients of this email? Your changes to it are lost.')) $refs.reset.submit()"
                                    class="px-4 py-2.5 rounded-xl text-xs font-bold text-white/80 hover:text-white hover:bg-white/10">Reset to original</button>
                            <button type="submit" class="px-6 py-2.5 rounded-xl bg-accent hover:bg-accent-hover text-navy text-sm font-extrabold">Save email</button>
                        </div>
                    </div>
                </div>
            @endif
        </form>
        @if ($canManage)
            <form x-ref="reset" method="POST" action="{{ route('admin.emails.templates.reset', $template) }}" class="hidden">@csrf</form>
        @endif

        {{-- ======================================================= PREVIEW --}}
        <aside class="xl:col-span-5 space-y-5 xl:sticky xl:top-24">
            <div class="naoero-card bg-white border border-slate-200 overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <h2 class="text-sm font-black uppercase tracking-wider text-navy">Live preview</h2>
                        <span x-show="loading" x-cloak class="w-3.5 h-3.5 border-2 border-slate-200 border-t-navy rounded-full animate-spin"></span>
                    </div>
                    <div class="inline-flex p-0.5 rounded-lg bg-slate-100">
                        <button type="button" @click="device = 'desktop'" class="px-2.5 py-1.5 rounded-md" :class="device === 'desktop' ? 'bg-white shadow-sm text-navy' : 'text-slate-500'" aria-label="Computer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                        </button>
                        <button type="button" @click="device = 'mobile'" class="px-2.5 py-1.5 rounded-md" :class="device === 'mobile' ? 'bg-white shadow-sm text-navy' : 'text-slate-500'" aria-label="Phone">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                        </button>
                    </div>
                </div>
                <div class="px-5 py-3 text-xs space-y-1 bg-slate-50/70 border-b border-slate-100">
                    <p class="truncate"><span class="inline-block w-14 font-bold text-slate-400">From</span><span class="text-slate-700" x-text="from"></span></p>
                    <p class="truncate"><span class="inline-block w-14 font-bold text-slate-400">To</span><span class="text-slate-700" x-text="recipientsText()"></span></p>
                    <p class="truncate" x-show="replyTo"><span class="inline-block w-14 font-bold text-slate-400">Reply to</span><span class="text-slate-700" x-text="replyTo"></span></p>
                    <p class="truncate"><span class="inline-block w-14 font-bold text-slate-400">Subject</span><span class="font-bold text-navy" x-text="subject"></span></p>
                </div>
                <div class="bg-[#eef2f8] p-3 flex justify-center">
                    <iframe sandbox="allow-same-origin" :srcdoc="html" @load="fit($el)" title="Email preview" class="bg-[#eef2f8] rounded-xl transition-all duration-300 min-h-[480px]" :class="device === 'mobile' ? 'w-[375px] border-8 border-navy rounded-[28px]' : 'w-full'"></iframe>
                </div>
                <p class="px-5 py-2.5 text-[11px] text-slate-400 border-t border-slate-100">Shown with example details. Real emails use the real ones.</p>
            </div>

            @if ($canManage)
                <div class="naoero-card bg-white border border-slate-200 p-5 space-y-3">
                    <div>
                        <h2 class="text-sm font-black uppercase tracking-wider text-navy">Send a test</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Sends this email as it is on screen (saved or not), with the example details, to one address only.</p>
                    </div>
                    <div class="flex gap-2">
                        <input type="email" x-model="testTo" placeholder="you@example.com" class="{{ $field }} flex-1 min-w-0">
                        <button type="button" @click="sendTest()" :disabled="testing" class="px-4 py-2.5 rounded-xl bg-navy text-white text-xs font-bold whitespace-nowrap disabled:opacity-60 inline-flex items-center gap-2">
                            <span x-show="testing" class="w-3.5 h-3.5 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                            Send test
                        </button>
                    </div>
                    <p x-show="testResult" x-cloak class="text-xs font-semibold rounded-xl px-3 py-2" :class="testOk ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200'" x-text="testResult"></p>
                </div>
            @endif

            <div class="naoero-card bg-white border border-slate-200 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-sm font-black uppercase tracking-wider text-navy">Recently sent</h2>
                    <a href="{{ route('admin.emails.index', ['tab' => 'log', 'email' => $template->key]) }}" class="text-xs font-bold text-navy hover:underline">See all</a>
                </div>
                <ul class="space-y-2.5">
                    @forelse ($recent as $r)
                        <li class="flex items-start gap-2.5 text-xs">
                            <span class="mt-1 w-2 h-2 rounded-full shrink-0 {{ $statusDot[$r->status] ?? 'bg-slate-400' }}" title="{{ ucfirst($r->status) }}"></span>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-slate-700 truncate">{{ implode(', ', $r->to ?? []) }} @if ($r->is_test)<span class="ml-1 px-1 rounded bg-violet-50 text-violet-700 text-[10px] font-black uppercase">Test</span>@endif</p>
                                <p class="text-slate-400">{{ $r->created_at->timezone($tz)->format('j M Y, H:i') }} · {{ ucfirst($r->status) }}</p>
                            </div>
                        </li>
                    @empty
                        <li class="text-xs text-slate-500">Not sent yet.</li>
                    @endforelse
                </ul>
            </div>
        </aside>
    </div>
</div>

<style>
    .email-body-editor .ql-editor { min-height: 15rem; font-size: 0.9rem; line-height: 1.65; }
</style>
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('emailEditor', (state, html, subject) => ({
        f: state,
        html,
        subject,
        from: @js(trim(($template->from_name ?: $settings['from_name']).' <'.($template->from_address ?: $settings['from_address']).'>')),
        replyTo: null,
        recipients: null,
        unknown: [],
        device: 'desktop',
        loading: false,
        dirty: false,
        last: 'body',
        copied: '',
        testTo: @js(auth()->user()->email),
        testing: false,
        testResult: '',
        testOk: false,
        timer: null,
        init() {
            this.$watch('f.body', () => { this.dirty = true; this.refresh(); });
            window.addEventListener('beforeunload', (e) => { if (this.dirty && @js($canManage)) { e.preventDefault(); e.returnValue = ''; } });
            this.refresh(0);
        },
        formData() {
            const data = new FormData(this.$refs.form);
            data.delete('_method');
            data.set('body', this.f.body ?? '');
            return data;
        },
        refresh(wait = 350) {
            if (!@js($canManage)) return;
            clearTimeout(this.timer);
            this.timer = setTimeout(async () => {
                this.loading = true;
                try {
                    const res = await fetch(@js(route('admin.emails.templates.preview', $template)), { method: 'POST', body: this.formData(), headers: { Accept: 'application/json' } });
                    if (res.ok) {
                        const out = await res.json();
                        Object.assign(this, { html: out.html, subject: out.subject, from: out.from, replyTo: out.replyTo, recipients: out.recipients, unknown: out.unknown });
                    }
                } finally {
                    this.loading = false;
                }
            }, wait);
        },
        fit(frame) {
            // No scripts run in the preview; it only grows to show the whole email.
            try { frame.style.height = (frame.contentDocument.documentElement.scrollHeight + 4) + 'px'; } catch (e) { frame.style.height = '720px'; }
        },
        recipientsText() {
            if (!this.recipients) return @js($isCustomer ? 'The customer' : (implode(', ', $template->to ?: $defaultTo) ?: 'Nobody yet'));
            const r = this.recipients;
            const to = r.to.map((a) => a === 'customer@example.com' ? 'The customer' : a);
            const parts = [to.join(', ') || 'Nobody yet: add a recipient'];
            if (r.cc.length) parts.push('CC ' + r.cc.join(', '));
            if (r.bcc.length) parts.push('BCC ' + r.bcc.join(', '));
            return parts.join(' · ');
        },
        insert(key) {
            const token = '{' + '{' + key + '}' + '}';
            if (this.last === 'body') {
                const host = this.$refs.body.querySelector('.ql-container');
                const quill = host && window.Quill ? Quill.find(host) : null;
                if (quill) {
                    const range = quill.getSelection(true) || { index: quill.getLength() - 1 };
                    quill.insertText(range.index, token, 'user');
                    quill.setSelection(range.index + token.length, 0, 'silent');
                    return;
                }
            }
            const input = this.$refs[this.last] || this.$refs.subject;
            if (input && input.tagName === 'INPUT') {
                const start = input.selectionStart ?? input.value.length;
                const end = input.selectionEnd ?? input.value.length;
                const model = input.getAttribute('x-model').replace('f.', '');
                this.f[model] = input.value.slice(0, start) + token + input.value.slice(end);
                this.$nextTick(() => { input.focus(); input.setSelectionRange(start + token.length, start + token.length); });
                this.dirty = true;
                this.refresh();
                return;
            }
            navigator.clipboard?.writeText(token);
            this.copied = token + ' copied: paste it where you need it.';
            setTimeout(() => this.copied = '', 2500);
        },
        async sendTest() {
            if (!this.testTo) { this.testOk = false; this.testResult = 'Type the address to send the test to.'; return; }
            this.testing = true; this.testResult = '';
            const data = this.formData();
            data.set('test_to', this.testTo);
            data.set('use_draft', '1');
            try {
                const res = await fetch(@js(route('admin.emails.templates.test', $template)), { method: 'POST', body: data, headers: { Accept: 'application/json' } });
                const out = await res.json().catch(() => ({}));
                this.testOk = res.ok && out.ok;
                this.testResult = out.message || (out.errors ? Object.values(out.errors).flat()[0] : 'Could not send the test.');
            } catch (e) {
                this.testOk = false; this.testResult = 'Could not reach the server. Try again.';
            } finally {
                this.testing = false;
            }
        },
    }));
});
</script>
@endsection
