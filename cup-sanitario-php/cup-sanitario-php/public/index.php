<?php
/**
 * Front controller dell'API REST del CUP.
 * Tutte le richieste passano da qui (vedi .htaccess per Apache / XAMPP).
 */
declare(strict_types=1);

spl_autoload_register(function (string $classe): void {
    // Cup\Controllers\XController  ->  src/Controllers/XController.php
    if (str_starts_with($classe, 'Cup\\')) {
        $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($classe, 4)) . '.php';
        if (is_file($file)) { require_once $file; }
    }
});
// ApiException è definita nello stesso file di Http
require_once __DIR__ . '/../src/Http.php';

use Cup\{ApiException, Http, Router};
use Cup\Controllers\{PazienteController as Paz, MedicoController as Med,
                     PrestazioneController as Pre, PrenotazioneController as Pren,
                     StatisticheController as Stat};

// CORS (utile se un front-end in JavaScript chiama l'API da un altro indirizzo)
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');

$r = new Router();
$r->add('GET', '/', fn() => Http::json([
    'servizio' => 'CUP - Centro Unico di Prenotazione',
    'versione' => '1.0',
    'risorse'  => ['/pazienti', '/medici', '/prestazioni', '/prenotazioni', '/statistiche/prestazioni'],
]));

// Pazienti
$r->add('GET',    '/pazienti',                   [Paz::class, 'elenco']);
$r->add('POST',   '/pazienti',                   [Paz::class, 'crea']);
$r->add('GET',    '/pazienti/{cf}',              [Paz::class, 'leggi']);
$r->add('PATCH',  '/pazienti/{cf}',              [Paz::class, 'modifica']);
$r->add('DELETE', '/pazienti/{cf}',              [Paz::class, 'elimina']);
$r->add('GET',    '/pazienti/{cf}/prenotazioni', [Paz::class, 'prenotazioni']);

// Medici e abilitazioni
$r->add('GET',    '/medici',                             [Med::class, 'elenco']);
$r->add('POST',   '/medici',                             [Med::class, 'crea']);
$r->add('GET',    '/medici/{id}',                        [Med::class, 'leggi']);
$r->add('DELETE', '/medici/{id}',                        [Med::class, 'elimina']);
$r->add('GET',    '/medici/{id}/agenda',                 [Med::class, 'agenda']);
$r->add('PUT',    '/medici/{id}/prestazioni/{codice}',   [Med::class, 'abilita']);
$r->add('DELETE', '/medici/{id}/prestazioni/{codice}',   [Med::class, 'disabilita']);

// Prestazioni
$r->add('GET',    '/prestazioni',          [Pre::class, 'elenco']);
$r->add('POST',   '/prestazioni',          [Pre::class, 'crea']);
$r->add('GET',    '/prestazioni/{codice}', [Pre::class, 'leggi']);
$r->add('DELETE', '/prestazioni/{codice}', [Pre::class, 'elimina']);

// Prenotazioni
$r->add('GET',    '/prenotazioni',                [Pren::class, 'elenco']);
$r->add('POST',   '/prenotazioni',                [Pren::class, 'crea']);
$r->add('GET',    '/prenotazioni/{numero}',       [Pren::class, 'leggi']);
$r->add('PATCH',  '/prenotazioni/{numero}/stato', [Pren::class, 'cambiaStato']);
$r->add('DELETE', '/prenotazioni/{numero}',       [Pren::class, 'elimina']);

// Statistiche
$r->add('GET', '/statistiche/prestazioni', [Stat::class, 'perPrestazione']);
$r->add('GET', '/statistiche/stati',       [Stat::class, 'perStato']);

try {
    $metodo = $_SERVER['REQUEST_METHOD'];
    if ($metodo === 'OPTIONS') { http_response_code(204); exit; }

    // Percorso della richiesta, senza la cartella di installazione (es. /cup/public)
    $percorso = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    if ($base !== '' && str_starts_with($percorso, $base)) { $percorso = substr($percorso, strlen($base)) ?: '/'; }
    if (str_starts_with($percorso, '/index.php')) { $percorso = substr($percorso, 10) ?: '/'; }

    $r->dispatch($metodo, $percorso);

} catch (ApiException $e) {
    Http::json(['errore' => $e->getMessage()], $e->status);

} catch (PDOException $e) {
    // Traduzione degli errori del database in risposte HTTP comprensibili
    $stato  = $e->errorInfo[0] ?? '';
    $codice = (int) ($e->errorInfo[1] ?? 0);
    $esito = match (true) {
        $stato === '45000'                    => [409, $e->errorInfo[2] ?? 'Regola di business violata'],
        $codice === 1062                      => [409, 'Valore duplicato: chiave primaria o campo univoco già presente'],
        $codice === 1451                      => [409, 'Impossibile eliminare: esistono record collegati (es. prenotazioni)'],
        $codice === 1452                      => [409, 'Riferimento a un record inesistente'],
        in_array($codice, [4025, 3819], true) => [409, 'Vincolo CHECK violato'],
        default                               => [500, 'Errore del database'],
    };
    Http::json(['errore' => $esito[1]], $esito[0]);

} catch (Throwable $e) {
    Http::json(['errore' => 'Errore interno del server'], 500);
}
