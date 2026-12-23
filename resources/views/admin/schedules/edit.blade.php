@extends('layouts.admin')

@section('title', 'Edit Flight Timetable - ' . $schedule->title)

@section('content')
<div class="max-w-5xl mx-auto space-y-6">

    <!-- Top Header & Action Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedules.index') }}" 
               class="p-2.5 rounded-xl bg-white border border-slate-200 text-slate-600 hover:text-navy hover:bg-slate-50 hover:border-slate-300 transition-all shadow-sm">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
            </a>
            <div>
                <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 mb-0.5">
                    <a href="{{ route('admin.schedules.index') }}" class="hover:text-navy transition-colors">Flight Schedules</a>
                    <span>/</span>
                    <span class="text-navy font-bold">Edit Timetable</span>
                </div>
                <h1 class="text-2xl font-extrabold text-navy tracking-tight">Edit Flight Schedule</h1>
                <p class="text-xs text-ink-muted line-clamp-1 max-w-xl">{{ $schedule->title }}</p>
            </div>
        </div>

        <div class="flex items-center gap-2.5">
            @if ($isCurrent ?? false)
                <a href="{{ route('admin.schedules.index') }}"
                   class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition-all shadow-sm">
                    All Schedules
                </a>
                <a href="{{ route('admin.schedules.create') }}"
                   class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition-all shadow-sm">
                    Add New Season
                </a>
            @else
                <a href="{{ route('admin.schedules.index') }}"
                   class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition-all shadow-sm">
                    Cancel
                </a>
            @endif
            <button type="button" 
                    @click="document.getElementById('schedule-edit-form').submit()" 
                    class="px-5 py-2.5 rounded-xl bg-accent hover:bg-accent-hover text-navy font-extrabold text-xs shadow-md shadow-accent/20 hover:shadow-lg transition-all flex items-center gap-2">
                <svg class="w-4 h-4 text-navy" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                </svg>
                <span>Save Changes</span>
            </button>
        </div>
    </div>

    <!-- Error Alert Box -->
    @if ($errors->any())
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs shadow-sm">
            <div class="flex items-center gap-2 font-bold mb-1 text-sm text-rose-900">
                <svg class="w-4 h-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>Please correct the form errors:</span>
            </div>
            <ul class="list-disc list-inside space-y-0.5 text-rose-700">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form id="schedule-edit-form" method="POST" action="{{ route('admin.schedules.update', $schedule) }}" enctype="multipart/form-data" class="space-y-6">
        @csrf
        @method('PUT')
        @if ($isCurrent ?? false)
            <input type="hidden" name="return_to" value="current">
        @endif

        <!-- CARD 1: Basic Schedule Info -->
        <div class="naoero-card p-6 bg-white border border-slate-200 space-y-5">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-navy-50 text-navy font-black text-xs flex items-center justify-center">1</div>
                    <div>
                        <h2 class="text-sm font-extrabold text-navy uppercase tracking-wider">Timetable Identity & Route</h2>
                        <p class="text-xs text-ink-muted">Specify timetable title, seasonal operating period, and flight route sector.</p>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <!-- Title -->
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Timetable Title <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" 
                           name="title" 
                           value="{{ old('title', $schedule->title) }}" 
                           required
                           class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40 focus:border-accent">
                </div>

                <!-- Operating Period -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Operating Period / Season <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" 
                           name="period" 
                           value="{{ old('period', $schedule->period) }}" 
                           required
                           class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40 focus:border-accent">
                </div>

                <!-- Route / Sector -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Route / Flight Sector
                    </label>
                    <input type="text" 
                           name="route" 
                           value="{{ old('route', $schedule->route) }}" 
                           class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40 focus:border-accent">
                </div>

                <!-- Display Sort Order -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Display Sort Order
                    </label>
                    <input type="number" 
                           name="sort_order" 
                           value="{{ old('sort_order', $schedule->sort_order) }}" 
                           class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40 focus:border-accent">
                </div>
            </div>
        </div>

        <!-- CARD 2: Document Attachment -->
        <div class="naoero-card p-6 bg-white border border-slate-200 space-y-5">
            <div class="flex items-center gap-2.5 border-b border-slate-100 pb-3">
                <div class="w-8 h-8 rounded-xl bg-navy-50 text-navy font-black text-xs flex items-center justify-center">2</div>
                <div>
                    <h2 class="text-sm font-extrabold text-navy uppercase tracking-wider">Timetable Document (Downloadable PDF / Excel)</h2>
                    <p class="text-xs text-ink-muted">Replace current schedule file or update download link.</p>
                </div>
            </div>

            @if($schedule->file_path)
                <div class="flex items-center gap-3.5 p-4 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center font-black text-xs shrink-0">
                        PDF
                    </div>
                    <div class="overflow-hidden flex-1">
                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-navy-100 text-navy uppercase tracking-wider mb-1">Current Attachment</span>
                        <p class="text-xs font-semibold text-slate-700 font-mono truncate">{{ $schedule->file_path }}</p>
                    </div>
                    @if($schedule->download_url)
                        <a href="{{ $schedule->download_url }}" target="_blank" class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-xs font-bold text-navy transition-colors shrink-0">
                            Download
                        </a>
                    @endif
                </div>
            @endif

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Replace Timetable File
                    </label>
                    <input type="file" 
                           name="file" 
                           accept=".pdf,.docx,.xlsx,.csv,.zip"
                           class="w-full text-xs text-slate-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-navy-50 file:text-navy hover:file:bg-navy-100 cursor-pointer border border-slate-200 rounded-xl p-1 bg-slate-50/50">
                    <p class="text-[11px] text-slate-400 mt-1">PDF, Excel, Word or CSV up to 20MB. The website's download button uses the new file as soon as you save.</p>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Or External Document Link (URL)
                    </label>
                    <input type="url" 
                           name="file_url" 
                           value="{{ old('file_url', $schedule->file_url) }}" 
                           placeholder="https://example.com/downloads/schedule.pdf" 
                           class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40 focus:border-accent">
                </div>
            </div>
        </div>


        @include('admin.schedules._timetable', ['schedule' => $schedule])

        <!-- CARD 4: Validity & Operational Notice -->
        <div class="naoero-card p-6 bg-white border border-slate-200 space-y-5">
            <div class="flex items-center gap-2.5 border-b border-slate-100 pb-3">
                <div class="w-8 h-8 rounded-xl bg-navy-50 text-navy font-black text-xs flex items-center justify-center">4</div>
                <div>
                    <h2 class="text-sm font-extrabold text-navy uppercase tracking-wider">Validity Dates & Operational Advisory</h2>
                    <p class="text-xs text-ink-muted">Set active date ranges and prominent passenger advisories.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Effective From Date
                    </label>
                    <input type="date" 
                           name="effective_from" 
                           value="{{ old('effective_from', $schedule->effective_from?->format('Y-m-d')) }}" 
                           class="w-full px-3.5 py-2.5 text-sm font-semibold rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40 focus:border-accent bg-white">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Effective Until Date
                    </label>
                    <input type="date" 
                           name="effective_until" 
                           value="{{ old('effective_until', $schedule->effective_until?->format('Y-m-d')) }}" 
                           class="w-full px-3.5 py-2.5 text-sm font-semibold rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40 focus:border-accent bg-white">
                </div>

                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">
                        Special Operational / Holiday Advisory Notice
                    </label>
                    <input type="text" 
                           name="alert_notice" 
                           value="{{ old('alert_notice', $schedule->alert_notice) }}" 
                           placeholder="e.g. Flight ON001 Brisbane - Nauru operates via Honiara on alternate Tuesdays." 
                           class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40 focus:border-accent">
                </div>
            </div>
        </div>

        <!-- CARD 5: Schedule Notes & Guidelines -->
        <div class="naoero-card p-6 bg-white border border-slate-200 space-y-4">
            <div class="flex items-center gap-2.5 border-b border-slate-100 pb-3">
                <div class="w-8 h-8 rounded-xl bg-navy-50 text-navy font-black text-xs flex items-center justify-center">5</div>
                <div>
                    <h2 class="text-sm font-extrabold text-navy uppercase tracking-wider">Schedule Notes & Passenger Guidelines</h2>
                    <p class="text-xs text-ink-muted">Detailed schedule descriptions, check-in cutoff policies, baggage terms, and transfer instructions.</p>
                </div>
            </div>

            <div>
                <textarea data-no-editor="true" name="notes" 
                          rows="6" 
                          class="wysiwyg-editor w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40 focus:border-accent font-sans">{{ old('notes', $schedule->notes) }}</textarea>
            </div>
        </div>

        <!-- CARD 6: Status & Visibility -->
        <div class="naoero-card p-6 bg-white border border-slate-200 space-y-4">
            <div class="flex items-center gap-2.5 border-b border-slate-100 pb-3">
                <div class="w-8 h-8 rounded-xl bg-navy-50 text-navy font-black text-xs flex items-center justify-center">6</div>
                <div>
                    <h2 class="text-sm font-extrabold text-navy uppercase tracking-wider">Status & Visibility</h2>
                    <p class="text-xs text-ink-muted">Enable or disable timetable visibility on the public timetables page.</p>
                </div>
            </div>

            <label class="flex items-start gap-3.5 p-4 rounded-xl border border-slate-200 bg-slate-50/50 hover:bg-slate-50 cursor-pointer transition-colors max-w-md">
                <div class="relative flex items-center mt-0.5">
                    <input type="checkbox" name="is_active" value="1" class="sr-only peer" {{ old('is_active', $schedule->is_active) ? 'checked' : '' }}>
                    <div class="w-10 h-6 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-500"></div>
                </div>
                <div>
                    <span class="text-sm font-extrabold text-navy block">Active & Published</span>
                    <span class="text-xs text-slate-500">Make this timetable accessible for public lookup and PDF download.</span>
                </div>
            </label>
        </div>

        <!-- Bottom Action Bar -->
        <div class="flex items-center justify-between p-4 rounded-2xl bg-white border border-slate-200 shadow-sm">
            <a href="{{ route('admin.schedules.index') }}" class="px-5 py-2.5 rounded-xl border border-slate-200 text-slate-600 font-bold text-xs hover:bg-slate-50 transition-colors">
                Cancel
            </a>
            <button type="submit" class="px-6 py-2.5 rounded-xl bg-accent hover:bg-accent-hover text-navy font-extrabold text-xs shadow-md shadow-accent/20 hover:shadow-lg transition-all flex items-center gap-2">
                <svg class="w-4 h-4 text-navy" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                </svg>
                <span>Save Changes</span>
            </button>
        </div>
    </form>

</div>
@endsection
