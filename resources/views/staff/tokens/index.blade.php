{{-- Exam tokens for a class teacher's own class. See Staff\ResultTokenController. --}}
<x-staff-layout page-title="Exam Tokens" page-subtitle="Generate, print and send your class's exam tokens to parents.">
    <div class="space-y-6">
        @if (session('status'))
            <div class="rounded-[10px] bg-green-50 p-4 text-sm font-medium text-green-700 dark:bg-green-900/30 dark:text-green-400">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="rounded-[10px] bg-red-50 p-4 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-400">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        @unless ($resultLinkLive)
            <div class="rounded-[10px] border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-900/20 dark:text-amber-200">
                Your school's result-checking link is switched off, so parents cannot check results yet. Ask your School Admin to switch it on.
            </div>
        @endunless

        {{-- Tokens just made, reissued or shown: the only time they are on the page. --}}
        @if (! empty($issuedTokens))
            <div class="rounded-[10px] border-2 border-green-300 bg-green-50 p-5 dark:border-green-800 dark:bg-green-900/20">
                <p class="font-bold text-gray-900 dark:text-white"><i class="fa-solid fa-key mr-1.5 text-green-600" aria-hidden="true"></i>{{ count($issuedTokens) === 1 ? 'Token' : count($issuedTokens).' tokens' }}, shown once</p>
                <small class="mt-0.5 block text-sm text-gray-700 dark:text-gray-200">Keep them private. Print the slips or send them to parents below.</small>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="text-xs uppercase tracking-wide text-gray-700 dark:text-gray-300">
                            <tr><th class="py-2 pr-4">Pupil</th><th class="py-2 pr-4">Admission No.</th><th class="py-2">Token</th></tr>
                        </thead>
                        <tbody class="divide-y divide-green-200 dark:divide-green-900/50">
                            @foreach ($issuedTokens as $issued)
                                <tr>
                                    <td class="py-2 pr-4 font-semibold text-gray-900 dark:text-white">{{ $issued['student'] }}</td>
                                    <td class="py-2 pr-4 font-mono text-gray-800 dark:text-gray-100">{{ $issued['admission_number'] }}</td>
                                    <td class="py-2 font-mono text-base font-bold tracking-wider text-gray-900 dark:text-white">{{ $issued['token'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        {{-- Which class, year and term. --}}
        <div class="rounded-[10px] border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <form method="GET" class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                    <label class="field-label" for="class">Class</label>
                    @if ($classes->count() > 1)
                        <select id="class" name="class" onchange="this.form.submit()" class="mt-1 w-full">
                            @foreach ($classes as $class)
                                <option value="{{ $class }}" @selected($className === $class)>{{ $class }}</option>
                            @endforeach
                        </select>
                    @else
                        <p class="mt-1 rounded-[8px] border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm font-semibold text-gray-800 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-100">{{ $className }}</p>
                        <input type="hidden" name="class" value="{{ $className }}">
                    @endif
                </div>
                <div>
                    <label class="field-label" for="session">Academic Session</label>
                    <select id="session" name="session" onchange="this.form.submit()" class="mt-1 w-full">
                        @foreach ($sessionOptions as $option)
                            <option value="{{ $option }}" @selected($selectedSession === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="field-label" for="term">Term</label>
                    <select id="term" name="term" onchange="this.form.submit()" class="mt-1 w-full">
                        @foreach ($termOptions as $option)
                            <option value="{{ $option->value }}" @selected($selectedTerm === $option)>{{ $option->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </form>
        </div>

        @if (! $examination)
            <div class="rounded-[10px] border border-dashed border-gray-300 bg-white p-10 text-center dark:border-gray-700 dark:bg-gray-800">
                <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">No examination recorded yet</p>
                <small class="mt-1 block text-sm text-gray-700 dark:text-gray-300">{{ $className }} has no examination for {{ $selectedSession }}, {{ $selectedTerm->label() }} yet.</small>
            </div>
        @else
            {{-- How things stand. --}}
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ([['Pupils', $counts['pupils'], 'text-gray-900 dark:text-white'], ['Working tokens', $counts['usable'], 'text-green-700 dark:text-green-400'], ['No token yet', $counts['none'], 'text-amber-700 dark:text-amber-300'], ['Used up / stopped', $counts['unusable'], 'text-red-700 dark:text-red-400']] as [$label, $value, $colour])
                    <div class="rounded-[10px] border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        <span class="block text-2xl font-bold {{ $colour }}">{{ $value }}</span>
                        <span class="text-xs text-gray-700 dark:text-gray-300">{{ $label }}</span>
                    </div>
                @endforeach
            </div>

            @php
                $allIds = $rows->map(fn ($r) => $r['student']->uuid)->values();
                $rt = \App\Support\ResultDetailsRoutes::staff($school);
            @endphp

            <div class="rounded-[10px] border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800"
                 x-data="{ all: @js($allIds), picked: [], get allPicked() { return this.all.length > 0 && this.picked.length === this.all.length } }">

                {{-- What to do: for the ticked pupils, or the whole class. --}}
                <div class="flex flex-col gap-3 border-b border-gray-100 p-4 dark:border-gray-700">
                    <p class="text-sm text-gray-700 dark:text-gray-200">
                        <span x-show="picked.length === 0">Tick pupils to act on just them, or do it for the whole of {{ $className }}.</span>
                        <span x-show="picked.length > 0" x-cloak class="font-semibold text-gray-900 dark:text-white"><span x-text="picked.length"></span> selected</span>
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" x-on:click="picked = allPicked ? [] : [...all]" class="btn inline-flex items-center gap-1.5 rounded-[8px] border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-800 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-100 dark:hover:bg-gray-700">
                            <i class="fa-solid" :class="allPicked ? 'fa-square-minus' : 'fa-square-check'" aria-hidden="true"></i>
                            <span x-text="allPicked ? 'Clear selection' : 'Select all'"></span>
                        </button>

                        {{-- The ticked pupils: new tokens in place of their old ones, or none. --}}
                        <form method="POST" action="{{ route('staff.tokens.bulk', [$school, $examination]) }}" class="inline-block" x-show="picked.length > 0" x-cloak
                              x-on:submit="if (! confirm('Make new tokens for the ' + picked.length + ' selected pupil(s)? Their old tokens stop working.')) $event.preventDefault()">
                            @csrf
                            <input type="hidden" name="action" value="regenerate">
                            <template x-for="id in picked" :key="id"><input type="hidden" name="students[]" :value="id"></template>
                            <button type="submit" class="btn inline-flex items-center gap-1.5 rounded-[8px] bg-amber-500 px-3 py-2 text-xs font-semibold text-white hover:bg-amber-600">
                                <i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i> <span>Regenerate selected (<span x-text="picked.length"></span>)</span>
                            </button>
                        </form>
                        <form method="POST" action="{{ route('staff.tokens.bulk', [$school, $examination]) }}" class="inline-block" x-show="picked.length > 0" x-cloak
                              x-on:submit="if (! confirm('Delete the tokens of the ' + picked.length + ' selected pupil(s)? They stop working at once.')) $event.preventDefault()">
                            @csrf
                            <input type="hidden" name="action" value="delete">
                            <template x-for="id in picked" :key="id"><input type="hidden" name="students[]" :value="id"></template>
                            <button type="submit" class="btn inline-flex items-center gap-1.5 rounded-[8px] bg-red-600 px-3 py-2 text-xs font-semibold text-white hover:bg-red-700">
                                <i class="fa-solid fa-trash" aria-hidden="true"></i> <span>Delete selected tokens (<span x-text="picked.length"></span>)</span>
                            </button>
                        </form>

                        <form method="POST" action="{{ route('staff.tokens.generate', [$school, $examination]) }}" class="inline-block">
                            @csrf
                            <template x-for="id in picked" :key="id"><input type="hidden" name="students[]" :value="id"></template>
                            <button type="submit" class="btn inline-flex items-center gap-1.5 rounded-[8px] bg-primary-600 px-3 py-2 text-xs font-semibold text-white hover:bg-primary-700">
                                <i class="fa-solid fa-key" aria-hidden="true"></i>
                                <span x-show="picked.length === 0">Generate missing tokens</span>
                                <span x-show="picked.length > 0" x-cloak>Generate for selected (<span x-text="picked.length"></span>)</span>
                            </button>
                        </form>

                        {{-- The class's tokens as an A4 PDF: downloaded to the device,
                             or opened to print. Working tokens only. --}}
                        <form method="GET" action="{{ route('staff.tokens.print', [$school, $examination]) }}" class="inline-block">
                            <input type="hidden" name="download" value="1">
                            <template x-for="id in picked" :key="id"><input type="hidden" name="students[]" :value="id"></template>
                            <button type="submit" class="btn inline-flex items-center gap-1.5 rounded-[8px] bg-gray-900 px-3 py-2 text-xs font-semibold text-white hover:bg-gray-800 dark:bg-gray-100 dark:text-gray-900 dark:hover:bg-white">
                                <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
                                <span x-show="picked.length === 0">Download tokens (PDF, A4)</span>
                                <span x-show="picked.length > 0" x-cloak>Download selected (<span x-text="picked.length"></span>) PDF</span>
                            </button>
                        </form>
                        <form method="GET" action="{{ route('staff.tokens.print', [$school, $examination]) }}" target="_blank" class="inline-block">
                            <template x-for="id in picked" :key="id"><input type="hidden" name="students[]" :value="id"></template>
                            <button type="submit" class="btn inline-flex items-center gap-1.5 rounded-[8px] border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-800 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-100 dark:hover:bg-gray-700">
                                <i class="fa-solid fa-print" aria-hidden="true"></i> Print
                            </button>
                        </form>

                        <div x-show="picked.length > 0" x-cloak>
                            <x-send-result-details :action="$rt->url('preview')" label="Send to selected parents">
                                <input type="hidden" name="examination" value="{{ $examination->uuid }}">
                                <template x-for="id in picked" :key="id"><input type="hidden" name="students[]" :value="id"></template>
                            </x-send-result-details>
                        </div>
                        <div x-show="picked.length === 0">
                            <x-send-result-details :action="$rt->url('preview')" label="Send to {{ $className }} parents">
                                <input type="hidden" name="examination" value="{{ $examination->uuid }}">
                                <input type="hidden" name="all" value="1">
                            </x-send-result-details>
                        </div>

                        <form method="GET" action="{{ $rt->url('broadcast', $examination) }}" class="inline-block">
                            <template x-for="id in picked" :key="id"><input type="hidden" name="students[]" :value="id"></template>
                            <button type="submit" class="btn inline-flex items-center gap-1.5 rounded-[8px] bg-[#25D366] px-3 py-2 text-xs font-semibold text-white hover:bg-[#1ebe5b]">
                                <i class="fa-brands fa-whatsapp" aria-hidden="true"></i> WhatsApp broadcast
                            </button>
                        </form>

                        <a href="{{ $rt->url('history') }}" class="btn inline-flex items-center gap-1.5 rounded-[8px] border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-800 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-100 dark:hover:bg-gray-700">
                            <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Sending history
                        </a>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="stack-cards w-full min-w-[820px] text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-700 dark:bg-gray-900/40 dark:text-gray-300">
                            <tr>
                                <th class="w-10 py-3 pl-4 pr-0"><input type="checkbox" :checked="allPicked" x-on:change="picked = $event.target.checked ? [...all] : []" aria-label="Select every pupil"></th>
                                <th class="w-12 px-4 py-3 font-semibold">S/N</th>
                                <th class="px-4 py-3 font-semibold">Pupil</th>
                                <th class="px-4 py-3 font-semibold">Admission No.</th>
                                <th class="px-4 py-3 font-semibold">Token</th>
                                <th class="px-4 py-3 font-semibold">Views</th>
                                <th class="px-4 py-3 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @forelse ($rows as $row)
                                @php($student = $row['student'])
                                @php($pin = $row['pin'])
                                <tr class="align-middle">
                                    <td data-label="" class="py-3 pl-4 pr-0"><input type="checkbox" value="{{ $student->uuid }}" x-model="picked" aria-label="Select {{ $student->fullName() }}"></td>
                                    <td data-label="S/N" class="px-4 py-3 tabular-nums text-gray-700 dark:text-gray-300">{{ $loop->iteration }}</td>
                                    <td data-label="Pupil" class="px-4 py-3 font-semibold text-gray-900 dark:text-white">{{ $student->fullName() }}</td>
                                    <td data-label="Admission No." class="px-4 py-3 font-mono text-gray-800 dark:text-gray-100">{{ $student->admission_number ?: 'N/A' }}</td>
                                    <td data-label="Token" class="px-4 py-3">
                                        @if (! $pin)
                                            <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-300">No token yet</span>
                                        @elseif ($row['usable'])
                                            <span class="rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-800 dark:bg-green-900/30 dark:text-green-300">Working</span>
                                        @else
                                            <span class="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-700 dark:bg-red-900/30 dark:text-red-300">{{ ucfirst($row['reason']) }}</span>
                                        @endif
                                    </td>
                                    <td data-label="Views" class="px-4 py-3 tabular-nums text-gray-800 dark:text-gray-100">{{ $pin ? $pin->uses_count.' / '.$pin->max_uses : '—' }}</td>
                                    <td data-label="Actions" class="px-4 py-3">
                                        <div class="flex flex-wrap items-center justify-end gap-1.5">
                                            @if (! $pin)
                                                <form method="POST" action="{{ route('staff.tokens.generate', [$school, $examination]) }}">
                                                    @csrf
                                                    <input type="hidden" name="students[]" value="{{ $student->uuid }}">
                                                    <button type="submit" class="icon-btn icon-btn--add" data-tooltip="Generate token" aria-label="Generate a token for {{ $student->fullName() }}"><i class="fa-solid fa-key" aria-hidden="true"></i></button>
                                                </form>
                                            @else
                                                <form method="POST" action="{{ route('staff.tokens.reveal', [$school, $pin]) }}">
                                                    @csrf
                                                    <button type="submit" class="icon-btn icon-btn--view" data-tooltip="Show token" aria-label="Show {{ $student->fullName() }}'s token"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                                                </form>
                                                <form method="POST" action="{{ route('staff.tokens.reissue', [$school, $pin]) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Make a new token for '.($student->fullName()).'? The current one stops working.') }})">
                                                    @csrf
                                                    <button type="submit" class="icon-btn icon-btn--edit" data-tooltip="Reissue" aria-label="Reissue {{ $student->fullName() }}'s token"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i></button>
                                                </form>
                                                @if (in_array($pin->status, [\App\Enums\ResultCheckingPinStatus::Active, \App\Enums\ResultCheckingPinStatus::Suspended], true))
                                                    <form method="POST" action="{{ route('staff.tokens.suspend', [$school, $pin]) }}">
                                                        @csrf
                                                        <button type="submit" class="icon-btn icon-btn--warn" data-tooltip="{{ $pin->status === \App\Enums\ResultCheckingPinStatus::Suspended ? 'Put back' : 'Pause' }}" aria-label="{{ $pin->status === \App\Enums\ResultCheckingPinStatus::Suspended ? 'Put back' : 'Pause' }} {{ $student->fullName() }}'s token"><i class="fa-solid {{ $pin->status === \App\Enums\ResultCheckingPinStatus::Suspended ? 'fa-play' : 'fa-pause' }}" aria-hidden="true"></i></button>
                                                    </form>
                                                    <form method="POST" action="{{ route('staff.tokens.revoke', [$school, $pin]) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Revoke '.($student->fullName()).'\'s token for good?') }})">
                                                        @csrf
                                                        <button type="submit" class="icon-btn icon-btn--delete" data-tooltip="Revoke" aria-label="Revoke {{ $student->fullName() }}'s token"><i class="fa-solid fa-ban" aria-hidden="true"></i></button>
                                                    </form>
                                                @endif
                                                <form method="POST" action="{{ route('staff.tokens.destroy', [$school, $pin]) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Delete '.($student->fullName()).'\'s token? You can generate a new one afterwards.') }})">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="icon-btn icon-btn--delete" data-tooltip="Delete token" aria-label="Delete {{ $student->fullName() }}'s token"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                                                </form>
                                                @if ($row['usable'])
                                                    <x-send-result-details :action="$rt->url('send')" :compact="true" icon="fa-share-from-square" label="Send result link, token and admission no. to parents">
                                                        <input type="hidden" name="examination" value="{{ $examination->uuid }}">
                                                        <input type="hidden" name="students[]" value="{{ $student->uuid }}">
                                                    </x-send-result-details>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-10 text-center text-sm text-gray-700 dark:text-gray-300">No active pupils in {{ $className }} yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</x-staff-layout>
