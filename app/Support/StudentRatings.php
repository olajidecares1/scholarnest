<?php

namespace App\Support;

use App\Models\ExaminationReport;

/**
 * The Affective Domain and Psychomotor Skill ratings on a report card: each
 * item rated 5 (Excellent) to 1 (Poor) by the class teacher, per pupil, per
 * term. Optional: a pupil with none rated has no ratings table on their card.
 *
 * Kept on the pupil's examination report (examination_reports.ratings) as
 * {"attentiveness": 5, "handwriting": 4, ...}: only the items rated.
 */
final class StudentRatings
{
    public const AFFECTIVE = [
        'attentiveness' => 'Attentiveness',
        'honesty' => 'Honesty',
        'neatness' => 'Neatness',
        'politeness' => 'Politeness',
        'punctuality' => 'Punctuality / Assembly',
        'self_control' => 'Self Control / Calmness',
        'obedience' => 'Obedience',
        'reliability' => 'Reliability',
        'responsibility' => 'Sense of Responsibility',
        'relationship' => 'Relationship with Others',
    ];

    public const PSYCHOMOTOR = [
        'handling_tools' => 'Handling of Tools',
        'drawing_painting' => 'Drawing / Painting',
        'handwriting' => 'Handwriting',
        'public_speaking' => 'Public Speaking',
        'speech_fluency' => 'Speech Fluency',
        'sports_games' => 'Sports & Games',
    ];

    /** The scale, best first, as the card's columns run. */
    public const SCALE = [
        5 => 'Excellent',
        4 => 'Very Good',
        3 => 'Good',
        2 => 'Fair',
        1 => 'Poor',
    ];

    /**
     * Both groups, for a card or a form.
     *
     * @return array<string, array<string, string>>
     */
    public static function groups(): array
    {
        return [
            'Affective Domain' => self::AFFECTIVE,
            'Psychomotor Skill' => self::PSYCHOMOTOR,
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return [...array_keys(self::AFFECTIVE), ...array_keys(self::PSYCHOMOTOR)];
    }

    /**
     * Only known items, each 1 to 5; anything else dropped.
     *
     * @param  array<string, mixed>|null  $ratings
     * @return array<string, int>
     */
    public static function clean(?array $ratings): array
    {
        $clean = [];

        foreach (self::keys() as $key) {
            $value = $ratings[$key] ?? null;

            if (is_numeric($value) && (int) $value >= 1 && (int) $value <= 5) {
                $clean[$key] = (int) $value;
            }
        }

        return $clean;
    }

    /** Whether a card should carry the ratings: at least one item rated. */
    public static function any(?array $ratings): bool
    {
        return self::clean($ratings) !== [];
    }

    public static function count(?array $ratings): int
    {
        return count(self::clean($ratings));
    }

    /**
     * A teacher's taps on one pupil's report: only the items sent change, null
     * clears one, unknown items are ignored. Returns what the pupil now has.
     *
     * @param  array<string, int|null>  $changes
     * @return array<string, int>
     */
    public static function apply(ExaminationReport $report, array $changes): array
    {
        $ratings = $report->ratings ?? [];

        foreach ($changes as $key => $value) {
            if (! in_array($key, self::keys(), true)) {
                continue;
            }

            if ($value === null) {
                unset($ratings[$key]);
            } else {
                $ratings[$key] = (int) $value;
            }
        }

        $ratings = self::clean($ratings);
        $report->update(['ratings' => $ratings === [] ? null : $ratings]);

        return $ratings;
    }

    /** The validation rules for a save, shared by every page that rates. */
    public static function rules(): array
    {
        return [
            'ratings' => ['required', 'array'],
            'ratings.*' => ['nullable', 'integer', 'between:1,5'],
        ];
    }
}
