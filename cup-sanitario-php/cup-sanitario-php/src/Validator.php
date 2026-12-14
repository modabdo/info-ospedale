<?php
declare(strict_types=1);

namespace Cup;

/**
 * Validazione dei dati in ingresso (corpo JSON o parametri di query).
 * Ogni funzione restituisce il valore normalizzato oppure lancia ApiException 422.
 * Se $obbl è false e il campo manca (o è vuoto) restituisce null.
 */
final class Validator
{
    private static function presente(array $in, string $k): bool
    {
        return array_key_exists($k, $in) && $in[$k] !== null && $in[$k] !== '';
    }

    private static function manca(string $k, bool $obbl)
    {
        if ($obbl) {
            throw new ApiException(422, "Campo obbligatorio mancante: $k");
        }
        return null;
    }

    private static function errore(string $k, string $msg): never
    {
        throw new ApiException(422, "Campo '$k' non valido: $msg");
    }

    public static function testo(array $in, string $k, int $max, bool $obbl = true): ?string
    {
        if (!self::presente($in, $k)) { return self::manca($k, $obbl); }
        if (!is_string($in[$k]))      { self::errore($k, 'deve essere una stringa'); }
        $v = trim($in[$k]);
        if ($v === '' || mb_strlen($v) > $max) { self::errore($k, "da 1 a $max caratteri"); }
        return $v;
    }

    public static function intero(array $in, string $k, int $min, int $max, bool $obbl = true): ?int
    {
        if (!self::presente($in, $k)) { return self::manca($k, $obbl); }
        $v = $in[$k];
        if (is_string($v) && preg_match('/^-?\d+$/', $v)) { $v = (int) $v; }
        if (!is_int($v))              { self::errore($k, 'deve essere un numero intero'); }
        if ($v < $min || $v > $max)   { self::errore($k, "deve essere tra $min e $max"); }
        return $v;
    }

    public static function decimale(array $in, string $k, float $min, bool $obbl = true): ?float
    {
        if (!self::presente($in, $k)) { return self::manca($k, $obbl); }
        $v = $in[$k];
        if (is_bool($v) || !is_numeric($v)) { self::errore($k, 'deve essere un numero'); }
        $v = round((float) $v, 2);
        if ($v < $min) { self::errore($k, "non può essere inferiore a $min"); }
        return $v;
    }

    public static function scelta(array $in, string $k, array $valori, bool $obbl = true): ?string
    {
        if (!self::presente($in, $k)) { return self::manca($k, $obbl); }
        $v = is_string($in[$k]) ? strtoupper(trim($in[$k])) : '';
        // confronto non sensibile alle maiuscole, restituisce la forma canonica
        foreach ($valori as $ok) {
            if (strtoupper($ok) === $v) { return $ok; }
        }
        self::errore($k, 'valori ammessi: ' . implode(', ', $valori));
    }

    public static function data(array $in, string $k, bool $obbl = true): ?string
    {
        if (!self::presente($in, $k)) { return self::manca($k, $obbl); }
        $v = $in[$k];
        if (!is_string($v) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            self::errore($k, 'formato richiesto AAAA-MM-GG');
        }
        return $v;
    }

    public static function ora(array $in, string $k, bool $obbl = true): ?string
    {
        if (!self::presente($in, $k)) { return self::manca($k, $obbl); }
        $v = $in[$k];
        if (!is_string($v) || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:([0-5]\d))?$/', $v, $m)) {
            self::errore($k, 'formato richiesto HH:MM');
        }
        return sprintf('%s:%s:%s', $m[1], $m[2], $m[4] ?? '00');
    }

    public static function email(array $in, string $k, bool $obbl = true): ?string
    {
        if (!self::presente($in, $k)) { return self::manca($k, $obbl); }
        $v = is_string($in[$k]) ? trim($in[$k]) : '';
        if (mb_strlen($v) > 100 || !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            self::errore($k, 'indirizzo e-mail non valido');
        }
        return strtolower($v);
    }

    public static function codiceFiscale(string $v, string $k = 'codice_fiscale'): string
    {
        $v = strtoupper(trim($v));
        if (!preg_match('/^[A-Z0-9]{16}$/', $v)) {
            self::errore($k, 'deve contenere esattamente 16 caratteri alfanumerici');
        }
        return $v;
    }

    public static function codicePrestazione(string $v, string $k = 'codice_prestazione'): string
    {
        $v = strtoupper(trim($v));
        if (!preg_match('/^[A-Z0-9]{1,10}$/', $v)) {
            self::errore($k, 'codice alfanumerico di massimo 10 caratteri');
        }
        return $v;
    }
}
