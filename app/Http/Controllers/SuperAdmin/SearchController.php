<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        if (mb_strlen($query) < 2) {
            return response()->json(['schools' => [], 'users' => [], 'subscriptions' => []]);
        }

        // Each kind of result only for a team member allowed to open it: the
        // search box is on every page, permissions or not, and used to show
        // every school, every user's email address and every subscription.
        $user = $request->user();
        $like = '%'.addcslashes($query, '%_\\').'%';
        $empty = collect();

        $schools = ! $user->hasPermission('manage_schools') ? $empty : School::where('name', 'like', $like)
            ->limit(5)
            ->get()
            ->map(fn (School $school) => [
                'title' => $school->name,
                'subtitle' => $school->is_active ? 'Active' : 'Inactive',
                'url' => route('super-admin.schools.show', $school),
            ]);

        $users = ! $user->hasPermission('manage_users') ? $empty : User::where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like))
            ->limit(5)
            ->get()
            ->map(fn (User $found) => [
                'title' => $found->name,
                'subtitle' => $found->email,
                'url' => route('super-admin.users.index', ['search' => $found->email]),
            ]);

        $subscriptions = ! $user->hasPermission('manage_subscriptions') ? $empty : Subscription::with('school')
            ->where(fn ($q) => $q->where('reference', 'like', $like)
                ->orWhereHas('school', fn ($school) => $school->where('name', 'like', $like)))
            ->limit(5)
            ->get()
            ->map(fn (Subscription $subscription) => [
                'title' => $subscription->reference,
                // A school deleted since keeps its subscription row.
                'subtitle' => $subscription->school?->name ?? 'Deleted school',
                'url' => route('super-admin.subscriptions.show', $subscription),
            ]);

        return response()->json([
            'schools' => $schools,
            'users' => $users,
            'subscriptions' => $subscriptions,
        ]);
    }
}
