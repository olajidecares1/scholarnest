<x-super-admin-layout page-title="Notes" page-subtitle="Your private notes. Only you can see them.">
    @php
        // Searched on the page: the notes are encrypted in the database.
        $searchable = $notes->map(fn ($note) => mb_strtolower(($note->title ?? '').' '.$note->body));
    @endphp
    <div class="mx-auto max-w-6xl space-y-6" x-data="{ q: '', matches(text) { return text.includes(this.q.trim().toLowerCase()); } }">
        @if (session('status'))
            <div class="rounded-[10px] bg-green-50 p-4 text-sm font-medium text-green-700 dark:bg-green-900/30 dark:text-green-400" role="status">
                {{ session('status') }}
            </div>
        @endif

        {{-- A new note. --}}
        <form method="POST" action="{{ route('super-admin.notes.store') }}" class="rounded-[10px] border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800 sm:p-5" x-data="{ body: @js(old('body', '')) }">
            @csrf
            <div class="flex items-center gap-2">
                <i class="fa-solid fa-note-sticky text-primary-600 dark:text-primary-300" aria-hidden="true"></i>
                <h2 class="text-sm font-bold text-gray-900 dark:text-white">New note</h2>
                <small class="ml-auto flex items-center gap-1 text-xs text-gray-600 dark:text-gray-300">
                    <i class="fa-solid fa-lock text-[10px]" aria-hidden="true"></i>
                    Private and encrypted
                </small>
            </div>

            <label for="note-title" class="sr-only">Title</label>
            <input id="note-title" type="text" name="title" value="{{ old('title') }}" maxlength="{{ \App\Models\AdminNote::MAX_TITLE }}" placeholder="Title (optional)" class="mt-3 w-full text-sm font-semibold">

            <label for="note-body" class="sr-only">Note</label>
            <textarea id="note-body" name="body" x-model="body" rows="4" maxlength="{{ \App\Models\AdminNote::MAX_BODY }}" required placeholder="Write anything you want to keep: a contact, a reference number, a reminder…" class="mt-2 w-full resize-y text-sm leading-relaxed"></textarea>
            @if (! old('_note'))
                @error('body')
                    <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            @endif

            <div class="mt-3 flex items-center justify-between gap-3">
                <small class="text-xs tabular-nums text-gray-600 dark:text-gray-300" x-text="body.length.toLocaleString() + ' / {{ number_format(\App\Models\AdminNote::MAX_BODY) }}'"></small>
                <button type="submit" class="btn inline-flex items-center gap-2 rounded-[8px] bg-primary-600 px-4 py-2 text-sm font-semibold text-white transition-colors duration-200 hover:bg-primary-700 disabled:opacity-50" :disabled="body.trim() === ''">
                    <i class="fa-solid fa-floppy-disk btn-icon" aria-hidden="true"></i>
                    Save note
                </button>
            </div>
        </form>

        @if ($notes->isEmpty())
            <div class="rounded-[10px] border border-dashed border-gray-300 bg-white px-6 py-12 text-center dark:border-gray-700 dark:bg-gray-800">
                <i class="fa-regular fa-note-sticky text-3xl text-gray-400" aria-hidden="true"></i>
                <p class="mt-3 text-sm font-semibold text-gray-900 dark:text-white">No notes yet</p>
                <small class="mt-1 block text-sm text-gray-600 dark:text-gray-300">Anything you save above stays here, for you only.</small>
            </div>
        @else
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-gray-900 dark:text-white">
                    Your notes <span class="font-medium text-gray-600 dark:text-gray-300">({{ $notes->count() }})</span>
                </h2>
                <label class="relative w-full sm:w-72">
                    <span class="sr-only">Search your notes</span>
                    <i class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3 top-1/2 z-10 -translate-y-1/2 text-[13px] text-gray-500" aria-hidden="true"></i>
                    <input type="search" x-model="q" placeholder="Search your notes" autocomplete="off" class="w-full pl-9 text-sm">
                </label>
            </div>

            <div class="grid grid-cols-1 items-start gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($notes as $note)
                    <article
                        x-show="matches(@js($searchable[$loop->index]))"
                        x-data="{ editing: {{ $errors->any() && old('_note') === $note->uuid ? 'true' : 'false' }}, expanded: false, copied: false }"
                        @class([
                            'flex flex-col rounded-[10px] border bg-white p-4 shadow-sm dark:bg-gray-800',
                            'border-amber-300 ring-1 ring-amber-200 dark:border-amber-700 dark:ring-amber-800' => $note->is_pinned,
                            'border-gray-200 dark:border-gray-700' => ! $note->is_pinned,
                        ])
                    >
                        {{-- Reading. --}}
                        <div x-show="! editing" class="flex flex-1 flex-col">
                            <div class="flex items-start gap-2">
                                @if ($note->is_pinned)
                                    <i class="fa-solid fa-thumbtack mt-0.5 text-[12px] text-amber-500" aria-label="Pinned"></i>
                                @endif
                                <h3 class="min-w-0 flex-1 break-words text-sm font-bold text-gray-900 dark:text-white">{{ $note->title ?? 'Untitled note' }}</h3>
                            </div>

                            <p class="mt-2 whitespace-pre-line break-words text-sm leading-relaxed text-gray-800 dark:text-gray-200" :class="expanded ? '' : 'line-clamp-6'" x-ref="body">{{ $note->body }}</p>
                            @if (mb_strlen($note->body) > 300 || substr_count($note->body, "\n") > 5)
                                <button type="button" @click="expanded = ! expanded" class="mt-1 self-start text-xs font-semibold text-primary-600 hover:underline dark:text-primary-300" x-text="expanded ? 'Show less' : 'Show more'"></button>
                            @endif

                            <div class="mt-4 flex items-center justify-between gap-2 border-t border-gray-100 pt-3 dark:border-gray-700">
                                <small class="text-xs text-gray-600 dark:text-gray-300" title="{{ $note->updated_at->format('j M Y, g:i a') }}">
                                    {{ $note->created_at->eq($note->updated_at) ? 'Saved' : 'Edited' }} {{ $note->updated_at->diffForHumans() }}
                                </small>
                                <div class="icon-btn-group">
                                    <button type="button" class="icon-btn icon-btn--neutral icon-btn--sm" :data-tooltip="copied ? 'Copied' : 'Copy text'" aria-label="Copy note text"
                                            @click="navigator.clipboard?.writeText($refs.body.innerText).then(() => { copied = true; setTimeout(() => copied = false, 1500) })">
                                        <i class="fa-solid" :class="copied ? 'fa-check' : 'fa-copy'" aria-hidden="true"></i>
                                    </button>
                                    <form method="POST" action="{{ route('super-admin.notes.pin', $note) }}">
                                        @csrf
                                        <button type="submit" class="icon-btn icon-btn--neutral icon-btn--sm" data-tooltip="{{ $note->is_pinned ? 'Unpin' : 'Pin to top' }}" aria-label="{{ $note->is_pinned ? 'Unpin note' : 'Pin note to top' }}">
                                            <i class="fa-solid fa-thumbtack {{ $note->is_pinned ? 'text-amber-500' : '' }}" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                    <button type="button" @click="editing = true; $nextTick(() => $refs.editBody.focus())" class="icon-btn icon-btn--edit icon-btn--sm" data-tooltip="Edit" aria-label="Edit note">
                                        <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                    </button>
                                    <form method="POST" action="{{ route('super-admin.notes.destroy', $note) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Delete '.($note->title ?? 'this note').'? This cannot be undone.') }});">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="icon-btn icon-btn--delete icon-btn--sm" data-tooltip="Delete" aria-label="Delete note">
                                            <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        {{-- Editing. --}}
                        <form x-show="editing" x-cloak method="POST" action="{{ route('super-admin.notes.update', $note) }}" class="space-y-2">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="_note" value="{{ $note->uuid }}">
                            <label class="sr-only" for="title-{{ $note->uuid }}">Title</label>
                            <input id="title-{{ $note->uuid }}" type="text" name="title" value="{{ old('_note') === $note->uuid ? old('title') : $note->title }}" maxlength="{{ \App\Models\AdminNote::MAX_TITLE }}" placeholder="Title (optional)" class="w-full text-sm font-semibold">
                            <label class="sr-only" for="body-{{ $note->uuid }}">Note</label>
                            <textarea id="body-{{ $note->uuid }}" name="body" x-ref="editBody" rows="7" maxlength="{{ \App\Models\AdminNote::MAX_BODY }}" required class="w-full resize-y text-sm leading-relaxed">{{ old('_note') === $note->uuid ? old('body') : $note->body }}</textarea>
                            @if (old('_note') === $note->uuid)
                                @error('body')
                                    <p class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                                @enderror
                            @endif
                            <div class="flex justify-end gap-2">
                                <button type="button" @click="editing = false" class="btn rounded-[8px] border border-gray-300 px-3 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">Cancel</button>
                                <button type="submit" class="btn inline-flex items-center gap-1.5 rounded-[8px] bg-primary-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-primary-700">
                                    <i class="fa-solid fa-floppy-disk btn-icon" aria-hidden="true"></i>
                                    Save
                                </button>
                            </div>
                        </form>
                    </article>
                @endforeach
            </div>

            <p x-show="q.trim() !== '' && ! @js($searchable->values()).some((text) => matches(text))" x-cloak class="py-8 text-center text-sm text-gray-600 dark:text-gray-300">
                No note matches "<span x-text="q.trim()"></span>".
            </p>
        @endif
    </div>
</x-super-admin-layout>
