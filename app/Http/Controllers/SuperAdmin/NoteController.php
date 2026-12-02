<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AdminNote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Notes: a team member's own place to save information. Private: a note is
 * only ever listed, changed or deleted by the member who wrote it; anybody
 * else asking for it is told it does not exist.
 */
class NoteController extends Controller
{
    public function index(Request $request): View
    {
        return view('super-admin.notes.index', [
            'notes' => AdminNote::query()->ownedBy($request->user())->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);

        AdminNote::create([...$validated, 'user_id' => $request->user()->id]);

        return redirect()->route('super-admin.notes.index')->with('status', 'Note saved.');
    }

    public function update(Request $request, AdminNote $note): RedirectResponse
    {
        $this->authorizeOwner($request, $note);

        $note->update($this->validated($request));

        return redirect()->route('super-admin.notes.index')->with('status', 'Note updated.');
    }

    public function togglePin(Request $request, AdminNote $note): RedirectResponse
    {
        $this->authorizeOwner($request, $note);

        // Pinning is not an edit: the note keeps its place among the others.
        $note->timestamps = false;
        $note->update(['is_pinned' => ! $note->is_pinned]);

        return redirect()->route('super-admin.notes.index')->with('status', $note->is_pinned ? 'Note pinned to the top.' : 'Note unpinned.');
    }

    public function destroy(Request $request, AdminNote $note): RedirectResponse
    {
        $this->authorizeOwner($request, $note);

        $note->delete();

        return redirect()->route('super-admin.notes.index')->with('status', 'Note deleted.');
    }

    /** @return array{title: ?string, body: string} */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:'.AdminNote::MAX_TITLE],
            'body' => ['required', 'string', 'max:'.AdminNote::MAX_BODY],
        ], [
            'body.required' => 'Write something to save.',
        ]);

        return [
            'title' => trim((string) ($validated['title'] ?? '')) ?: null,
            'body' => rtrim($validated['body']),
        ];
    }

    private function authorizeOwner(Request $request, AdminNote $note): void
    {
        abort_unless((int) $note->user_id === (int) $request->user()->id, 404);
    }
}
