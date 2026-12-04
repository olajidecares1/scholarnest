{{--
    "Install app", in the top bar of every signed-in portal.

    Hidden until resources/js/pwa.js decides: never shown inside the installed
    app itself, and turned into "Installed" where the app is known to be on
    this device already, in which case pressing it says so instead of offering
    the install again. What pressing it does on each kind of phone is there.


    `compact`: just the icon on a phone, for a top bar that is already full.
--}}
@props(['compact' => false])

<button
    type="button"
    data-pwa-install
    hidden
    @class([
        'pwa-install-button inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full border border-blue-200 bg-blue-50 text-xs font-semibold text-blue-700 transition-colors hover:bg-blue-100 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-300 dark:hover:bg-blue-900 print:hidden',
        'w-9 justify-center sm:w-auto sm:px-3' => $compact,
        'px-3' => ! $compact,
    ])
>
    <i data-pwa-install-icon class="fa-solid fa-download text-[13px]" aria-hidden="true"></i>
    <span data-pwa-install-label @class(['hidden sm:inline' => $compact])>Install</span>
</button>
