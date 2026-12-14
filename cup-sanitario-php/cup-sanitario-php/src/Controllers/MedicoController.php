<?php
declare(strict_types=1);

namespace Cup\Controllers;

use Cup\{ApiException, Db, Http, Validator as V};

final class MedicoController
{
    public static function elenco(array $p): void
    {
        $spec = $_GET['specializzazione'] ?? null;
        if ($spec !== null && $spec !== '') {
            Http::json(Db::all('SELECT * FROM medico WHERE specializzazione LIKE ? ORDER BY cognome', ["%$spec%"]));
        }
        Http::json(Db::all('SELECT * FROM medico ORDER BY cognome, nome'));
    }

    public static function leggi(array $p): void
    {
        $m = self::trova(self::id($p));
        $m['prestazioni'] = Db::all(
            'SELECT pr.* FROM prestazione pr
             JOIN abilitazione a ON a.codice_prestazione = pr.codice
             WHERE a.id_medico = ? ORDER BY pr.codice', [$m['id_medico']]);
        Http::json($m);
    }

    public static function crea(array $p): void
    {
        $in = Http::body();
        $id = V::intero($in, 'id_medico', 1, 4294967295);
        Db::exec('INSERT INTO medico (id_medico, cognome, nome, specializzazione, email) VALUES (?,?,?,?,?)', [
            $id,
            V::testo($in, 'cognome', 50),
            V::testo($in, 'nome', 50),
            V::testo($in, 'specializzazione', 80),
            V::email($in, 'email'),
        ]);
        Http::json(self::trova($id), 201);
    }

    public static function elimina(array $p): void
    {
        $id = self::id($p);
        self::trova($id);
        Db::exec('DELETE FROM medico WHERE id_medico = ?', [$id]);          // RESTRICT se ha prenotazioni
        Http::vuoto();
    }

    /** Agenda giornaliera: GET /medici/{id}/agenda?giorno=AAAA-MM-GG */
    public static function agenda(array $p): void
    {
        $id = self::id($p);
        self::trova($id);
        $giorno = V::data($_GET, 'giorno');
        Http::json(Db::all(
            PrenotazioneController::SELECT .
            " WHERE p.id_medico = ? AND p.data_visita = ? AND p.stato <> 'Annullata' ORDER BY p.ora_visita",
            [$id, $giorno]));
    }

    /** PUT /medici/{id}/prestazioni/{codice}: abilita il medico (operazione idempotente). */
    public static function abilita(array $p): void
    {
        $id = self::id($p);
        $codice = V::codicePrestazione($p['codice'], 'codice');
        self::trova($id);
        PrestazioneController::trova($codice);
        Db::exec('INSERT IGNORE INTO abilitazione (id_medico, codice_prestazione) VALUES (?,?)', [$id, $codice]);
        Http::json(['id_medico' => $id, 'codice_prestazione' => $codice], 201);
    }

    public static function disabilita(array $p): void
    {
        $id = self::id($p);
        $codice = V::codicePrestazione($p['codice'], 'codice');
        if (Db::exec('DELETE FROM abilitazione WHERE id_medico = ? AND codice_prestazione = ?', [$id, $codice]) === 0) {
            throw new ApiException(404, 'Abilitazione non trovata');
        }
        Http::vuoto();
    }

    public static function trova(int $id): array
    {
        return Db::one('SELECT * FROM medico WHERE id_medico = ?', [$id])
            ?? throw new ApiException(404, 'Medico non trovato');
    }

    private static function id(array $p): int
    {
        return V::intero(['id' => $p['id']], 'id', 1, 4294967295);
    }
}
