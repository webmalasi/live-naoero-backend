{{-- A PDF that goes with the post (a media release or notice). It is kept on our own server and shown on the website as a download button. --}}
@php($post = $post ?? null)
<div class="space-y-4 border-t border-slate-100 pt-4">
    <div>
        <h3 class="text-xs font-extrabold text-navy uppercase tracking-wider">PDF Attachment</h3>
        <p class="text-[11px] text-slate-400 mt-0.5">A media release, notice or form for readers to download. It is stored on our server and served from our own address.</p>
    </div>

    @if($post?->attachment)
        <div class="flex flex-wrap items-center justify-between gap-3 p-4 rounded-xl bg-slate-50 border border-slate-200">
            <a href="{{ $post->attachment_url }}" target="_blank" rel="noopener" class="text-xs font-bold text-navy underline break-all">{{ basename($post->attachment) }}</a>
            <label class="flex items-center gap-2 text-xs font-semibold text-rose-700">
                <input type="checkbox" name="remove_attachment" value="1" class="rounded border-slate-300">
                Remove this PDF
            </label>
        </div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div>
            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                {{ $post?->attachment ? 'Upload Replacement PDF' : 'Upload PDF' }}
            </label>
            <input type="file" name="attachment_file" accept="application/pdf,.pdf"
                   class="w-full text-xs text-slate-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-navy-50 file:text-navy hover:file:bg-navy-100 cursor-pointer border border-slate-200 rounded-xl p-1 bg-slate-50/50">
            <p class="text-[11px] text-slate-400 mt-1">PDF up to 20MB.</p>
            @error('attachment_file')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Button Text</label>
            <input type="text" name="attachment_label" maxlength="100"
                   value="{{ old('attachment_label', $post?->attachment_label) }}"
                   placeholder="Download PDF"
                   class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40 focus:border-accent">
            <p class="text-[11px] text-slate-400 mt-1">Left empty, the button reads "Download PDF".</p>
        </div>
    </div>
</div>
