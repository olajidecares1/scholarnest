@php
    use App\Enums\ClassStream;
    use Illuminate\Support\Str;

    $levelIcon = function (string $name): array {
        $name = Str::lower($name);

        return match (true) {
            Str::contains($name, ['creche', 'kg', 'kinder']) => [
                'path' => 'M12 3l2.6 5.6 6.1.6-4.6 4.1 1.3 6-5.4-3.2-5.4 3.2 1.3-6-4.6-4.1 6.1-.6z',
                'extra' => '',
            ],
            Str::contains($name, 'nursery') => [
                'path' => 'M12 21v-6.5M12 14.5C7.5 14.5 5 11.8 5 7.5c4.5 0 7 2.7 7 7z',
                'extra' => '<path d="M12 14.5c4.5 0 7-2.7 7-7-4.5 0-7 2.7-7 7z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />',
            ],
            Str::contains($name, 'primary') => [
                'path' => 'M4 5.7c2.3-1.1 5.4-1.1 8 0M12 5.7c2.6-1.1 5.7-1.1 8 0v12.6c-2.3-1.1-5.4-1.1-8 0M12 5.7v12.6M4 5.7v12.6c2.3-1.1 5.4-1.1 8 0',
                'extra' => '',
            ],
            Str::contains($name, ['jss', 'junior']) => [
                'path' => 'M8 7.5V6a4 4 0 118 0v1.5M6 8h12a1 1 0 011 1v10a1 1 0 01-1 1H6a1 1 0 01-1-1V9a1 1 0 011-1z',
                'extra' => '<path d="M9.5 8v3.5h5V8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />',
            ],
            default => [
                'path' => 'M12 4.5L3.5 9 12 13.5 20.5 9 12 4.5z',
                'extra' => '<path d="M6.5 11v4c0 1.4 2.5 2.75 5.5 2.75s5.5-1.35 5.5-2.75v-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" /><path d="M20.5 9v5.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />',
            ],
        };
    };

    $streamAccent = fn (?ClassStream $stream) => match ($stream) {
        ClassStream::Science => ['label' => 'Science', 'text' => 'text-blue-700 dark:text-blue-400', 'dot' => 'bg-blue-500'],
        ClassStream::Art => ['label' => 'Art', 'text' => 'text-purple-700 dark:text-purple-400', 'dot' => 'bg-purple-500'],
        ClassStream::Commercial => ['label' => 'Commercial', 'text' => 'text-amber-700 dark:text-amber-400', 'dot' => 'bg-amber-500'],
        default => ['label' => 'Ungrouped', 'text' => 'text-gray-500 dark:text-gray-400', 'dot' => 'bg-gray-400'],
    };
@endphp

<x-dashboard-layout page-title="Academics" page-subtitle="Every class your school runs, organized by level.">
    <div
        class="space-y-8"
        x-data="{
            addLevelOpen: false,
            {{-- The class (or whole level) being split into arms, and the
                 arms' names: the school's own (or A, B, C, D), editable. --}}
            arms: null,
            suggested: @js($armNames),
            names: [],
            remember: false,
            openArms(details) { this.arms = details; this.names = this.suggested.slice(0, 4); this.remember = false },
            setCount(count) {
                count = Math.max(2, Math.min({{ \App\Services\ClassArms::MAX_ARMS }}, parseInt(count) || 2));
                while (this.names.length < count) { this.names.push(this.suggested[this.names.length] ?? String.fromCharCode(65 + this.names.length)) }
                this.names = this.names.slice(0, count);
            },
            armName(base, arm) { arm = (arm || '').trim(); return /^[A-Za-z0-9]$/.test(arm) && /\d$/.test(base) ? base + arm.toUpperCase() : base + ' ' + (arm.length === 1 ? arm.toUpperCase() : arm) },
        }"
        @keydown.escape.window="arms = null"
    >
        @if (session('status'))
            <div class="rounded-[5px] bg-green-50 p-4 text-sm font-medium text-green-700 dark:bg-green-900/30 dark:text-green-400 lg:rounded-[10px]">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-[5px] bg-red-50 p-4 text-sm font-medium text-red-700 dark:bg-red-900/30 dark:text-red-400 lg:rounded-[10px]" role="alert">
                {{ $errors->first() }}
            </div>
        @endif

        {{-- Academic Excellence is its own card on the public website, so it
             has its own background, separate from the one News and Events
             share. --}}
        <x-card-background-field
            :action="route('website.academics-card-background')"
            :current="$website?->academicsCardImageUrl()"
            title="Academic Excellence card background"
            description="Sits behind the Academic Excellence section of your public website. Leave it empty for the plain background."
        />

        <div class="flex justify-end">
            <button
                type="button"
                @click="addLevelOpen = true"
                class="btn flex items-center gap-2 rounded-[8px] bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition-all duration-300 ease-out hover:-translate-y-0.5 hover:bg-blue-700 hover:shadow-md"
            >
                <i class="fa-solid fa-plus text-[14px] leading-none" aria-hidden="true"></i>
                Add Academic Level
            </button>
        </div>

        <div class="rounded-[5px] border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800 lg:rounded-[10px]">
            <h2 class="text-sm font-bold text-gray-900 dark:text-white">Term Dates</h2>
            <small class="field-hint mt-1">Used to work out "this term's" attendance on report cards and in the Teacher Portal. School days is optional: leave it empty to count Monday to Friday between the two dates, or enter the exact number when the term had holidays. Term attendance totals are checked against it.</small>

            @if ($terms->isNotEmpty())
                <div class="mt-4 overflow-x-auto rounded-[8px] border border-gray-200 dark:border-gray-700">
                    <table class="stack-cards w-full text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-500 dark:bg-gray-900/40 dark:text-gray-400">
                            <tr>
                                <th class="px-3 py-2 font-semibold">Session</th>
                                <th class="px-3 py-2 font-semibold">Term</th>
                                <th class="px-3 py-2 font-semibold">Starts</th>
                                <th class="px-3 py-2 font-semibold">Ends</th>
                                <th class="px-3 py-2 font-semibold">School Days</th>
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @foreach ($terms as $term)
                                <tr>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-200">{{ $term->session }}</td>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-200">{{ $term->term->label() }}</td>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-200">{{ $term->starts_on->format('M j, Y') }}</td>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-200">{{ $term->ends_on->format('M j, Y') }}</td>
                                    <td class="px-3 py-2 text-gray-700 dark:text-gray-200">
                                        {{ $term->schoolDays() }}
                                        @unless ($term->hasConfiguredSchoolDays())
                                            <span class="text-xs text-gray-500 dark:text-gray-400">(Mon&ndash;Fri)</span>
                                        @endunless
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <form method="POST" action="{{ route('academics.terms.destroy', $term) }}" onsubmit="return confirm('Remove these term dates?');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="icon-btn icon-btn--delete icon-btn--sm" data-tooltip="Remove term dates" aria-label="Remove term dates"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <form method="POST" action="{{ route('academics.terms.store') }}" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3 sm:items-end lg:grid-cols-6">
                @csrf
                <x-select-field name="session" label="Session" :options="collect($sessionOptions)->mapWithKeys(fn ($s) => [$s => $s])->all()" :selected="\App\Support\AcademicSession::current()" />
                <x-select-field name="term" label="Term" :options="collect($termOptions)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" />
                <x-text-field name="starts_on" label="Starts On" type="date" required />
                <x-text-field name="ends_on" label="Ends On" type="date" required />
                <x-text-field name="school_days" label="School Days" type="number" min="1" max="366" placeholder="Mon–Fri" />
                <button type="submit" class="btn rounded-[8px] bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:bg-blue-700"><i class="fa-solid fa-floppy-disk btn-icon" aria-hidden="true"></i> Save</button>
            </form>
        </div>

        <div class="rounded-[5px] border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800 lg:rounded-[10px]">
            <h2 class="text-sm font-bold text-gray-900 dark:text-white">Grading</h2>
            <small class="field-hint mt-1">
                Configure the percentage ranges, letters, and descriptions used to grade every score in this school.
                Leave it empty to use the default A to E scale; add even one grade and this school is graded on your scale alone.
            </small>

            @if ($gradeCoverageGaps !== [])
                {{-- Once a school has its own scale, nothing falls back to the
                     built-in one, so an uncovered range would print a dash on a
                     report card instead of a grade. Said here, where it can be
                     fixed, rather than there. --}}
                <div class="mt-4 flex items-start gap-2.5 rounded-[8px] border border-amber-200 bg-amber-50 p-3 dark:border-amber-800 dark:bg-amber-900/20">
                    <i class="fa-solid fa-triangle-exclamation mt-0.5 shrink-0 text-amber-600 dark:text-amber-400"></i>
                    <p class="text-xs leading-[1.6] text-amber-900 dark:text-amber-300">
                        Your scale does not cover
                        @foreach ($gradeCoverageGaps as $gap)<strong>{{ $gap['from'] }} to {{ $gap['to'] }}%</strong>@if (! $loop->last), @endif @endforeach.
                        A score in that range will show no grade. Add a band covering it.
                    </p>
                </div>
            @endif

            @if ($gradeBands->isNotEmpty())
                <div class="mt-4 overflow-x-auto rounded-[8px] border border-gray-200 dark:border-gray-700">
                    <table class="stack-cards w-full text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-500 dark:bg-gray-900/40 dark:text-gray-400">
                            <tr>
                                <th class="px-3 py-2 font-semibold">Min %</th>
                                <th class="px-3 py-2 font-semibold">Max %</th>
                                <th class="px-3 py-2 font-semibold">Letter</th>
                                <th class="px-3 py-2 font-semibold">Description</th>
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @foreach ($gradeBands as $band)
                                <tr x-data="{ editing: false }">
                                    <template x-if="!editing">
                                        <td class="px-3 py-2 text-gray-700 dark:text-gray-200">{{ $band->min_percent }}</td>
                                    </template>
                                    <template x-if="!editing">
                                        <td class="px-3 py-2 text-gray-700 dark:text-gray-200">{{ $band->max_percent }}</td>
                                    </template>
                                    <template x-if="!editing">
                                        <td class="px-3 py-2 font-semibold text-gray-900 dark:text-white">{{ $band->letter }}</td>
                                    </template>
                                    <template x-if="!editing">
                                        <td class="px-3 py-2 text-gray-700 dark:text-gray-200">{{ $band->description ?: 'N/A' }}</td>
                                    </template>
                                    <template x-if="!editing">
                                        <td class="px-3 py-2 text-right">
                                            <div class="icon-btn-group justify-end">
                                                <button type="button" @click="editing = true" class="icon-btn icon-btn--edit icon-btn--sm" data-tooltip="Edit grade" aria-label="Edit grade"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></button>
                                                <form method="POST" action="{{ route('academics.grade-bands.destroy', $band) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Remove grade '.($band->letter).'?') }});" class="inline">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="icon-btn icon-btn--delete icon-btn--sm" data-tooltip="Remove grade" aria-label="Remove grade"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>
                                                </form>
                                            </div>
                                        </td>
                                    </template>

                                    <template x-if="editing">
                                        <td colspan="5" class="px-3 py-2">
                                            <form method="POST" action="{{ route('academics.grade-bands.update', $band) }}" class="grid grid-cols-1 gap-2 sm:grid-cols-5 sm:items-end">
                                                @csrf @method('PUT')
                                                <input type="number" name="min_percent" value="{{ $band->min_percent }}" min="0" max="100" required  placeholder="Min %">
                                                <input type="number" name="max_percent" value="{{ $band->max_percent }}" min="0" max="100" required  placeholder="Max %">
                                                <input type="text" name="letter" value="{{ $band->letter }}" maxlength="3" required  placeholder="Letter">
                                                <input type="text" name="description" value="{{ $band->description }}" maxlength="100"  placeholder="Description">
                                                <div class="flex gap-2">
                                                    <button type="submit" class="btn rounded-[8px] bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700"><i class="fa-solid fa-floppy-disk btn-icon" aria-hidden="true"></i> Save</button>
                                                    <button type="button" @click="editing = false" class="btn rounded-[8px] border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 dark:border-gray-600 dark:text-gray-200"><i class="fa-solid fa-xmark btn-icon" aria-hidden="true"></i> Cancel</button>
                                                </div>
                                            </form>
                                        </td>
                                    </template>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <form method="POST" action="{{ route('academics.grade-bands.store') }}" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-5 sm:items-end">
                @csrf
                <x-text-field name="min_percent" label="Min %" type="number" min="0" max="100" required />
                <x-text-field name="max_percent" label="Max %" type="number" min="0" max="100" required />
                <x-text-field name="letter" label="Letter" maxlength="3" placeholder="e.g. A" required />
                <x-text-field name="description" label="Description" placeholder="e.g. Excellent" />
                <button type="submit" class="btn rounded-[8px] bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:bg-blue-700"><i class="fa-solid fa-plus btn-icon" aria-hidden="true"></i> Add Grade</button>
            </form>
        </div>

        {{-- Cumulative session results. Optional, per school, on every plan.
             Off by default; turning it on or off changes no mark, grade or
             position, it only adds the session figures to Third Term cards
             and the Session Results view. --}}
        <div id="cumulative-results" class="rounded-[5px] border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800 lg:rounded-[10px]">
            <h2 class="text-sm font-bold text-gray-900 dark:text-white">Cumulative Session Results</h2>
            <small class="field-hint mt-1">
                Add each student's First, Second and Third Term results together into one result for the whole session.
                When on, Third Term report cards show every term side by side with the session total, average, grade and position,
                and Results gets a Session Results view. Grades use the grading scale above. Term results are not changed either way.
            </small>

            <form method="POST" action="{{ route('academics.cumulative-results.update') }}" class="mt-4 space-y-4" x-data="{ enabled: @js((bool) old('cumulative_results_enabled', $cumulativeSchool->usesCumulativeResults())) }">
                @csrf @method('PUT')

                <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200">
                    <input type="checkbox" name="cumulative_results_enabled" value="1" x-model="enabled" class="mt-0.5 w-4 text-blue-600">
                    <span>
                        Use cumulative session results
                        <small class="block text-xs text-gray-500 dark:text-gray-400">Your choice. You can turn this off again at any time.</small>
                    </span>
                </label>

                {{-- Hidden, not removed, while off: still sent, so turning the
                     feature off keeps the school's last answer. --}}
                <div x-show="enabled" x-cloak>
                    <x-select-field
                        name="cumulative_average_basis"
                        label="When a term has no result"
                        :options="collect($cumulativeBasisOptions)->mapWithKeys(fn ($basis) => [$basis->value => $basis->label()])->all()"
                        :selected="old('cumulative_average_basis', $cumulativeSchool->cumulative_average_basis?->value ?? 'terms_taken')"
                        helper="Only matters for a student missing a term, for example one who joined in Second Term."
                        required
                    />
                </div>

                <button type="submit" class="btn rounded-[8px] bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:bg-blue-700"><i class="fa-solid fa-floppy-disk btn-icon" aria-hidden="true"></i> Save</button>
            </form>
        </div>

        {{-- The school's own names for its arms, used whenever it splits a
             class or adds an arm. Each arm can still be renamed on its own. --}}
        <div class="rounded-[5px] border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800 lg:rounded-[10px]" data-arm-names-setting>
            <h2 class="text-sm font-bold text-gray-900 dark:text-white">Class arm names</h2>
            <small class="field-hint mt-1 block">
                The names new arms get when you split a class (the <i class="fa-solid fa-layer-group" aria-hidden="true"></i> button on a level, or Arms under a class)
                or tap Add Arm. Leave it as A, B, C, D, or type your school's own names, separated by commas, e.g. Gold, Diamond, Silver, Ruby.
                Any arm can still be renamed on its own with its pencil.
            </small>
            <form method="POST" action="{{ route('academics.classes.arm-names') }}" class="mt-4 flex flex-wrap items-center gap-2">
                @csrf @method('PUT')
                <input type="text" name="arm_names" value="{{ old('arm_names', implode(', ', $ownArmNames)) }}" placeholder="A, B, C, D" maxlength="400" class="min-w-0 flex-1" aria-label="Class arm names">
                <button type="submit" class="btn rounded-[8px] bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition-all duration-200 hover:-translate-y-0.5 hover:bg-blue-700"><i class="fa-solid fa-floppy-disk btn-icon" aria-hidden="true"></i> Save</button>
            </form>
        </div>

        @forelse ($levels as $level)
            @php
                $icon = $levelIcon($level->name);
                $streamGroups = $level->classes->groupBy(fn ($class) => $class->stream?->value);
                $isStreamed = $streamGroups->keys()->filter()->isNotEmpty();
            @endphp

            <div class="rounded-[5px] border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800 lg:rounded-[10px]" x-data="{ editingLevel: false, levelName: @js($level->name), levelCode: @js($level->code) }">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex min-w-0 flex-1 items-center gap-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[8px] bg-indigo-50 text-indigo-600 dark:bg-indigo-900/20 dark:text-indigo-400">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                {!! $icon['extra'] !!}
                                <path d="{{ $icon['path'] }}" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </span>
                        <template x-if="!editingLevel">
                            <div class="flex min-w-0 items-center gap-2">
                                <h2 class="truncate text-sm font-bold text-gray-900 dark:text-white" x-text="levelName"></h2>
                                <span x-show="levelCode" x-text="levelCode" class="shrink-0 rounded-[6px] bg-gray-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-gray-500 dark:bg-gray-700 dark:text-gray-400"></span>
                            </div>
                        </template>
                        <form x-show="editingLevel" method="POST" action="{{ route('academics.levels.update', $level) }}" class="flex flex-1 items-center gap-2">
                            @csrf @method('PUT')
                            <input type="text" name="name" x-model="levelName" class="w-full">
                            <input type="text" name="code" x-model="levelCode" maxlength="10" placeholder="Code" title="Admission-number level code, e.g. PRY" class="w-20 shrink-0 uppercase">
                            <button type="submit" class="btn shrink-0 rounded-[8px] bg-blue-600 px-2 py-1 text-xs font-semibold text-white hover:bg-blue-700"><i class="fa-solid fa-floppy-disk btn-icon" aria-hidden="true"></i> Save</button>
                        </form>
                    </div>

                    <div class="icon-btn-group shrink-0">
                        @php $unsplit = $level->classes->whereNull('arm_of'); @endphp
                        @if ($unsplit->isNotEmpty())
                            <button
                                type="button"
                                @click="openArms({ action: @js(route('academics.classes.arms', $unsplit->first())), name: @js($level->name), whole: true, classes: @js($unsplit->pluck('name')->values()) })"
                                class="icon-btn"
                                data-tooltip="Add arms (A, B, C, D) to every class in {{ $level->name }}"
                                aria-label="Add arms to every class in {{ $level->name }}"
                            >
                                <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
                            </button>
                        @endif
                        <button type="button" @click="editingLevel = !editingLevel" class="icon-btn icon-btn--edit" data-tooltip="Edit level" aria-label="Edit level">
                            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                        </button>
                        <form method="POST" action="{{ route('academics.levels.destroy', $level) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Delete '.($level->name).' and every class inside it?') }});">
                            @csrf @method('DELETE')
                            <button type="submit" class="icon-btn icon-btn--delete" data-tooltip="Delete level" aria-label="Delete level">
                                <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                            </button>
                        </form>
                    </div>
                </div>

                <div class="mt-5 space-y-5">
                    @if ($isStreamed)
                        @foreach ([ClassStream::Science, ClassStream::Art, ClassStream::Commercial, null] as $stream)
                            @php $classes = $streamGroups->get($stream?->value ?? '', collect()); @endphp
                            @if ($classes->isNotEmpty() || $stream !== null)
                                @php $accent = $streamAccent($stream); @endphp
                                <div>
                                    <p class="mb-2 flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wide {{ $accent['text'] }}">
                                        <span class="h-1.5 w-1.5 rounded-full {{ $accent['dot'] }}"></span>
                                        {{ $accent['label'] }}
                                    </p>
                                    @include('school-admin.academics._class-grid', ['classes' => $classes, 'level' => $level, 'stream' => $stream])
                                </div>
                            @endif
                        @endforeach
                    @else
                        @include('school-admin.academics._class-grid', ['classes' => $level->classes, 'level' => $level])
                    @endif
                </div>
            </div>
        @empty
            <div class="col-span-full rounded-[5px] border border-dashed border-gray-300 p-10 text-center text-sm text-gray-500 dark:border-gray-600 dark:text-gray-400 lg:rounded-[10px]">
                No academic levels yet. Click "Add Academic Level" to get started.
            </div>
        @endforelse

        {{-- Split a class, or every class in a level, into arms. --}}
        <div x-show="arms" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4" role="dialog" aria-modal="true" aria-labelledby="arms-title" data-arms-modal>
            <div @click.outside="arms = null" class="w-full max-w-md rounded-[10px] bg-white p-6 shadow-xl dark:bg-gray-800">
                <h3 id="arms-title" class="text-base font-bold text-gray-900 dark:text-white">
                    <span x-text="arms?.whole ? 'Add arms to every class in ' + arms?.name : 'Split ' + arms?.name + ' into arms'"></span>
                </h3>
                <small class="field-hint mt-1 block">
                    Each arm becomes a class of its own: its own students, class teacher, subjects and results. The students, teacher and subjects
                    <span x-text="arms?.whole ? 'each class has now' : arms?.name + ' has now'"></span> go to the first arm, and you move students to the other arms from the Students list.
                    Any arm can be renamed later with its pencil.
                </small>
                <form method="POST" :action="arms?.action" class="mt-4 space-y-3">
                    @csrf
                    <input type="hidden" name="whole_level" :value="arms?.whole ? 1 : 0">
                    <div>
                        <label for="arm-count" class="field-label">How many arms?</label>
                        <input id="arm-count" type="number" min="2" max="{{ \App\Services\ClassArms::MAX_ARMS }}" :value="names.length" @input="setCount($event.target.value)" required class="mt-1.5 w-28">
                    </div>
                    <div>
                        <p class="field-label">Arm names</p>
                        <small class="field-hint mt-0.5 block">A, B, C, D, or your school's own, such as Gold, Diamond, Silver.</small>
                        <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3" data-arm-names>
                            <template x-for="(name, i) in names" :key="i">
                                <input type="text" name="names[]" x-model="names[i]" maxlength="30" required class="w-full text-center" :aria-label="'Name of arm ' + (i + 1)">
                            </template>
                        </div>
                    </div>
                    <div class="rounded-[8px] bg-gray-50 p-3 dark:bg-gray-900/40">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">You will have</p>
                        <template x-for="base in (arms?.whole ? arms.classes : [arms?.name]).slice(0, 4)" :key="base">
                            <p class="mt-1 text-sm text-gray-800 dark:text-gray-200">
                                <template x-for="(name, i) in names" :key="i">
                                    <span class="mr-1 inline-block rounded-[6px] bg-white px-1.5 py-0.5 text-xs font-semibold ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700" x-text="armName(base, name)"></span>
                                </template>
                            </p>
                        </template>
                        <p class="mt-1 text-[11px] font-semibold text-gray-500 dark:text-gray-400" x-show="arms?.whole && arms.classes.length > 4" x-text="'... and the same for ' + (arms?.classes.length - 4) + ' more'"></p>
                    </div>
                    <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200">
                        <input type="checkbox" name="remember" value="1" x-model="remember" class="mt-0.5 w-4 text-blue-600">
                        <span>Use these names for every class I split from now on</span>
                    </label>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="arms = null" class="btn rounded-[8px] border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 dark:border-gray-600 dark:text-gray-200"><i class="fa-solid fa-xmark btn-icon" aria-hidden="true"></i> Cancel</button>
                        <button type="submit" class="btn rounded-[8px] bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"><i class="fa-solid fa-layer-group btn-icon" aria-hidden="true"></i> Create arms</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Add Level modal --}}
        <div x-show="addLevelOpen" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 p-4">
            <div @click.outside="addLevelOpen = false" class="w-full max-w-md rounded-[8px] bg-white p-6 dark:bg-gray-800">
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">Add Academic Level</h3>
                <small class="field-hint mt-1">e.g. Senior Secondary School, Junior Secondary School, Upper Primary, Lower Primary, Nursery, Kindergarten/Creche, or any other level your school uses.</small>
                <form method="POST" action="{{ route('academics.levels.store') }}" class="mt-4 space-y-2">
                    @csrf
                    <input type="text" name="name" required placeholder="Level name" class="w-full">
                    <div>
                        <input type="text" name="code" maxlength="10" placeholder="Code (optional, e.g. PRY)" class="w-full uppercase">
                        <small class="field-hint mt-1">Used in auto-generated admission numbers for classes in this level, e.g. "PRY" &rarr; MIS-2025/2026-PRY-004.</small>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="addLevelOpen = false" class="btn rounded-[8px] border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 dark:border-gray-600 dark:text-gray-200"><i class="fa-solid fa-xmark btn-icon" aria-hidden="true"></i> Cancel</button>
                        <button type="submit" class="btn rounded-[8px] bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"><i class="fa-solid fa-floppy-disk btn-icon" aria-hidden="true"></i> Save Level</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-dashboard-layout>
