<?php
declare(strict_types=1);

namespace Cup\Controllers;

use Cup\{ApiException, Db, Http, Validator as V};

final class PazienteController
{
    public static function elenco(array $p): void
    {
        $cognome = $_GET['cognome'] ?? null;
        if ($cognome !== null && $cognome !== '') {
            Http::json(Db::all('SELECT * FROM paziente WHERE cognome LIKE ? ORDER BY cognome, nome', ["%$cognome%"]));
        }
        Http::json(Db::all('SELECT * FROM paziente ORDER BY cognome, nome'));
    }

    public static function leggi(array $p): void
    {
        Http::json(self::trova(V::codiceFiscale($p['cf'], 'cf')));
    }

    public static function crea(array $p): void
    {
        $in = Http::body();
        $cf = V::codiceFiscale((string) ($in['codice_fiscale'] ?? ''));
        $dati = [
            $cf,
            V::testo($in, 'cognome', 50),
            V::testo($in, 'nome', 50),
            self::dataNascita($in),
            V::scelta($in, 'sesso', ['M', 'F']),
            V::testo($in, 'telefono', 20),               // obbligatorio
            V::email($in, 'email', false),               // facoltativa
        ];
        Db::exec('INSERT INTO paziente (codice_fiscale, cognome, nome, data_nascita, sesso, telefono, email)
                  VALUES (?,?,?,?,?,?,?)', $dati);
        Http::json(self::trova($cf), 201);
    }

    public static function modifica(array $p): void
    {
        $cf = V::codiceFiscale($p['cf'], 'cf');
        self::trova($cf);
        $in = Http::body();
        $set = [];
        if (array_key_exists('cognome', $in))      { $set['cognome']      = V::testo($in, 'cognome', 50); }
        if (array_key_exists('nome', $in))         { $set['nome']         = V::testo($in, 'nome', 50); }
        if (array_key_exists('data_nascita', $in)) { $set['data_nascita'] = self::dataNascita($in); }
        if (array_key_exists('sesso', $in))        { $set['sesso']        = V::scelta($in, 'sesso', ['M', 'F']); }
        if (array_key_exists('telefono', $in))     { $set['telefono']     = V::testo($in, 'telefono', 20); }
        if (array_key_exists('email', $in))        { $set['email']        = V::email($in, 'email', false); } // null = cancella
        if (!$set) {
            throw new ApiException(422, 'Nessun campo da aggiornare');
        }
        $colonne = implode(', ', array_map(fn($c) => "$c = ?", array_keys($set)));
        Db::exec("UPDATE paziente SET $colonne WHERE codice_fiscale = ?", [...array_values($set), $cf]);
        Http::json(self::trova($cf));
    }

    public static function elimina(array $p): void
    {
        $cf = V::codiceFiscale($p['cf'], 'cf');
        self::trova($cf);
        Db::exec('DELETE FROM paziente WHERE codice_fiscale = ?', [$cf]);   // RESTRICT se ha prenotazioni
        Http::vuoto();
    }

    public static function prenotazioni(array $p): void
    {
        $cf = V::codiceFiscale($p['cf'], 'cf');
        self::trova($cf);
        $sql  = PrenotazioneController::SELECT . ' WHERE p.codice_fiscale = ?';
        $args = [$cf];
        $stato = V::scelta($_GET, 'stato', PrenotazioneController::STATI, false);
        if ($stato !== null) { $sql .= ' AND p.stato = ?'; $args[] = $stato; }
        Http::json(Db::all($sql . ' ORDER BY p.data_visita, p.ora_visita', $args));
    }

    public static function trova(string $cf): array
    {
        return Db::one('SELECT * FROM paziente WHERE codice_fiscale = ?', [$cf])
            ?? throw new ApiException(404, 'Paziente non trovato');
    }

    private static function dataNascita(array $in): string
    {
        $d = V::data($in, 'data_nascita');
        if ($d > date('Y-m-d')) {
            throw new ApiException(422, "Campo 'data_nascita' non valido: non può essere nel futuro");
        }
        return $d;
    }
}
