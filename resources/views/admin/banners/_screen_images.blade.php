{{-- The tablet and phone pictures of a banner. $banner is null on the create form. --}}
@php($banner = $banner ?? null)
<div class="space-y-4">
    <div class="p-3 rounded-xl bg-sky-50 border border-sky-200 text-xs text-navy">
        <b>One picture per screen size.</b> The website shows the <b>desktop</b> picture on screens 1024px and wider,
        the <b>tablet</b> picture from 640px to 1023px and the <b>mobile</b> picture below 640px. The banner takes the
        shape of the picture, so nothing is cut off: keep each picture at its size below (keep the plane, tail included,
        a little in from the edges). Leave tablet or mobile empty and that screen shows the desktop picture.
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @foreach([
            'banner_image_tablet' => ['Tablet picture', '1600 × 800 px (2 : 1)', 'tablet_url'],
            'banner_image_mobile' => ['Mobile picture', '1080 × 810 px (4 : 3)', 'mobile_url'],
        ] as $field => [$label, $size, $url])
            @php($current = $banner?->{'banner_image_'.$url})
            <div class="p-4 rounded-xl border border-slate-200 space-y-3" data-screen-image="{{ $field }}">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">{{ $label }}</span>
                    <span class="text-[11px] font-mono text-slate-500">{{ $size }}</span>
                </div>
                @if($current)
                    <img src="{{ $current }}" alt="{{ $label }}" class="w-full max-h-40 object-contain rounded-lg bg-slate-100">
                    <label class="flex items-center gap-2 text-xs text-rose-700 font-semibold">
                        <input type="checkbox" name="remove_{{ $field }}" value="1" class="rounded border-slate-300"> Remove (this screen shows the desktop picture)
                    </label>
                @else
                    <p class="text-[11px] text-slate-500">None yet: this screen shows the desktop picture.</p>
                @endif
                <input type="file" name="{{ $field }}_file" accept="image/png,image/jpeg,image/webp"
                       class="w-full text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-navy file:text-white hover:file:bg-navy/90 file:cursor-pointer border border-slate-200 rounded-xl p-1.5">
                <input type="text" name="{{ $field }}" value="{{ old($field, $banner?->{$field}) }}" placeholder="Or picture URL"
                       class="w-full px-3 py-2 text-xs font-mono rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40">
            </div>
        @endforeach
    </div>
</div>
