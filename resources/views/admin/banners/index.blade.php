@extends('layouts.admin')

@section('title', 'Page Banners & Hero Images')

@section('content')
<div class="space-y-6" x-data='bannersFilter(@json($search), @json($status))' x-init="init()">

    <!-- Header & Statistics -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-2xl font-extrabold text-navy">Frontend Page Banners & Hero Manager</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-navy/10 text-navy border border-navy/20">
                    {{ $stats['total'] }} Pages
                </span>
            </div>
            <p class="text-sm text-ink-muted mt-1">Configure high-resolution banner images, hero headings, descriptions, and CTA button text/links for all frontend pages.</p>
        </div>

        <div class="flex items-center gap-3">
            <a href="{{ route('admin.banners.create') }}" 
               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-accent hover:bg-accent-hover text-navy font-bold text-sm shadow-md shadow-accent/20 transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
                </svg>
                <span>Add Page Banner</span>
            </a>
        </div>
    </div>

    <!-- Quick Stats Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="naoero-card p-4 bg-white border border-slate-200 flex items-center justify-between">
            <div>
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider block">Total Configured Pages</span>
                <span class="text-2xl font-extrabold text-navy mt-1 block">{{ $stats['total'] }}</span>
            </div>
            <div class="w-10 h-10 rounded-xl bg-navy/10 flex items-center justify-center text-navy font-bold">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
            </div>
        </div>

        <div class="naoero-card p-4 bg-white border border-slate-200 flex items-center justify-between">
            <div>
                <span class="text-xs font-bold text-emerald-600 uppercase tracking-wider block">Active Live Banners</span>
                <span class="text-2xl font-extrabold text-emerald-700 mt-1 block">{{ $stats['active'] }}</span>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-50 flex items-center justify-center text-emerald-600 font-bold">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
            </div>
        </div>

        <div class="naoero-card p-4 bg-white border border-slate-200 flex items-center justify-between">
            <div>
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider block">Inactive / Draft Banners</span>
                <span class="text-2xl font-extrabold text-slate-600 mt-1 block">{{ $stats['inactive'] }}</span>
            </div>
            <div class="w-10 h-10 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 font-bold">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                </svg>
            </div>
        </div>
    </div>

    <!-- Search and filters: as you type, no reload -->
    <div class="sticky top-16 z-20 -mx-1 px-1 py-2 bg-[#F5F7FB]/95 backdrop-blur">
        <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-3 space-y-3">
            <div class="relative">
                <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16z"/></svg>
                <input type="search" x-model="q" @input="apply()" x-ref="search" placeholder="Search banners by page, address, heading or words… (press / to search)" autofocus
                       class="w-full pl-10 pr-4 py-2.5 text-sm rounded-xl border border-slate-200 focus:ring-2 focus:ring-navy focus:border-navy">
            </div>
            <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs">
                <div class="flex items-center gap-1.5">
                    <span class="font-bold text-slate-500 uppercase tracking-wider text-[10px]">Status</span>
                    <template x-for="o in [['all','All'],['active','Live'],['inactive','Hidden']]" :key="o[0]">
                        <button type="button" @click="status = o[0]; apply()" :class="status === o[0] ? 'bg-navy text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'" class="px-3 py-1 rounded-full font-bold" x-text="o[1]"></button>
                    </template>
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="font-bold text-slate-500 uppercase tracking-wider text-[10px]">Pictures</span>
                    <template x-for="o in [['all','All'],['phone','Own phone picture'],['nophone','No phone picture']]" :key="o[0]">
                        <button type="button" @click="pictures = o[0]; apply()" :class="pictures === o[0] ? 'bg-navy text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'" class="px-3 py-1 rounded-full font-bold" x-text="o[1]"></button>
                    </template>
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="font-bold text-slate-500 uppercase tracking-wider text-[10px]">Button</span>
                    <template x-for="o in [['all','All'],['yes','With a button'],['no','No button']]" :key="o[0]">
                        <button type="button" @click="button = o[0]; apply()" :class="button === o[0] ? 'bg-navy text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'" class="px-3 py-1 rounded-full font-bold" x-text="o[1]"></button>
                    </template>
                </div>
                <div class="ml-auto flex items-center gap-3">
                    <span class="text-slate-500"><b class="text-navy" x-text="shown"></b> of <span x-text="total"></span> shown</span>
                    <button type="button" x-show="filtered" x-cloak @click="reset()" class="font-bold text-navy underline">Clear filters</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Banners Grid / List -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @forelse($banners as $banner)
            <div data-row
                 data-text="{{ mb_strtolower(implode(' ', [$banner->page_name, $banner->page_key, $banner->page_route, $banner->banner_heading, $banner->banner_description, $banner->banner_badge_text, $banner->banner_button_text])) }}"
                 data-status="{{ $banner->is_active ? 'active' : 'inactive' }}"
                 data-phone="{{ $banner->banner_image_mobile ? '1' : '0' }}"
                 data-button="{{ $banner->banner_button_text ? '1' : '0' }}"
                 class="naoero-card bg-white border border-slate-200 overflow-hidden flex flex-col justify-between shadow-sm hover:shadow-md transition-all">
                <div>
                    <!-- Banner Image with Overlay Preview -->
                    <div class="relative h-44 bg-navy-950 overflow-hidden group">
                        <img src="{{ $banner->banner_image_url }}" loading="lazy" decoding="async" 
                             alt="{{ $banner->page_name }}" 
                             class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                        <div class="absolute inset-0 bg-gradient-to-t from-navy-950/90 via-navy-950/40 to-transparent"></div>

                        <!-- Page Key & Badge -->
                        <div class="absolute top-3 left-3 flex flex-wrap gap-1">
                            <span class="px-2.5 py-1 rounded-lg text-[10px] font-extrabold uppercase tracking-wider bg-navy/80 text-accent border border-accent/30 shadow-md backdrop-blur-sm">
                                {{ $banner->page_key }}
                            </span>
                            @if($banner->banner_badge_text)
                                <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-white/20 text-white backdrop-blur-sm">
                                    {{ $banner->banner_badge_text }}
                                </span>
                            @endif
                        </div>

                        <!-- Live Status Badge -->
                        <div class="absolute top-3 right-3">
                            <form method="POST" action="{{ route('admin.banners.toggle-active', $banner) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" 
                                        class="px-2.5 py-1 rounded-full text-[11px] font-bold shadow-sm transition-all {{ $banner->is_active ? 'bg-emerald-500 hover:bg-emerald-600 text-white' : 'bg-slate-500 hover:bg-slate-600 text-white' }}">
                                    {{ $banner->is_active ? 'Live Active' : 'Hidden / Off' }}
                                </button>
                            </form>
                        </div>

                        <!-- Banner Heading & Route Preview -->
                        <div class="absolute bottom-3 left-3 right-3 text-white">
                            <span class="text-[11px] text-accent font-mono font-bold block truncate">
                                Route: {{ $banner->page_route ?: '/' . $banner->page_key }}
                            </span>
                            <h3 class="text-sm font-extrabold line-clamp-1 text-white mt-0.5">
                                {{ $banner->banner_heading }}
                            </h3>
                        </div>
                    </div>

                    <!-- Details Body -->
                    <div class="p-4 space-y-3">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                            <span class="text-xs font-bold text-navy">{{ $banner->page_name }}</span>
                            <span class="text-[11px] text-slate-400 font-mono">Order #{{ $banner->sort_order }}</span>
                        </div>

                        <p class="text-xs text-slate-600 line-clamp-2 leading-relaxed">
                            {{ $banner->banner_description ?: 'No description provided.' }}
                        </p>

                        <!-- CTA Button Preview -->
                        @if($banner->banner_button_text)
                            <div class="p-2.5 bg-slate-50 rounded-xl border border-slate-200 flex items-center justify-between text-xs">
                                <span class="text-slate-500 font-medium">Button Text:</span>
                                <span class="font-bold text-navy px-2 py-0.5 rounded bg-accent/30 text-[11px] flex items-center gap-1">
                                    {{ $banner->banner_button_text }} &rarr;
                                </span>
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Footer Actions -->
                <div class="p-4 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between">
                    <span class="text-[10px] text-slate-400 font-mono truncate max-w-[140px]">
                        Updated {{ $banner->updated_at->diffForHumans() }}
                    </span>

                    <div class="flex items-center gap-2">
                        <a href="{{ route('admin.banners.edit', $banner) }}" 
                           class="px-3 py-1.5 rounded-lg bg-navy text-white hover:bg-navy/90 font-bold text-xs transition-all flex items-center gap-1">
                            <svg class="w-3.5 h-3.5 text-accent" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            <span>Edit Banner</span>
                        </a>

                        <form method="POST" action="{{ route('admin.banners.destroy', $banner) }}" onsubmit="return confirm('Are you sure you want to delete banner for {{ $banner->page_name }}?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="p-1.5 text-rose-500 hover:text-rose-700 hover:bg-rose-50 rounded-lg transition-all" title="Delete">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                </svg>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-span-3 naoero-card p-12 text-center bg-white border border-slate-200">
                <svg class="w-12 h-12 text-slate-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
                <h3 class="text-base font-bold text-navy">No Page Banners Found</h3>
                <p class="text-xs text-slate-500 mt-1">Run seeds or add a new custom banner for frontend pages.</p>
                <a href="{{ route('admin.banners.create') }}" class="inline-block mt-4 px-4 py-2 rounded-xl bg-accent text-navy font-bold text-xs">
                    Create First Banner
                </a>
            </div>
        @endforelse
    </div>

    <p x-show="total > 0 && shown === 0" x-cloak class="p-8 text-center bg-white rounded-2xl border border-slate-200 text-sm text-slate-500 font-bold">No banner matches these filters.</p>

</div>
@endsection

@push('scripts')
<script>
function bannersFilter(initialQ, initialStatus) {
    return {
        q: initialQ || '', status: initialStatus || 'all', pictures: 'all', button: 'all',
        shown: 0, total: 0,
        get filtered() { return this.q !== '' || this.status !== 'all' || this.pictures !== 'all' || this.button !== 'all'; },
        init() {
            this.total = this.$root.querySelectorAll('[data-row]').length;
            this.apply();
            window.addEventListener('keydown', (e) => {
                if (e.key === '/' && !/input|textarea|select/i.test(document.activeElement?.tagName ?? '')) { e.preventDefault(); this.$refs.search.focus(); }
            });
        },
        reset() { this.q = ''; this.status = 'all'; this.pictures = 'all'; this.button = 'all'; this.apply(); },
        apply() {
            const words = this.q.trim().toLowerCase().split(/\s+/).filter(Boolean);
            let shown = 0;
            this.$root.querySelectorAll('[data-row]').forEach((card) => {
                const d = card.dataset;
                const ok = words.every((w) => d.text.includes(w))
                    && (this.status === 'all' || d.status === this.status)
                    && (this.pictures === 'all' || (this.pictures === 'phone' ? d.phone === '1' : d.phone === '0'))
                    && (this.button === 'all' || (this.button === 'yes' ? d.button === '1' : d.button === '0'));
                card.classList.toggle('hidden', !ok);
                if (ok) shown++;
            });
            this.shown = shown;
            const url = new URL(window.location.href);
            this.q ? url.searchParams.set('search', this.q) : url.searchParams.delete('search');
            this.status !== 'all' ? url.searchParams.set('status', this.status) : url.searchParams.delete('status');
            history.replaceState(null, '', url);
        },
    };
}
</script>
@endpush
