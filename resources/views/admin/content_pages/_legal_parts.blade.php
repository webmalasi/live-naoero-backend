{{-- The parts of a legal document shown on this page, edited right here and saved with the page. --}}
<template x-if="section.type === 'feed' && legal[section.feed]">
    <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <div class="text-xs font-extrabold text-navy uppercase tracking-wider" x-text="legal[section.feed].title + ' - parts (' + legal[section.feed].sections.length + ')'"></div>
                <div class="text-[11px] text-slate-500">Each part is one card on the website, all open, in this order. Saved with this page. A line that is bold from end to end (e.g. <b>Definitions</b>) is shown as a sub-heading.</div>
            </div>
            <button type="button" @click="addLegalPart(section.feed, legal[section.feed].sections.length)" class="px-3 py-1.5 text-xs font-bold text-navy bg-accent hover:bg-accent-hover rounded-lg">+ Add part at the end</button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <label class="{{ $label }}">PDF of the whole document (address)</label>
                <input type="text" x-model="legal[section.feed].pdf_url" placeholder="/storage/legal/....pdf or https://..." class="{{ $input }} font-mono">
                <p class="text-[11px] text-slate-400 mt-1">Shown as a download link when this section has a button label. Upload a new PDF with the button below.</p>
                <div class="mt-1.5 flex items-center gap-2">
                    <label class="px-3 py-1.5 text-xs font-bold text-navy bg-slate-200 hover:bg-slate-300 rounded-lg cursor-pointer">
                        <span x-text="uploading === 'pdf-' + section.feed ? 'Uploading…' : 'Upload PDF'"></span>
                        <input type="file" accept="application/pdf" class="hidden" @change="uploadLegalPdf(section.feed, $event)">
                    </label>
                    <template x-if="legal[section.feed].pdf_url"><a :href="legal[section.feed].pdf_url" target="_blank" class="text-xs font-bold text-navy underline">Open the PDF</a></template>
                </div>
            </div>
            <div>
                <label class="{{ $label }}">Contact email for questions</label>
                <input type="email" x-model="legal[section.feed].contact_email" class="{{ $input }} font-mono">
            </div>
        </div>

        <template x-for="(part, pi) in legal[section.feed].sections" :key="part._id">
            <div class="bg-white border border-slate-200 rounded-xl p-3 space-y-2">
                <div class="flex items-center gap-2">
                    <span class="w-6 h-6 shrink-0 rounded-lg bg-navy text-white text-[11px] font-bold flex items-center justify-center" x-text="pi + 1"></span>
                    <input type="text" x-model="part.heading" placeholder="Heading, e.g. Section 1 - Definitions" class="{{ $input }} font-bold">
                    <button type="button" @click="move(legal[section.feed].sections, pi, -1)" :disabled="pi === 0" title="Move up" class="w-7 h-7 shrink-0 rounded-lg bg-slate-100 text-slate-600 disabled:opacity-30">&uarr;</button>
                    <button type="button" @click="move(legal[section.feed].sections, pi, 1)" :disabled="pi === legal[section.feed].sections.length - 1" title="Move down" class="w-7 h-7 shrink-0 rounded-lg bg-slate-100 text-slate-600 disabled:opacity-30">&darr;</button>
                    <button type="button" @click="addLegalPart(section.feed, pi + 1)" title="Add a part below" class="px-2 h-7 shrink-0 rounded-lg bg-slate-100 text-[11px] font-bold text-slate-600">+ Below</button>
                    <button type="button" @click="confirm('Remove this part?') && legal[section.feed].sections.splice(pi, 1)" title="Remove" class="w-7 h-7 shrink-0 rounded-lg bg-rose-50 text-rose-600">&times;</button>
                </div>
                <div x-rich="part.content"></div>
            </div>
        </template>
    </div>
</template>
