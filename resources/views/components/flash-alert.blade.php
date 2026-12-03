{{--
    A message the person must acknowledge: a small dialog that opens when the
    page loads, with OK to close it. For something they would otherwise miss
    in a banner, such as "this result has already been pushed". Shown when
    the request before set session('alert') to ['title' => ..., 'message' => ...].
--}}
@php $alert = session('alert'); @endphp
@if (is_array($alert) && ($alert['message'] ?? '') !== '')
    <div
        x-data="{ open: true }"
        x-show="open"
        x-transition.opacity.duration.150ms
        @keydown.escape.window="open = false"
        class="fixed inset-0 z-[70] flex items-center justify-center bg-black/40 p-4 print:hidden"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="flash-alert-title"
        aria-describedby="flash-alert-message"
    >
        <div @click.outside="open = false" class="w-full max-w-sm rounded-[14px] bg-white p-5 text-center shadow-2xl dark:bg-gray-800">
            <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-amber-100 dark:bg-amber-900/40">
                <i class="fa-solid fa-circle-info text-xl text-amber-600 dark:text-amber-300" aria-hidden="true"></i>
            </span>
            <h2 id="flash-alert-title" class="mt-3 text-base font-bold text-gray-900 dark:text-white">{{ $alert['title'] ?? 'Please note' }}</h2>
            <p id="flash-alert-message" class="mt-2 text-sm leading-relaxed text-gray-700 dark:text-gray-200">{{ $alert['message'] }}</p>
            <button type="button" x-ref="ok" x-init="$nextTick(() => $refs.ok.focus())" @click="open = false" class="btn mt-5 inline-flex w-full items-center justify-center rounded-[8px] bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white transition-colors duration-150 hover:bg-primary-700">
                OK
            </button>
        </div>
    </div>
@endif
