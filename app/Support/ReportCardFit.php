<?php

namespace App\Support;

/**
 * How tight a report card must be drawn to stay on one A4 page.
 *
 * The marks table has six densities (0 roomiest, 5 tightest). Each card
 * starts at the density its subject count has always had, so a card that
 * already fitted looks exactly as before. Only when what else is on it (a
 * crest, a long school name, long remarks, the Affective Domain and
 * Psychomotor Skill ratings) would push the signatures onto a second page
 * does it step tighter: a denser marks table first, then "squeeze", which
 * takes the room from the rest of the card (gaps, padding, photo, crest,
 * signature space) rather than shrinking the marks to nothing.
 *
 * The figures are the printed card's measured heights in points, from
 * dompdf, with a margin to spare; tests/Feature/Results/ReportCardFitTest.php
 * checks the downloaded card stays on one page across the combinations.
 */
final class ReportCardFit
{
    /** Usable height on the page, the footer bar included, less a margin. */
    private const BUDGET = 800.0;

    /** Per density: [height of the card around the marks, height per subject row]. */
    private const DENSITIES = [
        [563.5, 16.8],
        [560.5, 14.7],
        [559.0, 12.2],
        [553.0, 9.7],
        [561.0, 7.7],
        [558.0, 7.0],
    ];

    private const RATINGS = 100.0;

    /** What each squeeze level takes off the rest of the card. */
    private const SQUEEZE_SAVES = [0.0, 71.0, 125.0];

    private const REMARK_LINE = 8.3;

    private const NAME_LINE = 20.0;

    /** The density a subject count has always had. */
    public static function densityFor(int $subjects): int
    {
        return match (true) {
            $subjects <= 10 => 0,
            $subjects <= 14 => 1,
            $subjects <= 18 => 2,
            $subjects <= 22 => 3,
            $subjects <= 26 => 4,
            default => 5,
        };
    }

    /**
     * @return array{density: int, squeeze: int}
     */
    public static function for(
        int $subjects,
        bool $hasLogo,
        bool $hasRatings,
        ?string $schoolName = null,
        ?string $teacherRemark = null,
        ?string $principalRemark = null,
    ): array {
        $start = self::densityFor($subjects);

        // Roomiest first: today's density, then denser, keeping the two
        // smallest type sizes for after the squeeze.
        $tries = [[$start, 0]];

        foreach (range($start, 5) as $density) {
            if ($density > $start && $density <= 3) {
                $tries[] = [$density, 0];
            }
        }

        foreach ([1, 2] as $squeeze) {
            foreach (range($start, 5) as $density) {
                $tries[] = [$density, $squeeze];
            }
        }

        foreach ($tries as [$density, $squeeze]) {
            if (self::height($subjects, $density, $squeeze, $hasLogo, $hasRatings, $schoolName, $teacherRemark, $principalRemark) <= self::BUDGET) {
                return ['density' => $density, 'squeeze' => $squeeze];
            }
        }

        return ['density' => 5, 'squeeze' => 2];
    }

    public static function height(
        int $subjects,
        int $density,
        int $squeeze,
        bool $hasLogo,
        bool $hasRatings,
        ?string $schoolName,
        ?string $teacherRemark,
        ?string $principalRemark,
    ): float {
        [$around, $row] = self::DENSITIES[$density];

        // The letterhead: the crest or the school's name, whichever is taller.
        // The name wraps sooner beside a crest.
        // Squeeze 2 sets the name smaller: more to a line, shorter lines.
        $perLine = ($hasLogo ? 15 : 26) * ($squeeze >= 2 ? 1.4 : 1);
        $nameLines = max(1, (int) ceil(mb_strlen(trim((string) $schoolName)) / $perLine));
        $nameLine = $squeeze >= 2 ? self::NAME_LINE * 0.7 : self::NAME_LINE;
        $letterhead = max($hasLogo ? ($squeeze >= 1 ? 22.0 : 40.0) : 0.0, ($nameLines - 1) * $nameLine);

        $remarkLines = self::extraLines($teacherRemark) + self::extraLines($principalRemark);

        return $around + $subjects * $row
            + $letterhead
            + $remarkLines * self::REMARK_LINE
            + ($hasRatings ? self::RATINGS : 0.0)
            - self::SQUEEZE_SAVES[$squeeze];
    }

    /** Lines a remark takes beyond its first, at about 100 characters a line. */
    private static function extraLines(?string $remark): int
    {
        return max(0, (int) ceil(mb_strlen(trim((string) $remark)) / 100) - 1);
    }
}
