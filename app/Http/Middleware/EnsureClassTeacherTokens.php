<?php

namespace App\Http\Middleware;

use App\Models\School;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exam tokens in the staff portal: only when the School Admin has allowed
 * class teachers to manage them (Exam Tokens > Class teachers), only for a
 * class teacher, and only on an active subscription, as for the School
 * Admin's own Exam Tokens.
 */
class EnsureClassTeacherTokens
{
    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user('staff');

        // Read fresh: turned off a moment ago means off now.
        $school = $staff ? School::query()->find($staff->school_id) : null;

        abort_unless($school !== null && $staff->classesAsClassTeacher()->isNotEmpty(), 403, 'Only a class teacher can manage exam tokens, for their own class.');
        abort_unless($school->hasActiveSubscription(), 403, 'Exam tokens need an active subscription.');

        // Not switched on yet: the page says so, and what to ask the School
        // Admin, so a class teacher looking for it is never left guessing.
        // Nothing else is reachable until it is.
        if (! $school->class_teacher_tokens) {
            abort_unless($request->routeIs('staff.tokens.index'), 403, 'Your School Admin has not allowed class teachers to manage exam tokens.');

            return response()->view('staff.tokens.off', ['school' => $school]);
        }

        return $next($request);
    }
}
