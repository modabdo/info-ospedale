<?php
declare(strict_types=1);

namespace Cup\Controllers;

use Cup\{Db, Http};

final class StatisticheController
{
    public static function perPrestazione(array $p): void
    {
        Http::json(Db::all(
            'SELECT pr.codice, pr.descrizione, COUNT(p.numero) AS n_prenotazioni
             FROM prestazione pr
             LEFT JOIN prenotazione p ON p.codice_prestazione = pr.codice
             GROUP BY pr.codice, pr.descrizione
             ORDER BY n_prenotazioni DESC, pr.codice'));
    }

    public static function perStato(array $p): void
    {
        Http::json(Db::all('SELECT stato, COUNT(*) AS n FROM prenotazione GROUP BY stato ORDER BY stato'));
    }
}
