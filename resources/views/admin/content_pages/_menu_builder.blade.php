{{--
    A plain menu editor for the website's header and footer. It edits the same
    sections as the rest of the page editor ("menus" on the header; "columns",
    "social", "bottom" and "logins" on the footer) and writes each menu back as
    the lines the website reads ("Label | /address", "> " for a link under the
    one above), so nothing else needs to change.
--}}
@php
    $isHeader = $page->slug === 'header';
    // Pages and destinations to choose from when typing an address.
    $pickPages = \App\Models\ContentPage::query()
        ->whereNotNull('path')->where('path', '!=', '')->where('path', 'not like', '%#%')
        ->orderBy('title')->get(['title', 'path'])
        ->map(fn ($p) => ['label' => $p->title, 'url' => $p->path]);
    $pickDestinations = \App\Models\Destination::query()->orderBy('name')->get(['name', 'slug'])
        ->map(fn ($d) => ['label' => 'Destination: '.$d->name, 'url' => '/destinations/'.$d->slug]);
    $pickExtra = collect([
        ['label' => 'Home', 'url' => '/'],
        ['label' => 'Destinations', 'url' => '/destinations'],
        ['label' => 'Specials', 'url' => '/specials'],
        ['label' => 'Contact', 'url' => '/contact-us'],
        ['label' => 'Flight Schedule', 'url' => '/travel-info/flight-schedule'],
    ]);
    $picks = $pickExtra->concat($pickPages)->concat($pickDestinations)->unique('url')->values();
@endphp

<datalist id="menu-addresses">
    @foreach($picks as $pick)
        <option value="{{ $pick['url'] }}">{{ $pick['label'] }}</option>
    @endforeach
</datalist>

<div x-data="menuBuilder(@js($isHeader))" x-init="start()" class="space-y-6">

    {{-- Menus (header) or link columns (footer) --}}
    <template x-for="section in menuSections()" :key="section._id">
        <div class="naoero-card bg-white border border-slate-200 shadow-sm overflow-hidden">
            <div class="flex flex-col gap-1 px-6 pt-5 pb-4 border-b border-slate-100 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h2 class="text-lg font-extrabold text-navy" x-text="isHeader ? 'Website menu' : 'Footer link columns'"></h2>
                    <p class="text-sm text-slate-500" x-text="isHeader
                        ? 'Choose a menu on the left, then change its links on the right. Changes show on the website a few seconds after you press Save.'
                        : 'Each column of links at the bottom of the website. Choose one on the left, then change its links.'"></p>
                </div>
                <button type="button" @click="addMenu(section)" class="shrink-0 inline-flex items-center gap-1.5 px-4 py-2 text-sm font-bold text-navy bg-accent hover:bg-accent-hover rounded-xl">
                    <span class="text-lg leading-none">+</span> <span x-text="isHeader ? 'New menu' : 'New column'"></span>
                </button>
            </div>

            {{-- What visitors see --}}
            <div x-show="isHeader" class="px-6 pt-5">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2">Preview</div>
                <div class="rounded-2xl bg-navy px-4 py-3 flex flex-wrap items-center gap-1">
                    <template x-for="(item, mi) in section.items" :key="item._id">
                        <button type="button" @click="pick(section, mi)"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-sm font-semibold transition"
                                :class="chosen(section) === mi ? 'bg-white text-navy' : 'text-white/85 hover:bg-white/10'">
                            <span x-text="item.title || 'Untitled'"></span>
                            <svg x-show="rowsOf(item).length" class="w-3.5 h-3.5 opacity-70" viewBox="0 0 20 20" fill="currentColor"><path d="M5.3 7.3a1 1 0 0 1 1.4 0L10 10.6l3.3-3.3a1 1 0 1 1 1.4 1.4l-4 4a1 1 0 0 1-1.4 0l-4-4a1 1 0 0 1 0-1.4z"/></svg>
                        </button>
                    </template>
                </div>
                <template x-if="section.items[chosen(section)] && rowsOf(section.items[chosen(section)]).length">
                    <div class="mt-2 rounded-xl border border-slate-200 bg-white p-2 shadow-lg columns-2 md:columns-3 lg:columns-4 gap-2">
                        <template x-for="row in rowsOf(section.items[chosen(section)])" :key="row.id">
                            <div class="flex break-inside-avoid items-center gap-2 rounded-lg px-3 py-1.5 text-sm"
                                 :class="row.sub ? 'ml-5 text-slate-500' : 'font-semibold text-navy'">
                                <span x-show="row.sub" class="text-slate-300">&rsaquo;</span>
                                <span x-text="row.label || 'Untitled link'"></span>
                            </div>
                        </template>
                    </div>
                </template>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-[260px_1fr] gap-0 lg:gap-6 p-6">
                {{-- The menus, in order --}}
                <div class="space-y-1.5 mb-6 lg:mb-0">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2" x-text="isHeader ? 'Menus, left to right' : 'Columns, left to right'"></div>
                    <template x-for="(item, mi) in section.items" :key="item._id">
                        <div class="group flex items-center gap-2 rounded-xl border px-3 py-2.5 cursor-pointer transition"
                             :class="chosen(section) === mi ? 'border-navy bg-navy/5 ring-1 ring-navy' : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50'"
                             @click="pick(section, mi)">
                            <div class="flex-1 min-w-0">
                                <div class="font-bold text-navy truncate" x-text="item.title || 'Untitled'"></div>
                                <div class="text-xs text-slate-400" x-text="rowsOf(item).length + (rowsOf(item).length === 1 ? ' link' : ' links')"></div>
                            </div>
                            <div class="flex items-center gap-0.5" @click.stop>
                                <button type="button" @click="shift(section, mi, -1)" :disabled="mi === 0" title="Move left" class="w-7 h-7 rounded-lg text-slate-500 hover:bg-white hover:text-navy disabled:opacity-25">&uarr;</button>
                                <button type="button" @click="shift(section, mi, 1)" :disabled="mi === section.items.length - 1" title="Move right" class="w-7 h-7 rounded-lg text-slate-500 hover:bg-white hover:text-navy disabled:opacity-25">&darr;</button>
                            </div>
                        </div>
                    </template>
                    <p x-show="!section.items.length" class="text-sm text-slate-400 py-4">Nothing here yet.</p>
                </div>

                {{-- The chosen menu --}}
                <template x-for="item in [section.items[chosen(section)]].filter(Boolean)" :key="item._id">
                    <div class="rounded-2xl border border-slate-200 bg-slate-50/60 p-5 space-y-5">
                        <div class="grid grid-cols-1 gap-4" :class="isHeader ? 'md:grid-cols-2' : ''">
                            <div>
                                <label class="block text-sm font-bold text-navy mb-1" x-text="isHeader ? 'Menu name' : 'Column heading'"></label>
                                <input type="text" x-model="item.title" placeholder="e.g. Travel Info" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 bg-white focus:ring-2 focus:ring-navy">
                            </div>
                            <div x-show="isHeader">
                                <label class="block text-sm font-bold text-navy mb-1">Opens this page when tapped <span class="font-normal text-slate-400">(optional)</span></label>
                                <input type="text" x-model="item.link_url" list="menu-addresses" placeholder="Start typing, e.g. /travel-info" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 bg-white focus:ring-2 focus:ring-navy">
                                <p class="mt-1 text-xs text-slate-400">Used on phones and in the booking pages. Leave empty for a menu that only opens its list.</p>
                            </div>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <div class="text-sm font-bold text-navy">Links in this <span x-text="isHeader ? 'menu' : 'column'"></span></div>
                                <div class="text-xs text-slate-400 hidden sm:block">Drag <span class="font-bold">⋮⋮</span> to reorder</div>
                            </div>

                            <div class="space-y-2">
                                <template x-for="(row, ri) in rowsOf(item)" :key="row.id">
                                    <div class="flex items-center gap-2 rounded-xl border bg-white p-2 transition"
                                         :class="[row.sub ? 'ml-8 border-dashed border-slate-300' : 'border-slate-200', dragging === row.id ? 'opacity-40' : '', over === row.id ? 'ring-2 ring-accent' : '']"
                                         draggable="true"
                                         @dragstart="dragging = row.id; $event.dataTransfer.effectAllowed = 'move'"
                                         @dragover.prevent="over = row.id"
                                         @dragleave="over === row.id && (over = null)"
                                         @drop.prevent="drop(item, ri)"
                                         @dragend="dragging = null; over = null">
                                        <span class="cursor-grab select-none px-1 text-slate-300 hover:text-slate-500" title="Drag to reorder">⋮⋮</span>
                                        <span x-show="row.sub" class="text-slate-300 text-lg leading-none">&rsaquo;</span>
                                        <input type="text" x-model="row.label" @input="save(item)" placeholder="Link name"
                                               class="min-w-0 flex-1 px-3 py-2 text-sm font-semibold text-navy rounded-lg border border-transparent hover:border-slate-200 focus:border-slate-200 focus:ring-2 focus:ring-navy">
                                        <input type="text" x-model="row.url" @input="save(item)" list="menu-addresses" placeholder="Choose a page or type /address"
                                               class="min-w-0 flex-1 px-3 py-2 text-sm text-slate-600 rounded-lg border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-navy">
                                        <div class="flex items-center gap-0.5 shrink-0">
                                            <button type="button" x-show="isHeader" @click="row.sub = !row.sub; save(item)" :disabled="ri === 0 && !row.sub"
                                                    :title="row.sub ? 'Move back out to the main list' : 'Put under the link above (a small side menu)'"
                                                    class="h-8 px-2 rounded-lg text-xs font-bold text-slate-500 hover:bg-slate-100 hover:text-navy disabled:opacity-25"
                                                    x-text="row.sub ? '⇤ Out' : 'Indent ⇥'"></button>
                                            <button type="button" @click="moveRow(item, ri, -1)" :disabled="ri === 0" title="Move up" class="w-8 h-8 rounded-lg text-slate-500 hover:bg-slate-100 disabled:opacity-25">&uarr;</button>
                                            <button type="button" @click="moveRow(item, ri, 1)" :disabled="ri === rowsOf(item).length - 1" title="Move down" class="w-8 h-8 rounded-lg text-slate-500 hover:bg-slate-100 disabled:opacity-25">&darr;</button>
                                            <button type="button" @click="removeRow(item, ri)" title="Remove this link" class="w-8 h-8 rounded-lg text-rose-500 hover:bg-rose-50">&times;</button>
                                        </div>
                                    </div>
                                </template>
                                <p x-show="!rowsOf(item).length" class="rounded-xl border border-dashed border-slate-300 bg-white px-4 py-6 text-center text-sm text-slate-400">No links yet. Add the first one below.</p>
                            </div>

                            <button type="button" @click="addRow(item)" class="mt-3 w-full rounded-xl border-2 border-dashed border-slate-300 py-2.5 text-sm font-bold text-slate-500 hover:border-navy hover:text-navy">+ Add a link</button>
                            <p x-show="isHeader && destinationsMenu(item)" class="mt-2 text-xs text-slate-500">Destinations switched on under <a href="{{ route('admin.destinations.index') }}" class="font-bold underline">Destinations</a> are added to this menu by themselves.</p>
                        </div>

                        <div class="flex justify-end border-t border-slate-200 pt-4">
                            <button type="button" @click="removeMenu(section)" class="text-sm font-bold text-rose-600 hover:underline" x-text="isHeader ? 'Delete this menu' : 'Delete this column'"></button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </template>

    {{-- Footer: social media, small links at the bottom, login buttons --}}
    <template x-for="section in linkSections()" :key="section._id">
        <div class="naoero-card bg-white border border-slate-200 shadow-sm p-6 space-y-4">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between border-b border-slate-100 pb-4">
                <div>
                    <h2 class="text-lg font-extrabold text-navy" x-text="linkTitle(section)"></h2>
                    <p class="text-sm text-slate-500" x-text="linkHelp(section)"></p>
                </div>
                <button type="button" @click="addItem(section)" class="shrink-0 px-4 py-2 text-sm font-bold text-navy bg-slate-100 hover:bg-slate-200 rounded-xl">+ Add</button>
            </div>
            <div x-show="section.key === 'social' || section.key === 'bottom'">
                <label class="block text-sm font-bold text-navy mb-1" x-text="section.key === 'social' ? 'Heading' : 'Copyright line'"></label>
                <input x-show="section.key === 'social'" type="text" x-model="section.heading" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:ring-2 focus:ring-navy">
                <input x-show="section.key === 'bottom'" type="text" x-model="section.body" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:ring-2 focus:ring-navy">
            </div>
            <div class="space-y-2">
                <template x-for="(entry, ei) in section.items" :key="entry._id">
                    <div class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 p-2">
                        <select x-show="section.key === 'social'" x-model="entry.icon" class="px-3 py-2 text-sm rounded-lg border border-slate-200">
                            @foreach(['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'x' => 'X (Twitter)'] as $value => $name)
                                <option value="{{ $value }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        <input type="text" x-model="entry.title" placeholder="Name shown" class="min-w-[140px] flex-1 px-3 py-2 text-sm font-semibold text-navy rounded-lg border border-slate-200 focus:ring-2 focus:ring-navy">
                        <input type="text" x-model="entry.link_url" list="menu-addresses" placeholder="/page or https://…" class="min-w-[160px] flex-[2] px-3 py-2 text-sm text-slate-600 rounded-lg border border-slate-200 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-navy">
                        <div class="flex items-center gap-0.5">
                            <button type="button" @click="move(section.items, ei, -1)" :disabled="ei === 0" title="Move up" class="w-8 h-8 rounded-lg text-slate-500 hover:bg-slate-100 disabled:opacity-25">&uarr;</button>
                            <button type="button" @click="move(section.items, ei, 1)" :disabled="ei === section.items.length - 1" title="Move down" class="w-8 h-8 rounded-lg text-slate-500 hover:bg-slate-100 disabled:opacity-25">&darr;</button>
                            <button type="button" @click="confirm('Remove ' + (entry.title || 'this link') + '?') && section.items.splice(ei, 1)" title="Remove" class="w-8 h-8 rounded-lg text-rose-500 hover:bg-rose-50">&times;</button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </template>
</div>

<script>
function menuBuilder(isHeader) {
    let next = 1;
    // "> Label | /address" ↔ { sub, label, url }
    const parse = (text) => (text || '').split('\n').map(l => l.trim()).filter(Boolean).map((line) => {
        const sub = line.startsWith('>');
        const rest = sub ? line.slice(1).trim() : line;
        const bar = rest.indexOf('|');
        return { id: next++, sub, label: (bar < 0 ? rest : rest.slice(0, bar)).trim(), url: bar < 0 ? '' : rest.slice(bar + 1).trim() };
    });
    const write = (rows) => rows.filter(r => r.label.trim() || r.url.trim())
        .map(r => (r.sub ? '> ' : '') + (r.label.trim() || r.url.trim()) + (r.url.trim() ? ' | ' + r.url.trim() : '')).join('\n');

    return {
        isHeader,
        rows: {},
        picked: {},
        dragging: null,
        over: null,
        start() {
            this.menuSections().forEach(s => s.items.forEach(i => { this.rows[i._id] = parse(i.list); }));
        },
        // The header's "menus"; the footer's "columns".
        menuSections() {
            return this.page.sections.filter(s => s.key === (this.isHeader ? 'menus' : 'columns'));
        },
        linkSections() {
            return this.isHeader ? [] : ['social', 'bottom', 'logins'].map(k => this.page.sections.find(s => s.key === k)).filter(Boolean);
        },
        linkTitle(section) {
            return { social: 'Social media', bottom: 'Bottom line', logins: 'Login buttons' }[section.key];
        },
        linkHelp(section) {
            return {
                social: 'The icons that link to Naoero Airlines on social media.',
                bottom: 'The small links beside the copyright line at the very bottom.',
                logins: 'The buttons for agents and companies. Corporate Login shows only while it is switched on under Site Settings.',
            }[section.key];
        },
        rowsOf(item) {
            return this.rows[item._id] ?? [];
        },
        chosen(section) {
            const at = this.picked[section._id] ?? 0;
            return Math.min(at, Math.max(0, section.items.length - 1));
        },
        pick(section, index) { this.picked[section._id] = index; },
        save(item) {
            // The first link cannot sit under nothing.
            const rows = this.rowsOf(item);
            if (rows[0]) rows[0].sub = false;
            item.list = write(rows);
        },
        addMenu(section) {
            this.addItem(section);
            const item = section.items[section.items.length - 1];
            item.title = this.isHeader ? 'New menu' : 'New column';
            this.rows[item._id] = [];
            this.pick(section, section.items.length - 1);
        },
        removeMenu(section) {
            const at = this.chosen(section);
            const item = section.items[at];
            if (!confirm('Delete "' + (item.title || 'this menu') + '" and all its links?')) return;
            section.items.splice(at, 1);
            delete this.rows[item._id];
            this.pick(section, Math.max(0, at - 1));
        },
        shift(section, index, by) {
            this.move(section.items, index, by);
            if (this.chosen(section) === index) this.pick(section, index + by);
        },
        addRow(item) {
            this.rows[item._id] = [...this.rowsOf(item), { id: next++, sub: false, label: '', url: '' }];
            this.$nextTick(() => {
                const inputs = this.$root.querySelectorAll('input[placeholder="Link name"]');
                inputs[inputs.length - 1]?.focus();
            });
        },
        removeRow(item, index) {
            this.rowsOf(item).splice(index, 1);
            this.save(item);
        },
        moveRow(item, index, by) {
            this.move(this.rowsOf(item), index, by);
            this.save(item);
        },
        drop(item, to) {
            const rows = this.rowsOf(item);
            const from = rows.findIndex(r => r.id === this.dragging);
            if (from >= 0 && from !== to) {
                const [row] = rows.splice(from, 1);
                rows.splice(to, 0, row);
                this.save(item);
            }
            this.dragging = null;
            this.over = null;
        },
        destinationsMenu(item) {
            return /destination/i.test(item.title + ' ' + item.link_url);
        },
    };
}
</script>
