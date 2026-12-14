<?php
declare(strict_types=1);

namespace Cup\Controllers;

use Cup\{ApiException, Db, Http, Validator as V};

final class PrenotazioneController
{
    public const PRIORITA = ['U', 'B', 'D', 'P'];
    public const STATI    = ['Prenotata', 'Eseguita', 'Annullata'];

    /** Query di base con i dati di paziente, prestazione e medico già uniti. */
    public const SELECT = "
        SELECT p.numero, p.data_registrazione, p.data_visita, p.ora_visita, p.priorita, p.stato, p.ambulatorio,
               p.codice_fiscale, CONCAT(pa.cognome, ' ', pa.nome) AS paziente,
               p.codice_prestazione, pr.descrizione AS prestazione, pr.ticket_eur,
               p.id_medico, CONCAT(m.cognome, ' ', m.nome) AS medico
        FROM prenotazione p
        JOIN paziente    pa ON pa.codice_fiscale = p.codice_fiscale
        JOIN prestazione pr ON pr.codice = p.codice_prestazione
        JOIN medico      m  ON m.id_medico = p.id_medico";

    public static function elenco(array $p): void
    {
        $cond = []; $args = [];
        if (($v = V::scelta($_GET, 'stato', self::STATI, false)) !== null)       { $cond[] = 'p.stato = ?';        $args[] = $v; }
        if (($v = V::scelta($_GET, 'priorita', self::PRIORITA, false)) !== null) { $cond[] = 'p.priorita = ?';     $args[] = $v; }
        if (($v = V::data($_GET, 'dal', false)) !== null)                        { $cond[] = 'p.data_visita >= ?'; $args[] = $v; }
        if (($v = V::data($_GET, 'al', false)) !== null)                         { $cond[] = 'p.data_visita <= ?'; $args[] = $v; }
        $sql = self::SELECT . ($cond ? ' WHERE ' . implode(' AND ', $cond) : '');
        Http::json(Db::all($sql . ' ORDER BY p.data_visita, p.ora_visita', $args));
    }

    public static function leggi(array $p): void
    {
        Http::json(self::trova(self::numero($p)));
    }

    public static function crea(array $p): void
    {
        $in = Http::body();
        $registrazione = V::data($in, 'data_registrazione', false) ?? date('Y-m-d');   // default = oggi
        $visita   = V::data($in, 'data_visita');
        $ora      = V::ora($in, 'ora_visita');
        $priorita = V::scelta($in, 'priorita', self::PRIORITA);
        $ambul    = V::testo($in, 'ambulatorio', 10);
        $cf       = V::codiceFiscale((string) ($in['codice_fiscale'] ?? ''));
        $codice   = V::codicePrestazione((string) ($in['codice_prestazione'] ?? ''));
        $idMedico = V::intero($in, 'id_medico', 1, 4294967295);

        // Vincolo 5: la visita è successiva alla registrazione
        if ($visita <= $registrazione) {
            throw new ApiException(422, 'La data della visita deve essere successiva alla data di registrazione');
        }

        // Vincolo 6: paziente, medico e prestazione devono esistere
        PazienteController::trova($cf);
        MedicoController::trova($idMedico);
        PrestazioneController::trova($codice);

        // Vincolo 4: il medico deve essere abilitato alla prestazione
        if (!Db::one('SELECT 1 FROM abilitazione WHERE id_medico = ? AND codice_prestazione = ?', [$idMedico, $codice])) {
            throw new ApiException(409, 'Il medico non risulta abilitato a erogare la prestazione');
        }
        // Vincolo 7: un medico non può avere due prenotazioni nello stesso giorno alla stessa ora
        if (Db::one('SELECT 1 FROM prenotazione WHERE id_medico = ? AND data_visita = ? AND ora_visita = ?',
                    [$idMedico, $visita, $ora])) {
            throw new ApiException(409, 'Il medico ha già una prenotazione in quel giorno e a quell\'ora');
        }

        // Lo stato non viene passato: il DEFAULT del database lo imposta a "Prenotata" (vincolo 5)
        Db::exec('INSERT INTO prenotazione
                    (data_registrazione, data_visita, ora_visita, priorita, ambulatorio,
                     codice_fiscale, codice_prestazione, id_medico)
                  VALUES (?,?,?,?,?,?,?,?)',
                 [$registrazione, $visita, $ora, $priorita, $ambul, $cf, $codice, $idMedico]);
        Http::json(self::trova((int) Db::pdo()->lastInsertId()), 201);
    }

    public static function cambiaStato(array $p): void
    {
        $n = self::numero($p);
        self::trova($n);
        $stato = V::scelta(Http::body(), 'stato', self::STATI);
        Db::exec('UPDATE prenotazione SET stato = ? WHERE numero = ?', [$stato, $n]);
        Http::json(self::trova($n));
    }

    public static function elimina(array $p): void
    {
        $n = self::numero($p);
        self::trova($n);
        Db::exec('DELETE FROM prenotazione WHERE numero = ?', [$n]);
        Http::vuoto();
    }

    public static function trova(int $n): array
    {
        return Db::one(self::SELECT . ' WHERE p.numero = ?', [$n])
            ?? throw new ApiException(404, 'Prenotazione non trovata');
    }

    private static function numero(array $p): int
    {
        return V::intero(['n' => $p['numero']], 'n', 1, 4294967295);
    }
}
