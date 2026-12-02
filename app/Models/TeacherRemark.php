<?php

namespace App\Models;

use App\Support\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * One comment in a Class Teacher's list of comments they have written before.
 * A School Admin, who can write the Class Teacher's comment from the Results
 * page, has a list of their own: an entry belongs to a staff member
 * (staff_id) or a School Admin (user_id). Methods take either as $owner.
 *
 * Every comment a teacher settles on for a pupil is remembered here; the
 * half-typed drafts the comment box autosaves along the way are forgotten
 * again, see replace(). One saved with the Save button is kept for good,
 * see keep().
 */
class TeacherRemark extends Model
{
    use HasUuidRouteKey;

    protected $fillable = ['school_id', 'staff_id', 'user_id', 'body', 'body_hash', 'kept', 'last_used_at'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'kept' => 'boolean'];
    }

    public static function normalise(string $body): string
    {
        return trim(preg_replace('/\s+/u', ' ', $body));
    }

    public static function hashOf(string $body): string
    {
        return hash('sha256', mb_strtolower(self::normalise($body)));
    }

    /**
     * A pupil's comment changed from $old to $new: remember the new one and,
     * if the old one is now on nobody's report card, forget it.
     *
     * The comment box saves a second after the teacher stops typing, so
     * "Abibat is a" can be saved on the way to "Abibat is a careful worker."
     * The draft is written over on that same pupil's report, so no card
     * carries it any longer, and it leaves the list. A comment that is still
     * on some card, this term's or an earlier one's, stays.
     */
    public static function replace(Staff|User $owner, ?string $old, ?string $new): ?self
    {
        $old = self::normalise((string) $old);
        $new = self::normalise((string) $new);

        $kept = null;

        if ($new !== '') {
            $kept = static::query()->firstOrNew([...self::ownedBy($owner), 'body_hash' => self::hashOf($new)]);
            $kept->fill(['school_id' => $owner->school_id, 'body' => $new, 'last_used_at' => now()])->save();
        }

        if ($old !== '' && self::hashOf($old) !== self::hashOf($new) && ! self::stillOnACard($owner, $old)) {
            // Never one the teacher saved on purpose.
            static::query()->where(self::ownedBy($owner))->where('body_hash', self::hashOf($old))->where('kept', false)->delete();
        }

        return $kept;
    }

    /**
     * The Save button: put a comment on the teacher's list for good. It stays
     * until they take it off, whether or not any card carries it.
     */
    public static function keep(Staff|User $owner, string $body): ?self
    {
        $body = self::normalise($body);

        if ($body === '') {
            return null;
        }

        $remark = static::query()->firstOrNew([...self::ownedBy($owner), 'body_hash' => self::hashOf($body)]);
        $remark->fill(['school_id' => $owner->school_id, 'body' => $body, 'kept' => true, 'last_used_at' => now()])->save();

        return $remark;
    }

    /**
     * Comments already on report cards of this teacher's classes, from before
     * the list existed, so it does not start empty.
     *
     * @param  Collection<int, string>  $classNames
     */
    public static function learnFromClasses(Staff|User $owner, Collection $classNames): void
    {
        if ($classNames->isEmpty()) {
            return;
        }

        $known = static::query()->where(self::ownedBy($owner))->pluck('body_hash')->flip();

        ExaminationReport::query()
            ->where('examination_reports.school_id', $owner->school_id)
            ->whereNotNull('teacher_remark')
            ->whereIn('examination_id', Examination::query()
                ->where('school_id', $owner->school_id)
                ->whereIn('class_name', $classNames)
                ->select('id'))
            ->latest('updated_at')
            ->limit(500)
            ->get(['teacher_remark', 'updated_at'])
            ->each(function (ExaminationReport $report) use ($owner, $known) {
                $body = self::normalise((string) $report->teacher_remark);
                $hash = self::hashOf($body);

                if ($body === '' || $known->has($hash)) {
                    return;
                }

                $known->put($hash, true);
                static::query()->create([
                    'school_id' => $owner->school_id,
                    ...self::ownedBy($owner),
                    'body' => $body,
                    'body_hash' => $hash,
                    'last_used_at' => $report->updated_at,
                ]);
            });
    }

    /**
     * @return Collection<int, array{uuid: string, body: string}>
     */
    public static function listFor(Staff|User $owner): Collection
    {
        return static::query()
            ->where(self::ownedBy($owner))
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get(['uuid', 'body'])
            ->map(fn (self $remark) => ['uuid' => $remark->uuid, 'body' => $remark->body])
            ->values();
    }

    /** Whether this entry is on $owner's own list. */
    public function belongsToOwner(Staff|User $owner): bool
    {
        return $owner instanceof Staff
            ? (int) $this->staff_id === (int) $owner->id
            : (int) $this->user_id === (int) $owner->id;
    }

    /**
     * The column and id an owner's list is kept under.
     *
     * @return array{staff_id: int}|array{user_id: int}
     */
    private static function ownedBy(Staff|User $owner): array
    {
        return $owner instanceof Staff ? ['staff_id' => $owner->id] : ['user_id' => $owner->id];
    }

    private static function stillOnACard(Staff|User $owner, string $body): bool
    {
        // Compared in PHP, after a cheap prefix filter, so "Good work." and
        // "good  work. " count as the same comment, as they do in the list.
        return ExaminationReport::query()
            ->where('school_id', $owner->school_id)
            ->where('teacher_remark', 'like', mb_substr($body, 0, 20).'%')
            ->pluck('teacher_remark')
            ->contains(fn ($remark) => self::hashOf((string) $remark) === self::hashOf($body));
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }
}
