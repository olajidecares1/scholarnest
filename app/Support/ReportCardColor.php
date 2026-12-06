<?php

namespace App\Support;

use App\Models\School;

/**
 * The colour of a school's report cards, and the shades drawn from it.
 *
 * A School Admin types it however they think of it: a hex code (#7b1e3a or
 * #73a), rgb(123, 30, 58), rgba(123, 30, 58, 0.9), or a colour name
 * (maroon, navy, dark green). It is kept as #rrggbb. A see-through rgba()
 * colour is laid over white paper and kept as the solid colour that prints,
 * because a report card is printed and photocopied.
 *
 * The colour fills the bars (Academic Report Card, Academic Performance, the
 * table headings, the foot) and draws the table lines. Shades keep it
 * readable whatever the school picks:
 *
 * - onMain: the writing ON the colour: white on a dark colour, near-black on
 *   a light one (yellow, light blue), so a bar never goes blank.
 * - ink: the colour as writing on white paper (the school's name, labels),
 *   darkened just enough to read (4.5:1) when the colour itself is too light.
 * - line / lineStrong: the table lines, a light tint of it, so the marks stay
 *   easy to read. Grey, as before, when the school has not chosen a colour.
 */
final class ReportCardColor
{
    /** The standard navy, when a school has chosen nothing. */
    public const DEFAULT = '#111a35';

    /** The gold of the thin stripe and the motto along the foot. */
    public const ACCENT = '#c8a34a';

    public function __construct(
        public readonly string $main,
        public readonly string $onMain,
        public readonly string $ink,
        public readonly string $line,
        public readonly string $lineStrong,
        public readonly string $lineDark,
        public readonly string $accentOnMain,
        public readonly bool $chosen,
    ) {}

    public static function for(School $school): self
    {
        $chosen = self::parse($school->report_card_color);

        return self::from($chosen ?? self::parse($school->website?->brand_secondary_color) ?? self::DEFAULT, $chosen !== null);
    }

    public static function from(string $hex, bool $chosen = true): self
    {
        $main = self::parse($hex) ?? self::DEFAULT;
        $light = self::contrast($main, '#ffffff') < 4.5;
        $ink = $light ? self::darkenToContrast($main) : $main;

        return new self(
            main: $main,
            onMain: $light ? '#111827' : '#ffffff',
            ink: $ink,
            line: $chosen ? self::mix($ink, '#ffffff', 0.3) : '#e5e7eb',
            lineStrong: $chosen ? self::mix($ink, '#ffffff', 0.5) : '#d1d5db',
            lineDark: $chosen ? self::mix($ink, '#ffffff', 0.65) : '#9ca3af',
            accentOnMain: $light ? '#111827' : self::ACCENT,
            chosen: $chosen,
        );
    }

    /**
     * #rrggbb for anything a person might type as a colour, or null when it
     * is not one.
     */
    public static function parse(?string $input): ?string
    {
        $value = strtolower(trim((string) $input));

        if ($value === '') {
            return null;
        }

        $name = preg_replace('/[\s_-]+/', '', $value);

        if (isset(self::NAMES[$name])) {
            return self::NAMES[$name];
        }

        if (preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $value, $m)) {
            $hex = $m[1];

            if (strlen($hex) <= 4) {
                $hex = implode('', array_map(fn ($c) => $c.$c, str_split($hex)));
            }

            $rgb = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
            $alpha = strlen($hex) === 8 ? hexdec(substr($hex, 6, 2)) / 255 : 1.0;

            return self::solid($rgb, $alpha);
        }

        if (preg_match('/^rgba?\(\s*(\d{1,3}(?:\.\d+)?)\s*[,\s]\s*(\d{1,3}(?:\.\d+)?)\s*[,\s]\s*(\d{1,3}(?:\.\d+)?)\s*(?:[,\/]\s*(\d*\.?\d+)(%)?\s*)?\)$/', $value, $m)) {
            $rgb = [(float) $m[1], (float) $m[2], (float) $m[3]];

            if (max($rgb) > 255) {
                return null;
            }

            $alpha = isset($m[4]) && $m[4] !== '' ? (float) $m[4] / (($m[5] ?? '') === '%' ? 100 : 1) : 1.0;

            if ($alpha > 1) {
                return null;
            }

            return self::solid($rgb, $alpha);
        }

        return null;
    }

    /** A colour, see-through by $alpha, as it prints on white paper. */
    private static function solid(array $rgb, float $alpha): ?string
    {
        if ($alpha <= 0) {
            return null;
        }

        return sprintf('#%02x%02x%02x', ...array_map(
            fn ($channel) => (int) round($channel * $alpha + 255 * (1 - $alpha)),
            $rgb,
        ));
    }

    /** $a mixed with $b, $weight of $a. */
    public static function mix(string $a, string $b, float $weight): string
    {
        $ca = self::rgb($a);
        $cb = self::rgb($b);

        return sprintf('#%02x%02x%02x', ...array_map(
            fn ($i) => (int) round($ca[$i] * $weight + $cb[$i] * (1 - $weight)),
            [0, 1, 2],
        ));
    }

    /** WCAG contrast ratio between two colours, 1 to 21. */
    public static function contrast(string $a, string $b): float
    {
        [$la, $lb] = [self::luminance($a), self::luminance($b)];

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function darkenToContrast(string $hex): string
    {
        for ($weight = 0.95; $weight > 0; $weight -= 0.05) {
            $darker = self::mix($hex, '#000000', $weight);

            if (self::contrast($darker, '#ffffff') >= 4.5) {
                return $darker;
            }
        }

        return '#111827';
    }

    private static function luminance(string $hex): float
    {
        $channels = array_map(function ($channel) {
            $c = $channel / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** The 148 colour names every browser knows, so "maroon" means what it means everywhere. */
    private const NAMES = [
        'aliceblue' => '#f0f8ff',
        'antiquewhite' => '#faebd7',
        'aqua' => '#00ffff',
        'aquamarine' => '#7fffd4',
        'azure' => '#f0ffff',
        'beige' => '#f5f5dc',
        'bisque' => '#ffe4c4',
        'black' => '#000000',
        'blanchedalmond' => '#ffebcd',
        'blue' => '#0000ff',
        'blueviolet' => '#8a2be2',
        'brown' => '#a52a2a',
        'burlywood' => '#deb887',
        'cadetblue' => '#5f9ea0',
        'chartreuse' => '#7fff00',
        'chocolate' => '#d2691e',
        'coral' => '#ff7f50',
        'cornflowerblue' => '#6495ed',
        'cornsilk' => '#fff8dc',
        'crimson' => '#dc143c',
        'cyan' => '#00ffff',
        'darkblue' => '#00008b',
        'darkcyan' => '#008b8b',
        'darkgoldenrod' => '#b8860b',
        'darkgray' => '#a9a9a9',
        'darkgreen' => '#006400',
        'darkgrey' => '#a9a9a9',
        'darkkhaki' => '#bdb76b',
        'darkmagenta' => '#8b008b',
        'darkolivegreen' => '#556b2f',
        'darkorange' => '#ff8c00',
        'darkorchid' => '#9932cc',
        'darkred' => '#8b0000',
        'darksalmon' => '#e9967a',
        'darkseagreen' => '#8fbc8f',
        'darkslateblue' => '#483d8b',
        'darkslategray' => '#2f4f4f',
        'darkslategrey' => '#2f4f4f',
        'darkturquoise' => '#00ced1',
        'darkviolet' => '#9400d3',
        'deeppink' => '#ff1493',
        'deepskyblue' => '#00bfff',
        'dimgray' => '#696969',
        'dimgrey' => '#696969',
        'dodgerblue' => '#1e90ff',
        'firebrick' => '#b22222',
        'floralwhite' => '#fffaf0',
        'forestgreen' => '#228b22',
        'fuchsia' => '#ff00ff',
        'gainsboro' => '#dcdcdc',
        'ghostwhite' => '#f8f8ff',
        'gold' => '#ffd700',
        'goldenrod' => '#daa520',
        'gray' => '#808080',
        'green' => '#008000',
        'greenyellow' => '#adff2f',
        'grey' => '#808080',
        'honeydew' => '#f0fff0',
        'hotpink' => '#ff69b4',
        'indianred' => '#cd5c5c',
        'indigo' => '#4b0082',
        'ivory' => '#fffff0',
        'khaki' => '#f0e68c',
        'lavender' => '#e6e6fa',
        'lavenderblush' => '#fff0f5',
        'lawngreen' => '#7cfc00',
        'lemonchiffon' => '#fffacd',
        'lightblue' => '#add8e6',
        'lightcoral' => '#f08080',
        'lightcyan' => '#e0ffff',
        'lightgoldenrodyellow' => '#fafad2',
        'lightgray' => '#d3d3d3',
        'lightgreen' => '#90ee90',
        'lightgrey' => '#d3d3d3',
        'lightpink' => '#ffb6c1',
        'lightsalmon' => '#ffa07a',
        'lightseagreen' => '#20b2aa',
        'lightskyblue' => '#87cefa',
        'lightslategray' => '#778899',
        'lightslategrey' => '#778899',
        'lightsteelblue' => '#b0c4de',
        'lightyellow' => '#ffffe0',
        'lime' => '#00ff00',
        'limegreen' => '#32cd32',
        'linen' => '#faf0e6',
        'magenta' => '#ff00ff',
        'maroon' => '#800000',
        'mediumaquamarine' => '#66cdaa',
        'mediumblue' => '#0000cd',
        'mediumorchid' => '#ba55d3',
        'mediumpurple' => '#9370db',
        'mediumseagreen' => '#3cb371',
        'mediumslateblue' => '#7b68ee',
        'mediumspringgreen' => '#00fa9a',
        'mediumturquoise' => '#48d1cc',
        'mediumvioletred' => '#c71585',
        'midnightblue' => '#191970',
        'mintcream' => '#f5fffa',
        'mistyrose' => '#ffe4e1',
        'moccasin' => '#ffe4b5',
        'navajowhite' => '#ffdead',
        'navy' => '#000080',
        'oldlace' => '#fdf5e6',
        'olive' => '#808000',
        'olivedrab' => '#6b8e23',
        'orange' => '#ffa500',
        'orangered' => '#ff4500',
        'orchid' => '#da70d6',
        'palegoldenrod' => '#eee8aa',
        'palegreen' => '#98fb98',
        'paleturquoise' => '#afeeee',
        'palevioletred' => '#db7093',
        'papayawhip' => '#ffefd5',
        'peachpuff' => '#ffdab9',
        'peru' => '#cd853f',
        'pink' => '#ffc0cb',
        'plum' => '#dda0dd',
        'powderblue' => '#b0e0e6',
        'purple' => '#800080',
        'rebeccapurple' => '#663399',
        'red' => '#ff0000',
        'rosybrown' => '#bc8f8f',
        'royalblue' => '#4169e1',
        'saddlebrown' => '#8b4513',
        'salmon' => '#fa8072',
        'sandybrown' => '#f4a460',
        'seagreen' => '#2e8b57',
        'seashell' => '#fff5ee',
        'sienna' => '#a0522d',
        'silver' => '#c0c0c0',
        'skyblue' => '#87ceeb',
        'slateblue' => '#6a5acd',
        'slategray' => '#708090',
        'slategrey' => '#708090',
        'snow' => '#fffafa',
        'springgreen' => '#00ff7f',
        'steelblue' => '#4682b4',
        'tan' => '#d2b48c',
        'teal' => '#008080',
        'thistle' => '#d8bfd8',
        'tomato' => '#ff6347',
        'turquoise' => '#40e0d0',
        'violet' => '#ee82ee',
        'wheat' => '#f5deb3',
        'white' => '#ffffff',
        'whitesmoke' => '#f5f5f5',
        'yellow' => '#ffff00',
        'yellowgreen' => '#9acd32',
    ];
}
