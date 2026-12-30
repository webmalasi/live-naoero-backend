{{--
    An address field (To, CC, BCC). $name: the form field (sent as name[]),
    $values: the addresses, $placeholder, $locked: chips shown first that
    cannot be removed (e.g. "The customer"), $disabled.
--}}
@php
    $values = array_values($values ?? []);
    $locked = $locked ?? [];
    $disabled = $disabled ?? false;
@endphp
<div x-data="emailChips(@js($values), @js($disabled))" class="w-full">
    <div @click="$refs.input?.focus()"
         class="min-h-[46px] w-full flex flex-wrap items-center gap-1.5 px-2.5 py-2 rounded-xl border bg-white transition-all cursor-text"
         :class="error ? 'border-rose-300 ring-2 ring-rose-100' : 'border-slate-200 focus-within:border-accent focus-within:ring-2 focus-within:ring-accent/30'">
        @foreach ($locked as $lockedLabel)
            <span class="inline-flex items-center gap-1 pl-2 pr-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                {{ $lockedLabel }}
            </span>
        @endforeach
        <template x-for="(address, i) in list" :key="address">
            <span class="inline-flex items-center gap-1 pl-2.5 pr-1 py-1 rounded-lg bg-navy/[0.06] border border-navy/10 text-navy text-xs font-semibold">
                <span x-text="address"></span>
                <input type="hidden" name="{{ $name }}[]" :value="address">
                <button type="button" x-show="!disabled" @click.stop="remove(i)" class="w-5 h-5 rounded-md grid place-items-center text-navy/50 hover:text-rose-600 hover:bg-rose-50" :aria-label="'Remove ' + address">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </span>
        </template>
        <input x-ref="input" x-show="!disabled" type="email" x-model="draft" @keydown="key($event)" @paste="paste($event)" @blur="draft.trim() && add()"
               placeholder="{{ $placeholder ?? 'Type an email address and press Enter' }}"
               class="flex-1 min-w-[180px] border-0 p-1 text-sm focus:outline-none focus:ring-0 bg-transparent placeholder:text-slate-400">
        <span x-show="disabled && !list.length && !{{ $locked ? 'true' : 'false' }}" class="text-sm text-slate-400 px-1">{{ $emptyLabel ?? 'None' }}</span>
    </div>
    <p x-show="error" x-text="error" x-cloak class="mt-1 text-xs font-semibold text-rose-600"></p>
</div>
