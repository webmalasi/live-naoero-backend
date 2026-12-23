{{--
    The timetable as the published PDF lays it out: flights, the "NB" notes, the weekly
    connections and the publication line. Edited here row by row and sent with the form as
    one JSON field ("timetable"); the website draws it as a table.
--}}
@php
    $timetable = old('timetable') ? json_decode(old('timetable'), true) : ($schedule?->timetable ?? null);
    $timetable = \App\Services\Content\FlightTimetable::clean($timetable);
    $markers = \App\Services\Content\FlightTimetable::MARKERS;
    $days = \App\Services\Content\FlightTimetable::DAYS;
    $cell = 'w-full px-2 py-1.5 text-xs rounded-lg border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40 focus:border-accent bg-white';
@endphp

<div class="naoero-card p-6 bg-white border border-slate-200 space-y-6" x-data="timetableEditor(@js($timetable), @js($markers))" id="timetable">
    <input type="hidden" name="timetable" :value="JSON.stringify(data)">

    <div class="flex items-start gap-2.5 border-b border-slate-100 pb-3">
        <div class="w-8 h-8 rounded-xl bg-navy-50 text-navy font-black text-xs flex items-center justify-center shrink-0">T</div>
        <div>
            <h2 class="text-sm font-extrabold text-navy uppercase tracking-wider">Timetable (shown as a table on the website)</h2>
            <p class="text-xs text-ink-muted">Type the flights exactly as in the PDF. The website's Flight Schedule page shows this table under the download button; the PDF above stays available to download. Changes are saved with "Save Changes".</p>
        </div>
    </div>

    {{-- Flights --}}
    <div>
        <div class="flex items-center justify-between mb-2">
            <h3 class="text-xs font-extrabold text-navy uppercase tracking-wider">Flights (<span x-text="data.flights.length"></span>)</h3>
            <button type="button" @click="addFlight()" class="px-3 py-1.5 rounded-lg bg-accent hover:bg-accent-hover text-navy text-xs font-bold">+ Add flight</button>
        </div>
        <p class="text-[11px] text-slate-500 mb-2">"Line above" draws the dotted divider the PDF has between groups of flights. The coloured arrows tie a flight to its weekly connection below. Times as 24-hour, e.g. 0425; tick "+1" when it lands the next day.</p>

        <div class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full min-w-[1100px] text-xs">
                <thead class="bg-slate-50 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-2 py-2 text-left w-10">Line above</th>
                        <th class="px-2 py-2 text-left">Departure day</th>
                        <th class="px-2 py-2 text-left">Flight no</th>
                        <th class="px-2 py-2 text-left">Arrows</th>
                        <th class="px-2 py-2 text-left">Depart</th>
                        <th class="px-2 py-2 text-left w-20">Local time</th>
                        <th class="px-2 py-2 text-left">Arrive</th>
                        <th class="px-2 py-2 text-left w-20">Local time</th>
                        <th class="px-2 py-2 text-left w-10">+1</th>
                        <th class="px-2 py-2 text-left">Arrival day</th>
                        <th class="px-2 py-2 text-right w-28"></th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="(row, i) in data.flights" :key="row._id">
                        <tr :class="row.gap ? 'border-t-2 border-dashed border-slate-300' : 'border-t border-slate-100'">
                            <td class="px-2 py-1.5"><input type="checkbox" x-model="row.gap" class="rounded border-slate-300" title="Dividing line above this flight"></td>
                            <td class="px-2 py-1.5">
                                <select x-model="row.day" class="{{ $cell }}">
                                    <option value=""></option>
                                    @foreach($days as $day)<option value="{{ $day }}">{{ ucfirst(strtolower($day)) }}</option>@endforeach
                                </select>
                            </td>
                            <td class="px-2 py-1.5"><input type="text" x-model="row.flight" placeholder="ON042" class="{{ $cell }} font-mono uppercase"></td>
                            <td class="px-2 py-1.5">
                                <div class="flex gap-1">
                                    <template x-for="(colour, name) in markers" :key="name">
                                        <button type="button" @click="toggleMarker(row, name)" :title="name"
                                                class="w-6 h-6 rounded-md border text-[13px] font-black leading-none"
                                                :style="row.markers.includes(name) ? `background:${colour};border-color:${colour};color:#fff` : `border-color:${colour};color:${colour}`">&#8599;</button>
                                    </template>
                                </div>
                            </td>
                            <td class="px-2 py-1.5"><input type="text" x-model="row.from" placeholder="Brisbane" class="{{ $cell }}"></td>
                            <td class="px-2 py-1.5"><input type="text" x-model="row.departs" placeholder="1230" maxlength="10" class="{{ $cell }} font-mono"></td>
                            <td class="px-2 py-1.5"><input type="text" x-model="row.to" placeholder="Naoero" class="{{ $cell }}"></td>
                            <td class="px-2 py-1.5"><input type="text" x-model="row.arrives" placeholder="1915" maxlength="10" class="{{ $cell }} font-mono"></td>
                            <td class="px-2 py-1.5"><input type="checkbox" x-model="row.next_day" class="rounded border-slate-300" title="Lands the next day"></td>
                            <td class="px-2 py-1.5">
                                <select x-model="row.arrival_day" class="{{ $cell }}">
                                    <option value=""></option>
                                    @foreach($days as $day)<option value="{{ $day }}">{{ ucfirst(strtolower($day)) }}</option>@endforeach
                                </select>
                            </td>
                            <td class="px-2 py-1.5">
                                <div class="flex justify-end gap-1">
                                    <button type="button" @click="move(data.flights, i, -1)" :disabled="i === 0" class="px-1.5 py-1 rounded border border-slate-200 text-slate-500 hover:bg-slate-50 disabled:opacity-30" title="Move up">&uarr;</button>
                                    <button type="button" @click="move(data.flights, i, 1)" :disabled="i === data.flights.length - 1" class="px-1.5 py-1 rounded border border-slate-200 text-slate-500 hover:bg-slate-50 disabled:opacity-30" title="Move down">&darr;</button>
                                    <button type="button" @click="addFlight(i)" class="px-1.5 py-1 rounded border border-slate-200 text-slate-500 hover:bg-slate-50" title="Add a flight below">+</button>
                                    <button type="button" @click="data.flights.splice(i, 1)" class="px-1.5 py-1 rounded border border-rose-200 text-rose-600 hover:bg-rose-50" title="Remove">&times;</button>
                                </div>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="data.flights.length === 0"><td colspan="11" class="px-3 py-6 text-center text-slate-400">No flights yet. Use "+ Add flight".</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- NB notes --}}
    <div>
        <h3 class="text-xs font-extrabold text-navy uppercase tracking-wider mb-1">Notes under the flights</h3>
        <p class="text-[11px] text-slate-500 mb-2">One note per line, e.g. "NB: ON123 AND ON124 ARE AIR KIRIBATI SERVICES OPERATED BY NAURU AIRLINES".</p>
        <textarea data-no-editor="true" rows="4" x-model="notesText" class="w-full px-3.5 py-2.5 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40 focus:border-accent"></textarea>
    </div>

    {{-- Connections --}}
    <div>
        <div class="flex items-center justify-between mb-2">
            <h3 class="text-xs font-extrabold text-navy uppercase tracking-wider">Weekly additional connections (<span x-text="data.connections.length"></span>)</h3>
            <button type="button" @click="addConnection()" class="px-3 py-1.5 rounded-lg bg-accent hover:bg-accent-hover text-navy text-xs font-bold">+ Add connection</button>
        </div>
        <p class="text-[11px] text-slate-500 mb-2">The arrow colour matches the flights above. A "note under it" shows in red below that connection, as in the PDF.</p>
        <div class="space-y-2">
            <template x-for="(row, i) in data.connections" :key="row._id">
                <div class="rounded-xl border border-slate-200 p-3 space-y-2">
                    <div class="grid grid-cols-1 md:grid-cols-[auto_1fr_1.4fr_1.2fr_auto] gap-2 items-center">
                        <div class="flex gap-1">
                            <template x-for="(colour, name) in markers" :key="name">
                                <button type="button" @click="row.marker = row.marker === name ? null : name" :title="name"
                                        class="w-6 h-6 rounded-md border text-[13px] font-black leading-none"
                                        :style="row.marker === name ? `background:${colour};border-color:${colour};color:#fff` : `border-color:${colour};color:${colour}`">&#8599;</button>
                            </template>
                        </div>
                        <input type="text" x-model="row.flights" placeholder="Flight combination, e.g. ON-042→017" class="{{ $cell }} font-mono">
                        <input type="text" x-model="row.route" placeholder="Connection, e.g. Pohnpei → Majuro → Tarawa → Nadi" class="{{ $cell }}">
                        <input type="text" x-model="row.timing" placeholder="Departure / arrival, e.g. Depart Mon → Arrive Tue / Weekly" class="{{ $cell }}">
                        <div class="flex justify-end gap-1">
                            <button type="button" @click="move(data.connections, i, -1)" :disabled="i === 0" class="px-1.5 py-1 rounded border border-slate-200 text-slate-500 hover:bg-slate-50 disabled:opacity-30" title="Move up">&uarr;</button>
                            <button type="button" @click="move(data.connections, i, 1)" :disabled="i === data.connections.length - 1" class="px-1.5 py-1 rounded border border-slate-200 text-slate-500 hover:bg-slate-50 disabled:opacity-30" title="Move down">&darr;</button>
                            <button type="button" @click="data.connections.splice(i, 1)" class="px-1.5 py-1 rounded border border-rose-200 text-rose-600 hover:bg-rose-50" title="Remove">&times;</button>
                        </div>
                    </div>
                    <input type="text" x-model="row.note" placeholder="Note under it (optional), shown in red" class="{{ $cell }} text-rose-700">
                </div>
            </template>
            <p x-show="data.connections.length === 0" class="rounded-xl border border-dashed border-slate-200 px-3 py-4 text-center text-xs text-slate-400">No connections yet.</p>
        </div>
        <p class="text-[11px] text-slate-500 mt-2">Tip: type → as -> if your keyboard has no arrow; it is shown as an arrow on the website.</p>
    </div>

    {{-- Publication line --}}
    <div class="max-w-md">
        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Accurate at the date of publication</label>
        <input type="text" x-model="data.published" placeholder="02 NOV 2026" class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-slate-200 focus:outline-none focus:ring-2 focus:ring-accent/40 focus:border-accent">
    </div>
</div>

@push('scripts')
<script>
function timetableEditor(initial, markers) {
    let next = 1;
    const id = (row) => ({ ...row, _id: next++ });
    const blankFlight = () => id({ day: '', flight: '', markers: [], from: '', departs: '', to: '', arrives: '', next_day: false, arrival_day: '', gap: false });
    return {
        markers,
        data: {
            flights: (initial.flights || []).map(id),
            notes: initial.notes || [],
            connections: (initial.connections || []).map(id),
            published: initial.published || '',
        },
        get notesText() { return this.data.notes.join('\n'); },
        set notesText(value) { this.data.notes = value.split('\n'); },
        addFlight(after) {
            const row = blankFlight();
            const prev = after === undefined ? this.data.flights[this.data.flights.length - 1] : this.data.flights[after];
            if (prev) { row.day = prev.day; row.arrival_day = prev.arrival_day; row.flight = prev.flight; row.markers = [...prev.markers]; row.from = prev.to; }
            if (after === undefined) this.data.flights.push(row); else this.data.flights.splice(after + 1, 0, row);
        },
        addConnection() {
            this.data.connections.push(id({ marker: null, flights: '', route: '', timing: '', note: '' }));
        },
        toggleMarker(row, name) {
            row.markers = row.markers.includes(name) ? row.markers.filter((m) => m !== name) : [...row.markers, name];
        },
        move(list, i, step) {
            const j = i + step;
            if (j < 0 || j >= list.length) return;
            const [row] = list.splice(i, 1);
            list.splice(j, 0, row);
        },
    };
}
</script>
@endpush
