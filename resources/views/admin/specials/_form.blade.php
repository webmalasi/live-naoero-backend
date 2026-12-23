{{--
    The one form of a special: a post on the website's Specials page, like an
    Instagram post. Every card is open; pictures are added, put in order and
    removed right here; a preview shows the post as visitors will see it.
--}}
@php
    $input = 'w-full px-3 py-2 text-sm rounded-xl border border-slate-200 focus:ring-2 focus:ring-navy';
    $label = 'block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1';
    $card = 'naoero-card p-6 bg-white border border-slate-200 shadow-sm space-y-4';
    $paths = old('gallery_json') ? (json_decode(old('gallery_json'), true) ?: []) : array_values(array_filter($special->gallery ?: [$special->image]));
    $photos = array_map(fn ($p) => ['path' => $p, 'url' => \App\Models\SpecialOffer::pictureUrl($p)], $paths);
    $date = fn ($field) => old($field, $special->{$field}?->format('Y-m-d'));
@endphp

@if ($errors->any())
    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-sm text-rose-800">
        <div class="font-bold mb-1">Please check these fields:</div>
        <ul class="list-disc pl-5 space-y-0.5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<div x-data="specialPost()" class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_400px] gap-6 items-start">
    <div class="space-y-6">
        <input type="hidden" name="gallery_json" :value="JSON.stringify(photos.map(p => p.path))">

        {{-- 1. Pictures --}}
        <div class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-slate-100 pb-2">
                <div>
                    <h2 class="text-base font-bold text-navy">1. Pictures <span class="text-slate-400" x-text="'(' + photos.length + ')'"></span></h2>
                    <p class="text-xs text-slate-500">Shown whole, never cut. The first picture is the cover; visitors swipe or use the arrows for the others. Portrait 1080 × 1350 (4:5) looks best.</p>
                </div>
                <label class="px-4 py-2 text-xs font-bold text-navy bg-accent hover:bg-accent-hover rounded-xl cursor-pointer">
                    <span x-text="uploading ? 'Uploading ' + uploading + '…' : '+ Add pictures'"></span>
                    <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="hidden" @change="upload($event.target.files); $event.target.value = ''">
                </label>
            </div>

            <div @dragover.prevent="dropping = true" @dragleave.prevent="dropping = false" @drop.prevent="dropping = false; upload($event.dataTransfer.files)"
                 :class="dropping ? 'border-navy bg-navy/5' : 'border-slate-200'" class="rounded-2xl border-2 border-dashed p-3 transition-colors">
                <template x-if="!photos.length">
                    <div class="py-10 text-center text-sm text-slate-500">Drop pictures here, or use <b>+ Add pictures</b>.</div>
                </template>
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                    <template x-for="(photo, i) in photos" :key="photo.path">
                        <div class="group relative rounded-xl border border-slate-200 bg-slate-100 overflow-hidden" :class="i === shown ? 'ring-2 ring-navy' : ''">
                            <button type="button" @click="shown = i" class="block w-full aspect-[4/5]">
                                <img :src="photo.url" alt="" class="w-full h-full object-contain">
                            </button>
                            <span class="absolute top-1.5 left-1.5 px-2 py-0.5 rounded-full text-[10px] font-extrabold" :class="i === 0 ? 'bg-accent text-navy' : 'bg-white/90 text-slate-700'" x-text="i === 0 ? 'Cover' : (i + 1)"></span>
                            <div class="absolute bottom-1.5 inset-x-1.5 flex justify-between gap-1">
                                <button type="button" @click="move(i, -1)" :disabled="i === 0" title="Earlier" class="w-7 h-7 rounded-lg bg-white/95 text-slate-700 shadow disabled:opacity-30">&larr;</button>
                                <button type="button" x-show="i !== 0" @click="makeCover(i)" title="Make this the cover" class="px-2 h-7 rounded-lg bg-white/95 text-[10px] font-bold text-navy shadow">Cover</button>
                                <button type="button" @click="remove(i)" title="Remove" class="w-7 h-7 rounded-lg bg-rose-600 text-white shadow">&times;</button>
                                <button type="button" @click="move(i, 1)" :disabled="i === photos.length - 1" title="Later" class="w-7 h-7 rounded-lg bg-white/95 text-slate-700 shadow disabled:opacity-30">&rarr;</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
            <div class="flex gap-2">
                <input type="url" x-model="webAddress" placeholder="Or add a picture by its web address (https://…)" class="{{ $input }} font-mono">
                <button type="button" @click="addAddress()" class="shrink-0 px-4 py-2 text-xs font-bold text-navy bg-slate-100 hover:bg-slate-200 rounded-xl">Add</button>
            </div>
        </div>

        {{-- 2. The post --}}
        <div class="{{ $card }}">
            <div class="border-b border-slate-100 pb-2">
                <h2 class="text-base font-bold text-navy">2. The post</h2>
                <p class="text-xs text-slate-500">Use the toolbar for <b>bold</b>, <i>italic</i>, lists and links. Emojis can be typed or pasted (Windows: <b>Win + .</b>). Web and email addresses become links.</p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label class="{{ $label }}">Heading (first line of the post) <span class="text-rose-500">*</span></label>
                    <input type="text" name="title" x-model="title" required maxlength="255" class="{{ $input }} font-bold" placeholder="e.g. The Pohnpei Reconnect Sale is back!">
                </div>
                <div>
                    <label class="{{ $label }}">Date of the post</label>
                    <input type="date" name="posted_at" x-model="postedAt" value="{{ $date('posted_at') }}" class="{{ $input }}">
                </div>
                <div class="md:col-span-2">
                    <label class="{{ $label }}">Place (under the name)</label>
                    <input type="text" name="location" x-model="location" maxlength="150" class="{{ $input }}" placeholder="e.g. Pohnpei, Micronesia">
                </div>
                <div>
                    <label class="{{ $label }}">Badge</label>
                    <input type="text" name="badge" x-model="badge" maxlength="50" class="{{ $input }}" placeholder="e.g. Sale extended">
                </div>
            </div>
            <div>
                <label class="{{ $label }}">Post text</label>
                <div x-rich="caption"></div>
                <input type="hidden" name="caption" :value="caption">
            </div>
            <div>
                <label class="{{ $label }}">Hashtags</label>
                <input type="text" name="hashtags" x-model="hashtags" maxlength="1000" class="{{ $input }}" placeholder="#NaoeroAirlines #FijiSale #FlyPacific">
                <p class="text-[11px] text-slate-400 mt-1">Separated by spaces; the # is added where it is missing.</p>
            </div>
            <div>
                <label class="{{ $label }}">Terms &amp; conditions</label>
                <div x-rich="terms"></div>
                <input type="hidden" name="terms" :value="terms">
            </div>
        </div>

        {{-- 3. Fare, dates and button --}}
        <div class="{{ $card }}">
            <div class="border-b border-slate-100 pb-2">
                <h2 class="text-base font-bold text-navy">3. Fare, dates and button</h2>
                <p class="text-xs text-slate-500">The post is shown from the sale start until the "book by" date (both included), then hidden by itself. Leave the dates empty to show it until it is switched off.</p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div><label class="{{ $label }}">From</label><input type="text" name="origin" x-model="origin" maxlength="100" class="{{ $input }}" placeholder="Tarawa (TRW)"></div>
                <div><label class="{{ $label }}">To</label><input type="text" name="destination" x-model="destination" maxlength="100" class="{{ $input }}" placeholder="Nadi (NAN)"></div>
                <div><label class="{{ $label }}">Fare from</label><input type="number" step="0.01" min="0" name="price" x-model="price" class="{{ $input }}" placeholder="605"></div>
                <div>
                    <label class="{{ $label }}">Currency</label>
                    <select name="currency" x-model="currency" class="{{ $input }}">
                        @php($codes = collect($currencies)->map(fn ($c) => is_array($c) ? ($c['value'] ?? $c['label'] ?? null) : ($c->value ?? $c))->filter()->values()->all() ?: ['AUD', 'USD', 'FJD'])
                        @foreach (array_unique(array_merge($codes, [$special->currency ?: 'AUD'])) as $code)
                            <option value="{{ $code }}">{{ $code }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label class="{{ $label }}">Sale starts</label><input type="date" name="valid_from" value="{{ $date('valid_from') }}" class="{{ $input }}"></div>
                <div><label class="{{ $label }}">Book by</label><input type="date" name="valid_until" x-model="bookBy" value="{{ $date('valid_until') }}" class="{{ $input }}"></div>
                <div><label class="{{ $label }}">Button text</label><input type="text" name="button_label" x-model="buttonLabel" maxlength="60" class="{{ $input }}" placeholder="Book now"></div>
                <div><label class="{{ $label }}">Button link</label><input type="text" name="button_url" x-model="buttonUrl" maxlength="1000" class="{{ $input }} font-mono" placeholder="/ (the booking box) or https://…"></div>
            </div>
        </div>

        {{-- 4. Publishing --}}
        <div class="{{ $card }}">
            <h2 class="text-base font-bold text-navy border-b border-slate-100 pb-2">4. Publishing</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div><label class="{{ $label }}">Order (lower first)</label><input type="number" name="sort_order" value="{{ old('sort_order', $special->sort_order ?? 0) }}" class="{{ $input }}"></div>
                <div class="md:col-span-2"><label class="{{ $label }}">Web address name</label><input type="text" name="slug" value="{{ old('slug', $special->slug) }}" maxlength="255" class="{{ $input }} font-mono" placeholder="made from the heading"></div>
            </div>
            <div>
                <label class="{{ $label }}">Short summary (lists and the app)</label>
                <input type="text" name="description" value="{{ old('description', $special->description) }}" maxlength="2000" class="{{ $input }}" placeholder="e.g. One way from $605 AUD, return from $1,099 AUD.">
            </div>
            <label class="inline-flex items-center gap-2 text-sm font-bold text-navy">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $special->is_active ?? true)) class="rounded border-slate-300 text-navy focus:ring-navy">
                Shown on the website
            </label>
        </div>
    </div>

    {{-- Preview --}}
    <aside class="xl:sticky xl:top-6 space-y-2">
        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Preview</div>
        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
            <div class="flex items-center gap-2.5 px-3 py-2.5">
                <span class="w-9 h-9 rounded-full p-[2px] bg-gradient-to-tr from-amber-400 via-rose-500 to-fuchsia-600"><span class="block w-full h-full rounded-full bg-white p-1"><img src="{{ asset('assets/logo.png') }}" alt="" class="w-full h-full object-contain"></span></span>
                <div class="min-w-0 leading-tight">
                    <div class="text-sm font-bold text-slate-900">naoeroairlines</div>
                    <div class="text-[11px] text-slate-500 truncate" x-text="location"></div>
                </div>
                <span x-show="badge" class="ml-auto px-2 py-0.5 rounded-full bg-accent text-[10px] font-extrabold text-navy" x-text="badge"></span>
            </div>
            <div class="relative bg-slate-900/95 aspect-[4/5]">
                <template x-if="photos[shown]"><img :src="photos[shown].url" alt="" class="absolute inset-0 w-full h-full object-contain"></template>
                <template x-if="!photos.length"><div class="absolute inset-0 flex items-center justify-center text-xs text-white/60">No picture yet</div></template>
                <span x-show="photos.length > 1" class="absolute top-2 right-2 px-2 py-0.5 rounded-full bg-black/60 text-[11px] font-bold text-white" x-text="(shown + 1) + '/' + photos.length"></span>
                <button type="button" x-show="shown > 0" @click="shown--" class="absolute left-2 top-1/2 -translate-y-1/2 w-8 h-8 rounded-full bg-white/90 text-navy shadow">&lsaquo;</button>
                <button type="button" x-show="shown < photos.length - 1" @click="shown++" class="absolute right-2 top-1/2 -translate-y-1/2 w-8 h-8 rounded-full bg-white/90 text-navy shadow">&rsaquo;</button>
            </div>
            <div class="p-3 space-y-2 text-sm">
                <div class="flex justify-center gap-1" x-show="photos.length > 1">
                    <template x-for="(p, i) in photos" :key="'dot' + p.path"><span class="w-1.5 h-1.5 rounded-full" :class="i === shown ? 'bg-navy' : 'bg-slate-300'"></span></template>
                </div>
                <div><b>naoeroairlines</b> <span class="font-bold" x-text="title"></span></div>
                <div class="text-slate-700 whitespace-pre-line line-clamp-6" x-text="plain(caption)"></div>
                <div class="text-[#00376b] font-semibold" x-text="hashtags"></div>
                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <span x-show="price" class="px-2.5 py-1 rounded-full bg-navy/10 text-[11px] font-bold text-navy" x-text="'From ' + currency + ' $' + price"></span>
                    <span x-show="bookBy" class="px-2.5 py-1 rounded-full bg-amber-100 text-[11px] font-bold text-amber-900" x-text="'Book by ' + nice(bookBy)"></span>
                    <span x-show="buttonLabel" class="ml-auto px-3 py-1.5 rounded-xl bg-accent text-[11px] font-extrabold text-navy" x-text="buttonLabel"></span>
                </div>
                <div class="text-[10px] uppercase tracking-wide text-slate-400" x-text="nice(postedAt)"></div>
            </div>
        </div>
    </aside>
</div>

@push('scripts')
@include('admin.content_pages._rich_editor')
<script>
function specialPost() {
    return {
        photos: @json($photos),
        shown: 0,
        uploading: 0,
        dropping: false,
        webAddress: '',
        title: @json(old('title', $special->title) ?? ''),
        location: @json(old('location', $special->location) ?? ''),
        badge: @json(old('badge', $special->badge) ?? ''),
        caption: @json(old('caption', $special->caption) ?? ''),
        terms: @json(old('terms', $special->terms) ?? ''),
        hashtags: @json(old('hashtags', $special->hashtags) ?? ''),
        origin: @json(old('origin', $special->origin) ?? ''),
        destination: @json(old('destination', $special->destination) ?? ''),
        price: @json(old('price', $special->price) ?? ''),
        currency: @json(old('currency', $special->currency) ?: 'AUD'),
        bookBy: @json($date('valid_until') ?? ''),
        postedAt: @json($date('posted_at') ?? ''),
        buttonLabel: @json(old('button_label', $special->button_label) ?? ''),
        buttonUrl: @json(old('button_url', $special->button_url) ?? ''),
        async upload(files) {
            for (const file of Array.from(files)) {
                if (!file.type.startsWith('image/')) continue;
                this.uploading++;
                try {
                    const body = new FormData();
                    body.append('file', file);
                    const r = await fetch(@json(route('admin.specials.upload-image')), { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
                    const out = await r.json();
                    if (!r.ok) throw new Error(out.message || 'The picture could not be uploaded.');
                    this.photos.push({ path: out.path, url: out.url });
                    this.shown = this.photos.length - 1;
                } catch (e) {
                    alert(file.name + ': ' + e.message);
                } finally {
                    this.uploading--;
                }
            }
        },
        addAddress() {
            const url = this.webAddress.trim();
            if (!/^https?:\/\/\S+$/i.test(url)) { alert('Please enter a full web address starting with https://'); return; }
            if (!this.photos.some(p => p.path === url)) this.photos.push({ path: url, url });
            this.webAddress = '';
        },
        move(i, step) {
            const j = i + step;
            if (j < 0 || j >= this.photos.length) return;
            [this.photos[i], this.photos[j]] = [this.photos[j], this.photos[i]];
            this.photos = [...this.photos];
            this.shown = j;
        },
        makeCover(i) {
            const [photo] = this.photos.splice(i, 1);
            this.photos.unshift(photo);
            this.shown = 0;
        },
        remove(i) {
            if (!confirm('Take this picture out of the post?')) return;
            this.photos.splice(i, 1);
            this.shown = Math.max(0, Math.min(this.shown, this.photos.length - 1));
        },
        plain(text) {
            return String(text || '').replace(/\[([^\]]+)\]\([^)]+\)/g, '$1').replace(/\*\*|__/g, '').replace(/^\s*[-*]\s+/gm, '• ');
        },
        nice(value) {
            if (!value) return '';
            return new Date(value + 'T00:00:00').toLocaleDateString('en-AU', { day: 'numeric', month: 'long', year: 'numeric' });
        },
    };
}
</script>
@endpush
