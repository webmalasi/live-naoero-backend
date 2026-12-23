{{-- One destination's own page (/destinations/{slug}) in the overview: its banner and its content are edited in the destination's editor. --}}
<tr class="hover:bg-slate-50/60" data-row data-kind="page" data-status="{{ $destination->is_active ? 'published' : 'hidden' }}" data-lists="0" data-text="{{ mb_strtolower('destinations destination '.$destination->name.' '.$destination->country.' '.$destination->slug.' /destinations/'.$destination->slug) }}">
    <td class="px-4 py-3">
        <a href="{{ route('admin.destinations.edit', $destination) }}" class="font-bold text-navy hover:underline">{{ $destination->name }}</a>
        <div class="text-[11px] font-mono text-slate-400">/destinations/{{ $destination->slug }}</div>
        <div class="text-[11px] text-slate-500">Top banner (picture and line) and all the page's content</div>
    </td>
    <td class="px-4 py-3 hidden lg:table-cell text-xs text-slate-500">{{ $destination->updated_at?->diffForHumans() }}</td>
    <td class="px-4 py-3">
        <form method="POST" action="{{ route('admin.destinations.toggle-active', $destination) }}">
            @csrf @method('PATCH')
            <button type="submit" title="{{ $destination->is_active ? 'Hide this destination on the website and in the app' : 'Show this destination' }}"
                class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $destination->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                {{ $destination->is_active ? 'Published' : 'Hidden' }}
            </button>
        </form>
    </td>
    <td class="px-4 py-3 text-right whitespace-nowrap">
        <a href="{{ route('admin.banners.destination.edit', $destination) }}" class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-bold text-navy bg-white border border-slate-200 hover:bg-slate-50 rounded-xl">Banner</a>
        <a href="{{ route('admin.destinations.edit', $destination) }}" class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-bold text-navy bg-accent hover:bg-accent-hover rounded-xl shadow-sm">Edit &rarr;</a>
    </td>
</tr>
