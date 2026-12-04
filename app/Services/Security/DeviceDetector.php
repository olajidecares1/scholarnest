<?php

namespace App\Services\Security;

use Illuminate\Http\Request;

/**
 * What a visitor is using: phone, tablet or computer; Android, iPhone,
 * Windows; the browser; and for Android the brand and model.
 *
 * Read from the browser's own description of itself (User-Agent) and, for
 * Chrome-based browsers, the model it shares once asked (Sec-CH-UA-Model,
 * requested by SecurityHeaders through Accept-CH: Chrome stopped putting the
 * model in its description in 2023, and sends "K" there instead).
 *
 * What cannot be known: which iPhone. Apple has every iPhone call itself
 * "iPhone", whatever model, so that is all that is ever shown.
 *
 * Samsung's model codes name the model exactly (SM-A546B is a Galaxy A54);
 * other brands' codes are shown as given, with the series where the code
 * reliably says it (Tecno's first letter).
 */
class DeviceDetector
{
    /** Samsung model codes, by their first four characters after "SM-". */
    private const SAMSUNG = [
        // A series
        'A022' => 'Galaxy A02', 'A025' => 'Galaxy A02s', 'A032' => 'Galaxy A03 Core', 'A035' => 'Galaxy A03', 'A037' => 'Galaxy A03s',
        'A045' => 'Galaxy A04', 'A047' => 'Galaxy A04s', 'A042' => 'Galaxy A04e', 'A055' => 'Galaxy A05', 'A057' => 'Galaxy A05s',
        'A065' => 'Galaxy A06', 'A105' => 'Galaxy A10', 'A107' => 'Galaxy A10s', 'A115' => 'Galaxy A11', 'A125' => 'Galaxy A12',
        'A127' => 'Galaxy A12', 'A135' => 'Galaxy A13', 'A137' => 'Galaxy A13', 'A136' => 'Galaxy A13 5G', 'A145' => 'Galaxy A14',
        'A146' => 'Galaxy A14 5G', 'A155' => 'Galaxy A15', 'A156' => 'Galaxy A15 5G', 'A165' => 'Galaxy A16', 'A166' => 'Galaxy A16 5G',
        'A205' => 'Galaxy A20', 'A207' => 'Galaxy A20s', 'A215' => 'Galaxy A21', 'A217' => 'Galaxy A21s', 'A225' => 'Galaxy A22',
        'A226' => 'Galaxy A22 5G', 'A235' => 'Galaxy A23', 'A236' => 'Galaxy A23 5G', 'A245' => 'Galaxy A24', 'A256' => 'Galaxy A25 5G',
        'A266' => 'Galaxy A26 5G', 'A305' => 'Galaxy A30', 'A307' => 'Galaxy A30s', 'A315' => 'Galaxy A31', 'A325' => 'Galaxy A32',
        'A326' => 'Galaxy A32 5G', 'A336' => 'Galaxy A33 5G', 'A346' => 'Galaxy A34 5G', 'A356' => 'Galaxy A35 5G', 'A366' => 'Galaxy A36 5G',
        'A505' => 'Galaxy A50', 'A507' => 'Galaxy A50s', 'A515' => 'Galaxy A51', 'A516' => 'Galaxy A51 5G', 'A525' => 'Galaxy A52',
        'A526' => 'Galaxy A52 5G', 'A528' => 'Galaxy A52s 5G', 'A536' => 'Galaxy A53 5G', 'A546' => 'Galaxy A54 5G', 'A556' => 'Galaxy A55 5G',
        'A566' => 'Galaxy A56 5G', 'A705' => 'Galaxy A70', 'A715' => 'Galaxy A71', 'A725' => 'Galaxy A72', 'A736' => 'Galaxy A73 5G',
        // S series
        'G960' => 'Galaxy S9', 'G965' => 'Galaxy S9+', 'G970' => 'Galaxy S10e', 'G973' => 'Galaxy S10', 'G975' => 'Galaxy S10+',
        'G977' => 'Galaxy S10 5G', 'G980' => 'Galaxy S20', 'G981' => 'Galaxy S20 5G', 'G985' => 'Galaxy S20+', 'G986' => 'Galaxy S20+ 5G',
        'G988' => 'Galaxy S20 Ultra', 'G780' => 'Galaxy S20 FE', 'G781' => 'Galaxy S20 FE 5G', 'G990' => 'Galaxy S21 FE', 'G991' => 'Galaxy S21',
        'G996' => 'Galaxy S21+', 'G998' => 'Galaxy S21 Ultra', 'S901' => 'Galaxy S22', 'S906' => 'Galaxy S22+', 'S908' => 'Galaxy S22 Ultra',
        'S911' => 'Galaxy S23', 'S916' => 'Galaxy S23+', 'S918' => 'Galaxy S23 Ultra', 'S711' => 'Galaxy S23 FE', 'S921' => 'Galaxy S24',
        'S926' => 'Galaxy S24+', 'S928' => 'Galaxy S24 Ultra', 'S721' => 'Galaxy S24 FE', 'S931' => 'Galaxy S25', 'S936' => 'Galaxy S25+',
        'S938' => 'Galaxy S25 Ultra', 'S937' => 'Galaxy S25 Edge',
        // Note, Z, M
        'N960' => 'Galaxy Note9', 'N970' => 'Galaxy Note10', 'N975' => 'Galaxy Note10+', 'N770' => 'Galaxy Note10 Lite', 'N980' => 'Galaxy Note20',
        'N981' => 'Galaxy Note20 5G', 'N985' => 'Galaxy Note20 Ultra', 'N986' => 'Galaxy Note20 Ultra 5G',
        'F700' => 'Galaxy Z Flip', 'F711' => 'Galaxy Z Flip3', 'F721' => 'Galaxy Z Flip4', 'F731' => 'Galaxy Z Flip5', 'F741' => 'Galaxy Z Flip6',
        'F916' => 'Galaxy Z Fold2', 'F926' => 'Galaxy Z Fold3', 'F936' => 'Galaxy Z Fold4', 'F946' => 'Galaxy Z Fold5', 'F956' => 'Galaxy Z Fold6',
        'M115' => 'Galaxy M11', 'M127' => 'Galaxy M12', 'M135' => 'Galaxy M13', 'M145' => 'Galaxy M14', 'M215' => 'Galaxy M21',
        'M315' => 'Galaxy M31', 'M325' => 'Galaxy M32', 'M336' => 'Galaxy M33', 'M346' => 'Galaxy M34', 'M515' => 'Galaxy M51',
    ];

    /** Tecno's series, by the model code's first letter. */
    private const TECNO = ['K' => 'Spark', 'C' => 'Camon', 'L' => 'Pova', 'B' => 'Pop', 'A' => 'Phantom'];

    /**
     * @return array{type: string, os: ?string, browser: ?string, brand: ?string, model: ?string, code: ?string, label: string}
     */
    public static function from(Request $request): array
    {
        $agent = (string) $request->userAgent();
        $hintModel = trim((string) $request->header('Sec-CH-UA-Model'), "\" \t");
        $hintVersion = trim((string) $request->header('Sec-CH-UA-Platform-Version'), "\" \t");

        if ($agent === '') {
            return self::result('unknown', null, null, null, null, null, 'No device details sent');
        }

        if (preg_match('/bot|crawl|spider|slurp|curl|wget|python|httpclient|go-http|java\/|libwww|postman|insomnia|axios|node-fetch|scrapy|headless/i', $agent)) {
            preg_match('/^[\w.\-]+(?:\/[\w.\-]+)?/', $agent, $tool);

            return self::result('bot', null, null, null, null, null, 'Script or bot ('.mb_substr($tool[0] ?? $agent, 0, 40).')');
        }

        $browser = self::browser($agent);

        // Apple: the model is never sent.
        if (preg_match('/\((iPhone|iPad|iPod)[^)]*?OS (\d+)[_.](\d+)/', $agent, $apple)) {
            $kind = $apple[1];
            $os = "iOS {$apple[2]}.{$apple[3]}";

            return self::result($kind === 'iPad' ? 'tablet' : 'phone', $os, $browser, 'Apple', $kind, null, "{$kind} · {$os} · {$browser} (Apple hides which model)");
        }

        if (preg_match('/Android\s*([\d.]+)?/i', $agent, $android)) {
            // The model in the description, unless Chrome's placeholder "K".
            preg_match('/Android[^;)]*;\s*(?:[a-z]{2}[-_][a-z]{2};\s*)?([^;)]+?)(?:\s+Build\/|\s*\))/i', $agent, $described);

            // With the placeholder, Chrome also says "Android 10" whatever the
            // version, so only the shared version is believed.
            $reduced = strtoupper(trim($described[1] ?? '')) === 'K';
            $version = $hintVersion !== '' ? (int) $hintVersion : ($reduced ? null : ($android[1] ?? null));
            $os = 'Android'.($version ? ' '.self::short((string) $version) : '');
            $code = $hintModel !== '' ? $hintModel : trim($described[1] ?? '');
            $code = in_array(strtolower($code), ['k', 'mobile', 'wv', ''], true) ? null : $code;

            [$brand, $model] = $code ? self::identify($code) : [null, null];
            $type = stripos($agent, 'Mobile') !== false || $hintModel !== '' ? 'phone' : 'tablet';

            // The code beside the name only where the name is not the code
            // already: "Samsung Galaxy A54 5G (SM-A546B)", "Infinix X6831".
            $bare = $code && $brand ? trim((string) preg_replace('/^'.preg_quote(strtok($brand, ' '), '/').'\s*/i', '', $code)) : $code;
            $showCode = $code && $model && ! str_contains($model, (string) $bare);

            $name = match (true) {
                $model !== null && $brand !== null => "{$brand} {$model}".($showCode ? " ({$code})" : ''),
                $brand !== null => "{$brand} {$code}",
                $code !== null => $code,
                default => 'Android '.$type.' (model not shared)',
            };

            return self::result($type, $os, $browser, $brand, $model, $code, "{$name} · {$os} · {$browser}");
        }

        $os = match (true) {
            str_contains($agent, 'Windows NT 10') => $hintVersion !== '' && (int) $hintVersion >= 13 ? 'Windows 11' : 'Windows 10/11',
            str_contains($agent, 'Windows') => 'Windows (older)',
            str_contains($agent, 'CrOS') => 'ChromeOS',
            str_contains($agent, 'Mac OS X') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return self::result('computer', $os, $browser, null, null, null, ($os ? "Computer · {$os}" : 'Computer').' · '.$browser);
    }

    /**
     * The brand from a model code, and the model's name where the code says
     * it exactly (Samsung) or its series (Tecno).
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function identify(string $code): array
    {
        $code = trim($code);

        if (preg_match('/^SM-([A-Z]\d{3})/i', $code, $samsung)) {
            $name = self::SAMSUNG[strtoupper($samsung[1])] ?? null;
            $series = match (strtoupper($samsung[1][0])) {
                'A' => 'Galaxy A series', 'S', 'G' => 'Galaxy S series', 'N' => 'Galaxy Note', 'F' => 'Galaxy Z',
                'M' => 'Galaxy M series', 'T', 'X', 'P' => 'Galaxy Tab', default => 'Galaxy',
            };

            return ['Samsung', $name ?? $series];
        }

        if (preg_match('/^TECNO\s+([A-Z])/i', $code, $tecno)) {
            $series = self::TECNO[strtoupper($tecno[1])] ?? null;

            return ['Tecno', $series ? "{$series} ".trim(substr($code, 6)) : trim(substr($code, 6))];
        }

        return match (true) {
            (bool) preg_match('/^Infinix/i', $code) => ['Infinix', trim(preg_replace('/^Infinix\s*/i', '', $code))],
            (bool) preg_match('/^itel/i', $code) => ['itel', trim(preg_replace('/^itel\s*/i', '', $code))],
            (bool) preg_match('/^(Redmi|POCO|Mi\s|Xiaomi)/i', $code) => ['Xiaomi', trim(preg_replace('/^Xiaomi\s*/i', '', $code))],
            (bool) preg_match('/^\d{4,5}[A-Z0-9]{3,6}$/', $code) => ['Xiaomi', $code],
            (bool) preg_match('/^Pixel/i', $code) => ['Google', $code],
            (bool) preg_match('/^RMX\d/i', $code) => ['realme', $code],
            (bool) preg_match('/^CPH\d/i', $code) => ['OPPO or OnePlus', $code],
            (bool) preg_match('/^(ONEPLUS|[A-Z]{2}\d{4}$)/i', $code) => ['OnePlus', $code],
            (bool) preg_match('/^vivo|^V\d{4}/i', $code) => ['vivo', trim(preg_replace('/^vivo\s*/i', '', $code))],
            (bool) preg_match('/^(moto|motorola|XT\d{4})/i', $code) => ['Motorola', trim(preg_replace('/^motorola\s*/i', '', $code))],
            (bool) preg_match('/^Nokia/i', $code) => ['Nokia', trim(preg_replace('/^Nokia\s*/i', '', $code))],
            (bool) preg_match('/^(HUAWEI|HONOR|[A-Z]{3}-[A-Z]{1,2}\d{1,2})/i', $code) => [stripos($code, 'HONOR') === 0 ? 'Honor' : 'Huawei', $code],
            default => [null, null],
        };
    }

    private static function browser(string $agent): string
    {
        return match (true) {
            str_contains($agent, 'FBAN') || str_contains($agent, 'FBAV') => 'Facebook app',
            str_contains($agent, 'Instagram') => 'Instagram app',
            str_contains($agent, 'WhatsApp') => 'WhatsApp',
            str_contains($agent, 'PHX/') => 'Phoenix',
            str_contains($agent, 'Opera Mini') || str_contains($agent, 'OPiOS') => 'Opera Mini',
            str_contains($agent, 'OPR/') || str_contains($agent, 'OPT/') => 'Opera',
            str_contains($agent, 'Edg') => 'Edge',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'UCBrowser') => 'UC Browser',
            str_contains($agent, 'MiuiBrowser') => 'Mi Browser',
            str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'FxiOS') || str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'another browser',
        };
    }

    private static function short(string $version): string
    {
        $parts = explode('.', $version);

        return ($parts[1] ?? '0') === '0' ? $parts[0] : $parts[0].'.'.$parts[1];
    }

    private static function result(string $type, ?string $os, ?string $browser, ?string $brand, ?string $model, ?string $code, string $label): array
    {
        return compact('type', 'os', 'browser', 'brand', 'model', 'code') + ['label' => mb_substr($label, 0, 160)];
    }
}
