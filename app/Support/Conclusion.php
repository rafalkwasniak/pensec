<?php

namespace App\Support;

/**
 * The sentences a document may use when there is nothing to list, and in place
 * of a tool's raw error. Kept in one place so the panel, the PDFs and the brief
 * cannot disagree about how much an empty table proves.
 */
class Conclusion
{
    /**
     * @param  array<string, mixed>  $facts  ReportFacts, or the summary stored from them
     */
    public static function nothingFound(array $facts, string $what = 'ustaleń wymagających działania'): string
    {
        return self::limited($facts)
            ? 'W sprawdzonym zakresie nie stwierdzono '.$what.'. Badanie było częściowe, więc nie jest to ocena całej sieci.'
            : 'Badanie nie wykazało '.$what.'.';
    }

    /** @param  array<string, mixed>  $facts */
    public static function limited(array $facts): bool
    {
        return ($facts['scan']['partial'] ?? false) || ($facts['gaps'] ?? []) !== [] || ($facts['exclusions'] ?? []) !== [];
    }

    /**
     * What a reader is told about a tool that broke. The raw text is an
     * exception message: it can carry paths, arguments and key names, and says
     * nothing about the network. It stays in the stored report.
     */
    public static function toolError(mixed $error): string
    {
        $text = is_array($error)
            ? implode(' ', array_filter([$error['status'] ?? null, $error['error'] ?? null, $error['reason'] ?? null], is_string(...)))
            : (is_string($error) ? $error : '');

        $why = match (true) {
            preg_match('/time[d ]?-?out|limit czasu|przekroczon/iu', $text) === 1 => 'przekroczono limit czasu',
            preg_match('/blocked|zablokowan/iu', $text) === 1 => 'test zablokowany przez zakres lub politykę badania',
            preg_match('/disconnected|unreachable|no route|refused/iu', $text) === 1 => 'brak połączenia z badanym urządzeniem',
            default => 'błąd narzędzia sondy',
        };

        $ip = is_array($error) ? ($error['ip'] ?? null) : null;

        return (is_string($ip) && $ip !== '' ? $ip.': ' : '').$why;
    }
}
