<?php
declare(strict_types=1);

namespace Cup\Controllers;

use Cup\{ApiException, Db, Http, Validator as V};

final class PrestazioneController
{
    public static function elenco(array $p): void
    {
        $branca = $_GET['branca'] ?? null;
        if ($branca !== null && $branca !== '') {
            Http::json(Db::all('SELECT * FROM prestazione WHERE branca LIKE ? ORDER BY codice', ["%$branca%"]));
        }
        Http::json(Db::all('SELECT * FROM prestazione ORDER BY codice'));
    }

    public static function leggi(array $p): void
    {
        $pr = self::trova(V::codicePrestazione($p['codice'], 'codice'));
        $pr['medici'] = Db::all(
            'SELECT m.* FROM medico m
             JOIN abilitazione a ON a.id_medico = m.id_medico
             WHERE a.codice_prestazione = ? ORDER BY m.cognome', [$pr['codice']]);
        Http::json($pr);
    }

    public static function crea(array $p): void
    {
        $in = Http::body();
        $codice = V::codicePrestazione((string) ($in['codice'] ?? ''), 'codice');
        Db::exec('INSERT INTO prestazione (codice, descrizione, branca, durata_min, ticket_eur) VALUES (?,?,?,?,?)', [
            $codice,
            V::testo($in, 'descrizione', 150),
            V::testo($in, 'branca', 80),
            V::intero($in, 'durata_min', 5, 180),          // vincolo 3: tra 5 e 180 minuti
            V::decimale($in, 'ticket_eur', 0.0),           // vincolo 3: mai negativo (0 = esente)
        ]);
        Http::json(self::trova($codice), 201);
    }

    public static function elimina(array $p): void
    {
        $codice = V::codicePrestazione($p['codice'], 'codice');
        self::trova($codice);
        Db::exec('DELETE FROM prestazione WHERE codice = ?', [$codice]);    // RESTRICT se ha prenotazioni
        Http::vuoto();
    }

    public static function trova(string $codice): array
    {
        return Db::one('SELECT * FROM prestazione WHERE codice = ?', [$codice])
            ?? throw new ApiException(404, 'Prestazione non trovata');
    }
}
