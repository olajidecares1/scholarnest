<x-dashboard-layout page-title="Report Card Template" page-subtitle="Exactly how your report cards will look when you generate them.">
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('results.index') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-primary-600 transition-colors duration-150 hover:text-primary-700">
                <i class="fa-solid fa-chevron-left text-[11px]"></i>
                Back to Results
            </a>
        </div>

        <div class="rounded-[10px] border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <p class="text-sm font-bold text-gray-900 dark:text-white">This is the real template</p>
            <p class="field-hint mt-1">
                The page below is rendered by the same template that produces your printed report cards &mdash;
                not a mock-up. The pupil, marks, grades and remarks are sample data; your school&rsquo;s name, logo,
                watermark, colours, address and grade bands are your own.
            </p>

            <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ([
                    ['A4 portrait', 'fa-file-lines'],
                    [$school->logoUrl() ? 'Logo in use' : 'No logo uploaded', 'fa-image'],
                    [$school->logoUrl() ? 'Watermark on' : 'No watermark', 'fa-droplet'],
                    ['All 6 sections', 'fa-list-check'],
                ] as [$label, $icon])
                    <div class="flex items-center gap-2 rounded-[8px] bg-gray-50 px-3 py-2 dark:bg-gray-900/40">
                        <i class="fa-solid {{ $icon }} text-primary-600 dark:text-primary-300"></i>
                        <span class="text-[11px] font-semibold text-gray-700 dark:text-gray-200">{{ $label }}</span>
                    </div>
                @endforeach
            </div>

            @unless ($school->logoUrl())
                <p class="mt-3 rounded-[8px] bg-amber-50 px-3 py-2 text-[11.5px] text-amber-800 dark:bg-amber-900/20 dark:text-amber-300">
                    <i class="fa-solid fa-triangle-exclamation mr-1"></i>
                    Upload your school logo under Settings to see it in the letterhead and as the page watermark.
                </p>
            @endunless
        </div>

        {{-- The school's own report card colour. Typed (a name, #code, rgb()
             or rgba()), picked, or tapped from a few school colours; the card
             below redraws in it as it changes, and Save keeps it for every
             report card, on screen and in the PDF. --}}
        <div
            class="rounded-[10px] border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800"
            data-report-card-color
            x-data="{
                value: @js(old('report_card_color', $school->report_card_color ?? '')),
                hex: @js($reportColor->main),
                error: @js($errors->first('report_card_color')),
                busy: false,
                request: 0,
                async preview() {
                    const typed = this.value.trim();
                    if (typed === '') { return; }
                    const ticket = ++this.request;
                    this.busy = true;
                    try {
                        const response = await fetch(@js(route('results.template-preview')) + '?color=' + encodeURIComponent(typed), { headers: { Accept: 'application/json' } });
                        const data = await response.json();
                        if (ticket !== this.request) { return; }
                        if (! response.ok) { this.error = data.message ?? 'That is not a colour we recognise.'; return; }
                        this.error = '';
                        this.hex = data.color;
                        document.querySelector('[data-report-card-sheet]').innerHTML = data.html;
                        window.dispatchEvent(new CustomEvent('report-card-redrawn'));
                    } catch (e) {
                        // Offline or a hiccup: the saved colour still shows.
                    } finally {
                        if (ticket === this.request) { this.busy = false; }
                    }
                },
                pick(colour) { this.value = colour; this.preview(); },
            }"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-bold text-gray-900 dark:text-white">Report card colour</h2>
                <span class="text-xs font-semibold {{ $reportColor->chosen ? 'text-green-700 dark:text-green-300' : 'text-gray-500 dark:text-gray-400' }}">{{ $reportColor->chosen ? 'Your colour is in use' : 'Standard colour' }}</span>
            </div>
            <small class="field-hint mt-0.5 block">
                Used for the headings, the bars at the top and bottom, and the lines of the subject and other tables,
                and on your ID cards in place of the navy.
                Type a colour name (maroon, navy, dark green), a code like <span class="font-mono">#7b1e3a</span>,
                or <span class="font-mono">rgb(123, 30, 58)</span> / <span class="font-mono">rgba(123, 30, 58, 0.9)</span>, or pick one.
            </small>

            <form method="POST" action="{{ route('results.report-card-color') }}" class="mt-3">
                @csrf
                @method('PUT')
                <div class="flex flex-wrap items-center gap-2">
                    <label class="relative h-10 w-12 shrink-0 cursor-pointer overflow-hidden rounded-[8px] border border-gray-300 dark:border-gray-600" :style="`background-color: ${hex}`" title="Pick a colour">
                        <span class="sr-only">Pick a colour</span>
                        <input type="color" class="absolute inset-0 h-full w-full cursor-pointer opacity-0" :value="hex" @input="pick($event.target.value)">
                    </label>
                    <input
                        type="text"
                        name="report_card_color"
                        x-model="value"
                        @input.debounce.400ms="preview()"
                        maxlength="60"
                        autocomplete="off"
                        spellcheck="false"
                        placeholder="e.g. maroon, #7b1e3a, rgb(123, 30, 58)"
                        class="min-w-0 flex-1 rounded-[8px] border-gray-300 font-mono text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
                        :class="error ? 'border-red-500' : ''"
                        aria-label="Report card colour"
                    >
                    <button type="submit" class="btn shrink-0 rounded-[8px] bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:bg-blue-700">Save colour</button>
                </div>
                <p class="mt-1.5 text-xs font-semibold text-red-600 dark:text-red-400" x-show="error" x-text="error" x-cloak></p>
                <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400" x-show="busy" x-cloak>Updating the preview&hellip;</p>

                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach ([
                        ['Navy', '#111a35'],
                        ['Maroon', '#7b1e3a'],
                        ['Wine', '#5b1a2e'],
                        ['Royal blue', '#1e40af'],
                        ['Green', '#166534'],
                        ['Purple', '#5b21b6'],
                        ['Brown', '#7c2d12'],
                        ['Black', '#111111'],
                    ] as [$name, $colour])
                        <button type="button" @click="pick('{{ $colour }}')" class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 px-2.5 py-1 text-xs font-semibold text-gray-700 transition-colors duration-150 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                            <span class="h-3.5 w-3.5 rounded-full" style="background-color: {{ $colour }};"></span>
                            {{ $name }}
                        </button>
                    @endforeach
                </div>
            </form>

            @if ($reportColor->chosen)
                <form method="POST" action="{{ route('results.report-card-color') }}" class="mt-3">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="reset" value="1">
                    <button type="submit" class="text-xs font-semibold text-gray-600 underline hover:text-gray-900 dark:text-gray-300">Use the standard colour instead</button>
                </form>
            @endif
        </div>

        {{-- The card itself, at the width an A4 page renders to (794px), made
             smaller to fit a phone rather than cut off at the side. --}}
        <div
            class="rounded-[10px] bg-gray-100 p-2 sm:p-4 dark:bg-gray-900"
            x-data="{
                scale: 1,
                height: null,
                fit() {
                    this.scale = Math.min(1, (this.$el.clientWidth - (window.innerWidth < 640 ? 16 : 32)) / 794);
                    this.$nextTick(() => { this.height = this.$refs.sheet.offsetHeight * this.scale; });
                },
            }"
            x-init="fit()"
            @resize.window.debounce.100ms="fit()"
            @report-card-redrawn.window="fit()"
        >
            <div class="relative mx-auto overflow-hidden" style="width: 794px;" :style="`width: ${794 * scale}px; ${height ? `height: ${height}px;` : ''}`">
                <div x-ref="sheet" data-report-card-sheet style="width: 794px; transform-origin: top left;" :style="`width: 794px; transform: scale(${scale}); transform-origin: top left`">
                    @include('school-admin.results._report-card', $reportCard)
                </div>
            </div>
        </div>
    </div>
</x-dashboard-layout>
