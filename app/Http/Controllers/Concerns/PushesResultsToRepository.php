<?php

namespace App\Http\Controllers\Concerns;

use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\Student;
use App\Services\IncompleteResultException;
use App\Services\ResultAlreadyPublishedException;
use App\Services\ResultRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The "Push to Repository" button, for whoever pressed it.
 *
 * A Class Teacher and a School Admin both publish results, from two different
 * pages on two different guards. What they are doing is the same thing, so it
 * is written once: the same completeness check, the same message when it is
 * refused, the same audit entry.
 *
 * Each controller still says WHO may press it, a teacher only for their own
 * class, an admin for any class in their school. That is the part that
 * genuinely differs, and it stays where it can be read next to the route.
 */
trait PushesResultsToRepository
{
    /**
     * Publish one pupil's card.
     */
    protected function pushResultToRepository(
        Request $request,
        Examination $examination,
        Student $student,
        Model $actor,
        string $actorName,
    ): JsonResponse|RedirectResponse {
        try {
            $record = app(ResultRepository::class)->publish($examination, $student, $actor, $actorName);
        } catch (IncompleteResultException $e) {
            return $this->refuse($request, $e->blockers);
        } catch (ResultAlreadyPublishedException $e) {
            return $this->alreadyPublished(
                $request,
                "{$student->fullName()}'s result has already been pushed to the Result Repository (on {$e->published->pushed_at->format('j M Y')}) and has not changed since. It cannot be pushed again unless a change is made to the result: a score, a comment or a rating.",
            );
        }

        AuditLog::record(
            'result.pushed_to_repository',
            "Pushed {$student->fullName()}'s {$examination->term->label()} result to the Result Repository.",
            $record,
            $actorName,
        );

        $message = $record->version > 1
            ? "{$student->fullName()}'s result was updated in the Result Repository."
            : "{$student->fullName()}'s result was pushed to the Result Repository.";

        return $this->done($request, $message, [
            'version' => $record->version,
            'pushed_at' => $record->pushed_at->format('M j, Y g:ia'),
        ]);
    }

    /**
     * Publish a whole class, and say plainly who was left behind.
     */
    protected function pushClassToRepository(
        Request $request,
        Examination $examination,
        Model $actor,
        string $actorName,
    ): JsonResponse|RedirectResponse {
        $outcome = app(ResultRepository::class)->publishClass($examination, $actor, $actorName);

        AuditLog::record(
            'result.class_pushed_to_repository',
            "Pushed {$outcome['published']} {$examination->class_name} result(s) to the Result Repository.",
            $examination,
            $actorName,
        );

        $unchanged = $outcome['unchanged'] ?? 0;

        // Every card already in the Repository exactly as it is: nothing to
        // push, and the person is told so in a way they cannot miss.
        if ($outcome['published'] === 0 && $outcome['skipped'] === [] && $unchanged > 0) {
            return $this->alreadyPublished(
                $request,
                "All {$unchanged} of {$examination->class_name}'s results have already been pushed to the Result Repository and none has changed since. They cannot be pushed again unless a change is made to a result: a score, a comment or a rating.",
            );
        }

        $message = match (true) {
            $outcome['published'] === 0 && $outcome['skipped'] === [] => 'No results were ready to publish.',
            $outcome['published'] === 0 => 'No results were pushed. '.count($outcome['skipped']).' were not ready and were left out.',
            $outcome['skipped'] === [] => "{$outcome['published']} result(s) pushed to the Result Repository.",
            default => "{$outcome['published']} result(s) pushed. "
                .count($outcome['skipped']).' were not ready and were left out.',
        };

        if ($unchanged > 0) {
            $message .= " {$unchanged} already pushed and unchanged since were left as they are.";
        }

        // Not JSON: the reasons go with the message, or a teacher is told
        // "28 were not ready" and left to guess why.
        if (! $request->wantsJson() && $outcome['skipped'] !== []) {
            return back()->with('status', $message)->with('push_skipped', [
                'class' => $examination->class_name,
                'none_pushed' => $outcome['published'] === 0,
                'reasons' => $outcome['skipped'],
            ]);
        }

        return $this->done($request, $message, [
            'published' => $outcome['published'],
            'unchanged' => $unchanged,

            // Named, with their own reason each. A count of what was skipped
            // is a number the school then has to go hunting through a register
            // to act on.
            'skipped' => $outcome['skipped'],
        ]);
    }

    /**
     * @param  list<string>  $blockers
     */
    private function refuse(Request $request, array $blockers): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'This result is not ready to publish.',
                'blockers' => $blockers,
            ], 422);
        }

        return back()->withErrors(['repository' => implode(' ', $blockers)]);
    }

    /**
     * Pushed already, and nothing has changed: shown as an alert the person
     * has to acknowledge (x-flash-alert), not a banner to scroll past.
     */
    private function alreadyPublished(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['message' => $message, 'already_published' => true], 409);
        }

        return back()->with('alert', ['title' => 'Already pushed', 'message' => $message]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function done(Request $request, string $message, array $extra = []): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['status' => $message, ...$extra]);
        }

        return back()->with('status', $message);
    }
}
