{{-- Admin links and layout unless a class teacher's (App\Support\ResultDetailsRoutes). --}}
@php
    $rt ??= \App\Support\ResultDetailsRoutes::admin();
@endphp
{{-- WhatsApp broadcast of result details. See ResultBroadcastController. --}}
@php
    $card = 'rounded-[10px] border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-800';
    $count = $students->count();
@endphp

<x-dynamic-component :component="$rt->layout()" page-title="WhatsApp broadcast" page-subtitle="{{ $examination->class_name }} · {{ $examination->term->label() }} {{ $examination->session }}">
    <div class="mx-auto max-w-2xl space-y-5">
        <div class="flex flex-wrap justify-end gap-2">
            <a href="{{ $rt->url('results', ['class' => $examination->class_name, 'session' => $examination->session, 'term' => $examination->term->value]) }}" class="btn inline-flex items-center gap-2 rounded-[8px] border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-900 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-100 dark:hover:bg-gray-700">
                <i class="fa-solid fa-chevron-left text-[12px]" aria-hidden="true"></i> Results
            </a>
        </div>

        @if ($errors->any())
            <div class="rounded-[10px] bg-red-50 p-4 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-400">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        @unless ($resultLinkLive)
            <div class="rounded-[10px] border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-900/20 dark:text-amber-200">
                Your result-checking link is switched off, so the links would not open. Switch it on under Exam Tokens first.
            </div>
        @endunless

        {{-- Who gets what. --}}
        <div class="{{ $card }}">
            <h2 class="font-bold text-gray-900 dark:text-white">
                {{ $chosen === [] ? 'The whole of '.$examination->class_name : $count.' selected '.Str::plural('pupil', $count) }}
            </h2>
            <div class="mt-3 grid grid-cols-3 gap-3 text-center">
                <div class="rounded-[8px] bg-gray-50 p-3 dark:bg-gray-900/40">
                    <span class="block text-2xl font-bold text-gray-900 dark:text-white">{{ $count }}</span>
                    <span class="text-xs text-gray-700 dark:text-gray-300">{{ Str::plural('pupil', $count) }}</span>
                </div>
                <div class="rounded-[8px] bg-green-50 p-3 dark:bg-green-900/20">
                    <span class="block text-2xl font-bold text-green-700 dark:text-green-400">{{ $messages }}</span>
                    <span class="text-xs text-gray-700 dark:text-gray-300">WhatsApp {{ Str::plural('message', $messages) }}</span>
                </div>
                <div class="rounded-[8px] p-3 {{ $missing->isNotEmpty() ? 'bg-amber-50 dark:bg-amber-900/20' : 'bg-gray-50 dark:bg-gray-900/40' }}">
                    <span class="block text-2xl font-bold {{ $missing->isNotEmpty() ? 'text-amber-700 dark:text-amber-300' : 'text-gray-900 dark:text-white' }}">{{ $missing->count() }}</span>
                    <span class="text-xs text-gray-700 dark:text-gray-300">no parent number</span>
                </div>
            </div>
            <ul class="mt-4 space-y-1.5 text-sm text-gray-700 dark:text-gray-200">
                <li><i class="fa-solid fa-check mr-1.5 text-green-600" aria-hidden="true"></i>Each parent gets <strong>only their own child's</strong> name, class, admission number, exam token and result link.</li>
                <li><i class="fa-solid fa-check mr-1.5 text-green-600" aria-hidden="true"></i>Numbers come from each pupil's own record. Only tokens you generated under Exam Tokens are sent.</li>
                <li><i class="fa-solid fa-check mr-1.5 text-green-600" aria-hidden="true"></i>The link opens the result straight away: no portal, nothing to type.</li>
            </ul>

            @if ($noToken->isNotEmpty())
                <div class="mt-3 rounded-[8px] border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900/50 dark:bg-red-900/20 dark:text-red-300">
                    <p class="font-semibold">{{ $noToken->count() }} {{ Str::plural('pupil', $noToken->count()) }} left out: no exam token they can use</p>
                    <ul class="mt-1 space-y-0.5 text-xs">
                        @foreach ($noToken as $pupil)
                            <li>{{ $pupil['name'] }} ({{ $pupil['reason'] }})</li>
                        @endforeach
                    </ul>
                    <a href="{{ $rt->url('tokens') }}" class="mt-2 inline-block text-xs font-semibold underline">Generate tokens under Exam Tokens</a>, then come back.
                </div>
            @endif

            @if ($missing->isNotEmpty())
                <details class="mt-3 text-sm">
                    <summary class="cursor-pointer font-semibold text-amber-800 dark:text-amber-300">
                        {{ $missing->count() }} {{ Str::plural('pupil', $missing->count()) }} with no parent WhatsApp number on record
                    </summary>
                    <ul class="mt-2 space-y-1">
                        @foreach ($missing as $pupil)
                            <li class="flex items-center justify-between gap-3">
                                <span class="text-gray-800 dark:text-gray-100">{{ $pupil->fullName() }}</span>
                                <a href="{{ $rt->url('student', $pupil) }}" class="text-xs font-semibold text-primary-700 hover:underline dark:text-primary-300">Add contact</a>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>

        {{-- What one parent receives. --}}
        @if ($sample)
            <div class="{{ $card }}">
                <h2 class="text-sm font-bold text-gray-900 dark:text-white">What each parent receives (example)</h2>
                <div class="mt-3 rounded-[10px] rounded-tl-none bg-[#d9fdd3] p-3 text-sm leading-relaxed text-gray-900 shadow-sm dark:bg-[#005c4b] dark:text-white">
                    <p class="whitespace-pre-line break-words">{{ $sample }}</p>
                </div>
                <p class="mt-2 text-xs text-gray-700 dark:text-gray-300">The token is hidden here; each parent sees their own child's.</p>
                <p class="mt-2 text-xs text-gray-700 dark:text-gray-300">
                    Result link: your result-checking link from Settings,
                    <span class="break-all font-mono">{{ $school->resultLinkUrl() }}</span>,
                    which opens the child's result directly.
                </p>
            </div>
        @endif

        {{-- The one action. --}}
        <form method="POST" action="{{ $rt->url('send') }}" class="{{ $card }}">
            @csrf
            <input type="hidden" name="channel" value="whatsapp">
            <input type="hidden" name="examination" value="{{ $examination->uuid }}">
            @if ($chosen === [])
                <input type="hidden" name="all" value="1">
            @else
                @foreach ($chosen as $uuid)
                    <input type="hidden" name="students[]" value="{{ $uuid }}">
                @endforeach
            @endif

            <button type="submit" @disabled($messages === 0) class="btn flex w-full items-center justify-center gap-2 rounded-[10px] bg-[#25D366] px-4 py-3 text-base font-bold text-white hover:bg-[#1ebe5b] disabled:cursor-not-allowed disabled:opacity-50">
                <i class="fa-brands fa-whatsapp text-xl" aria-hidden="true"></i>
                Send to {{ $messages }} {{ Str::plural('parent', $messages) }} on WhatsApp
            </button>

            @if ($messages === 0)
                {{-- Say why there is nobody to send to, and what to do. --}}
                <div class="mt-3 rounded-[8px] border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900/50 dark:bg-red-900/20 dark:text-red-300">
                    <p class="font-semibold">No parent can be sent to yet.</p>
                    <ul class="mt-1 list-disc space-y-0.5 pl-5 text-xs">
                        @if ($noToken->isNotEmpty())
                            <li>
                                {{ $noToken->count() }} of {{ $count }} {{ Str::plural('pupil', $count) }} {{ $noToken->count() === 1 ? 'has' : 'have' }} no exam token for this result.
                                <a href="{{ $rt->url('tokens') }}" class="font-semibold underline">Generate tokens under Exam Tokens</a>, then come back.
                            </li>
                        @endif
                        @if ($missing->isNotEmpty())
                            <li>{{ $missing->count() }} {{ Str::plural('pupil', $missing->count()) }} {{ $missing->count() === 1 ? 'has' : 'have' }} no parent WhatsApp number on record: add it with <strong>Add contact</strong> above.</li>
                        @endif
                        @if ($count === 0)
                            <li>There are no pupils in this class.</li>
                        @endif
                    </ul>
                </div>
            @elseif ($automatic)
                <p class="mt-3 text-sm text-gray-700 dark:text-gray-200">Every message goes out automatically, at once. The sending history then shows each one as Pending, Sent, Delivered or Failed.</p>
            @else
                <p class="mt-3 text-sm text-gray-700 dark:text-gray-200">
                    From your school's WhatsApp: each parent's message opens already typed with their own child's details.
                    Press send, come back, and the next parent is ready. The sending history shows who has been sent.
                </p>
            @endif
        </form>

        {{-- One announcement to a broadcast list the school keeps in its own
             WhatsApp. The same words for every parent, so no token and no
             result: those only ever go to each parent on their own (above).
             See ResultBroadcastController::announcement() and contacts(). --}}
        @php
            $contactsUrl = $rt->url('contacts', $examination).($chosen === [] ? '' : '?'.http_build_query(['students' => $chosen]));
        @endphp
        <div
            class="{{ $card }}"
            data-broadcast-list
            x-data="{
                text: @js($announcement),
                copied: false,
                get link() { return 'https://wa.me/?text=' + encodeURIComponent(this.text) },
                async copy() {
                    try { await navigator.clipboard.writeText(this.text); this.copied = true; setTimeout(() => this.copied = false, 2500) } catch (e) {}
                },
            }"
        >
            <h2 class="flex items-center gap-2 font-bold text-gray-900 dark:text-white">
                <i class="fa-solid fa-bullhorn text-[#1ebe5b]" aria-hidden="true"></i>
                Or announce it on your WhatsApp broadcast list
            </h2>
            <small class="mt-1 block text-sm text-gray-700 dark:text-gray-300">
                One message, sent at once to every parent on a broadcast list you keep in your school's WhatsApp. It says the results are out and where to check them; it holds no token or result, because everyone on the list gets the same words.
            </small>

            <ol class="mt-4 space-y-4 text-sm text-gray-800 dark:text-gray-100">
                <li class="flex gap-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-gray-100 text-xs font-bold text-gray-700 dark:bg-gray-700 dark:text-gray-200">1</span>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">Save the parents to your phone</p>
                        <small class="block text-xs text-gray-600 dark:text-gray-300">On the phone with your school's WhatsApp: open the file, and its {{ $contactCount }} {{ Str::plural('number', $contactCount) }} are saved in one go. Only needed once, and again when new parents join.</small>
                        <a href="{{ $contactsUrl }}" @class(['btn mt-2 inline-flex items-center gap-2 rounded-[8px] border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-800 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-100 dark:hover:bg-gray-700', 'pointer-events-none opacity-50' => $contactCount === 0]) @if ($contactCount === 0) aria-disabled="true" @endif>
                            <i class="fa-solid fa-address-book" aria-hidden="true"></i> Save {{ $contactCount }} parent {{ Str::plural('contact', $contactCount) }}
                        </a>
                    </div>
                </li>
                <li class="flex gap-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-gray-100 text-xs font-bold text-gray-700 dark:bg-gray-700 dark:text-gray-200">2</span>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">Make the broadcast list in WhatsApp, once</p>
                        <small class="block text-xs text-gray-600 dark:text-gray-300">In WhatsApp: ⋮ (Android) or Chats › ••• (iPhone), then <strong>New broadcast</strong>. Add the parents you just saved and name the list <strong class="font-mono">{{ $broadcastName }}</strong>. A parent only gets broadcasts if they have your school's number saved too.</small>
                    </div>
                </li>
                <li class="flex gap-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#25D366] text-xs font-bold text-white">3</span>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">Send the announcement</p>
                        <label for="broadcast-announcement" class="sr-only">Announcement</label>
                        <textarea id="broadcast-announcement" x-model="text" rows="9" maxlength="2000" class="mt-2 w-full text-sm text-gray-900 dark:text-gray-100"></textarea>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <a :href="link" href="https://wa.me/?text={{ rawurlencode($announcement) }}" target="_blank" rel="noopener" class="btn inline-flex items-center gap-2 rounded-[8px] bg-[#25D366] px-4 py-2 text-sm font-semibold text-white hover:bg-[#1ebe5b]" data-open-whatsapp>
                                <i class="fa-brands fa-whatsapp text-base" aria-hidden="true"></i> Open WhatsApp
                            </a>
                            <button type="button" x-on:click="copy()" class="btn inline-flex items-center gap-2 rounded-[8px] border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-800 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-100 dark:hover:bg-gray-700">
                                <i class="fa-regular fa-copy" aria-hidden="true"></i>
                                <span x-text="copied ? 'Copied' : 'Copy message'">Copy message</span>
                            </button>
                        </div>
                        <small class="mt-2 block text-xs text-gray-600 dark:text-gray-300">WhatsApp opens with the message typed: pick <strong class="font-mono">{{ $broadcastName }}</strong> and press Send. If your list isn't offered (some iPhones), open the list in WhatsApp and paste the copied message.</small>
                    </div>
                </li>
            </ol>
        </div>
    </div>
</x-dynamic-component>
