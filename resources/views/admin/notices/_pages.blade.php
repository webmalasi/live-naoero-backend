{{-- Where the ticker runs. "Every page" covers the whole website and the app's home screen. --}}
@php($chosenPages = old('pages', isset($notice) ? $notice->pageKeys() : ['all']))
<div>
    <input type="hidden" name="pages_shown" value="1">
    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Show This Ticker On</label>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
        @foreach(\App\Models\Notice::PAGES as $pageKey => $pageLabel)
            <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer hover:bg-slate-50 has-[:checked]:border-navy has-[:checked]:bg-navy-50 has-[:checked]:ring-2 has-[:checked]:ring-navy/20">
                <input type="checkbox" name="pages[]" value="{{ $pageKey }}" class="rounded text-navy" {{ in_array($pageKey, (array) $chosenPages, true) ? 'checked' : '' }}>
                <span class="text-xs font-bold text-navy">{{ $pageLabel }}</span>
            </label>
        @endforeach
    </div>
    <p class="text-[11px] text-slate-400 mt-1">"Every page" runs it across the whole website. Tick Homepage and/or Flight Schedule page to run it only there.</p>
    @error('pages')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
</div>

