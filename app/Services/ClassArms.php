<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SchoolClass;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Class arms: one class split into JSS 1A, JSS 1B, JSS 1C, JSS 1D (or as many
 * as the school runs), from Creche to SS 3, Science, Commercial and Art alike.
 *
 * Each arm is a class in its own right, so everything that works for a class
 * works for an arm: its own students, class teacher, subject teachers,
 * subjects, score sheets, positions and report cards, attendance, timetable
 * and fees. Arms start as A, B, C, D; the school renames any of them to its
 * own names ("JSS 1 Gold", "JSS 1 Diamond") and the rename reaches every
 * record (App\Services\ClassRenamer).
 *
 * Splitting keeps everything the class already had: the class becomes arm A
 * (its students, teacher, subjects and scores go with it) and the new arms
 * start with the same subjects. Students are then moved to their arms from
 * the Students list (tick them, "Move to class").
 */
final class ClassArms
{
    public const MAX_ARMS = 12;

    /**
     * The full name of an arm: a letter or number joins a class that ends in
     * a number ("JSS 1" + "A" = "JSS 1A"), anything else follows a space
     * ("Creche A", "SS 1 Science A", "JSS 1 Gold").
     */
    public static function nameFor(string $base, string $arm): string
    {
        $base = trim($base);
        $arm = trim($arm);

        return preg_match('/^[A-Za-z0-9]$/', $arm) && preg_match('/\d$/', $base)
            ? $base.strtoupper($arm)
            : $base.' '.(mb_strlen($arm) === 1 ? mb_strtoupper($arm) : $arm);
    }

    /** A, B, C, ... the default names of the first $count arms. */
    public static function defaultLabels(int $count): array
    {
        return array_map(fn ($i) => chr(ord('A') + $i), range(0, max(1, min($count, self::MAX_ARMS)) - 1));
    }

    /**
     * Split a class into $count arms. The class itself becomes the first.
     *
     * @return list<SchoolClass> the arms, first to last
     */
    public static function split(SchoolClass $class, int $count): array
    {
        if ($class->arm_of !== null) {
            throw new InvalidArgumentException("{$class->name} is already an arm of {$class->arm_of}.");
        }

        if ($count < 2 || $count > self::MAX_ARMS) {
            throw new InvalidArgumentException('A class can have from 2 to '.self::MAX_ARMS.' arms.');
        }

        $school = $class->school;
        $base = $class->name;
        $labels = self::defaultLabels($count);
        $names = array_map(fn ($label) => self::nameFor($base, $label), $labels);

        foreach ($names as $name) {
            if (ClassRenamer::nameInUse($school, $name, $base)) {
                throw new InvalidArgumentException("There is already a class called {$name}.");
            }
        }

        return DB::transaction(function () use ($class, $school, $base, $labels, $names) {
            // The class becomes arm A, and everything it had goes with it.
            ClassRenamer::rename($school, $base, $names[0]);
            $class->refresh()->update(['arm_of' => $base, 'arm' => $labels[0]]);

            $arms = [$class];

            foreach (array_slice($labels, 1, null, true) as $i => $label) {
                $arms[] = self::create($class, $label, $names[$i]);
            }

            AuditLog::record('academics.class_split', sprintf('Split %s into %d arms: %s.', $base, count($arms), implode(', ', $names)), $school);

            return $arms;
        });
    }

    /** One more arm for a class that already has arms: the next letter. */
    public static function add(SchoolClass $arm): SchoolClass
    {
        $base = $arm->arm_of ?? throw new InvalidArgumentException("{$arm->name} has no arms yet.");
        $school = $arm->school;
        $siblings = $school->schoolClasses()->where('arm_of', $base)->get();

        if ($siblings->count() >= self::MAX_ARMS) {
            throw new InvalidArgumentException("{$base} already has ".self::MAX_ARMS.' arms.');
        }

        $label = collect(self::defaultLabels(self::MAX_ARMS))
            ->first(fn ($label) => ! $siblings->contains(fn ($s) => strcasecmp($s->arm, $label) === 0)
                && ! ClassRenamer::nameInUse($school, self::nameFor($base, $label)));

        if ($label === null) {
            throw new InvalidArgumentException("No free arm name is left for {$base}.");
        }

        $source = $siblings->sortBy('sort_order')->first() ?? $arm;
        $new = self::create($source, $label, self::nameFor($base, $label));

        AuditLog::record('academics.arm_added', "Added {$new->name}.", $school);

        return $new;
    }

    /** Give an arm the school's own name for it ("Gold" makes "JSS 1 Gold"). */
    public static function rename(SchoolClass $arm, string $label): SchoolClass
    {
        $base = $arm->arm_of ?? throw new InvalidArgumentException("{$arm->name} is not an arm.");
        $label = trim($label);
        $name = self::nameFor($base, $label);

        if ($name === $arm->name) {
            return $arm;
        }

        if (ClassRenamer::nameInUse($arm->school, $name, $arm->name)) {
            throw new InvalidArgumentException("There is already a class called {$name}.");
        }

        DB::transaction(function () use ($arm, $label, $name) {
            ClassRenamer::rename($arm->school, $arm->name, $name);
            $arm->refresh()->update(['arm' => $label]);
        });

        return $arm->refresh();
    }

    /** A new arm beside $source: same level, department and subjects. */
    private static function create(SchoolClass $source, string $label, string $name): SchoolClass
    {
        $class = SchoolClass::query()->create([
            'school_id' => $source->school_id,
            'academic_level_id' => $source->academic_level_id,
            'name' => $name,
            'arm_of' => $source->arm_of ?? $source->name,
            'arm' => $label,
            'stream' => $source->stream,
            'sort_order' => $source->sort_order,
        ]);

        // The same subjects the class already offers, the school's own
        // choices included, then any default still missing.
        $subjects = DB::table('subject_offerings')
            ->where('school_id', $source->school_id)
            ->where('class_name', $source->name)
            ->get(['subject_id', 'is_default']);

        $now = now();
        DB::table('subject_offerings')->insertOrIgnore($subjects->map(fn ($offering) => [
            'school_id' => $source->school_id,
            'class_name' => $name,
            'subject_id' => $offering->subject_id,
            'is_default' => $offering->is_default,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all());

        DefaultClassSubjects::ensureForClass($class);

        return $class;
    }
}
