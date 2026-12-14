<?php
/**
 * Test automatici dell'API e dei vincoli del database.
 * Richiede un server avviato e il database appena installato (vedi tests/run.sh).
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Db.php';

$base = rtrim(getenv('CUP_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$ok = 0; $ko = 0;

function chiama(string $metodo, string $percorso, ?array $corpo = null): array
{
    global $base;
    $opt = ['http' => ['method' => $metodo, 'ignore_errors' => true, 'header' => "Content-Type: application/json\r\n"]];
    if ($corpo !== null) { $opt['http']['content'] = json_encode($corpo); }
    $txt = file_get_contents($base . $percorso, false, stream_context_create($opt));
    preg_match('#HTTP/\S+ (\d{3})#', $http_response_header[0] ?? '', $m);
    return [(int) ($m[1] ?? 0), $txt ? json_decode($txt, true) : null];
}

function verifica(string $nome, bool $cond, string $dettaglio = ''): void
{
    global $ok, $ko;
    $cond ? $ok++ : $ko++;
    echo ($cond ? "  [OK]   " : "  [FAIL] ") . $nome . ($cond ? '' : "  -> $dettaglio") . "\n";
}

function atteso(string $nome, array $risposta, int $status): void
{
    verifica($nome, $risposta[0] === $status, "atteso $status, ricevuto {$risposta[0]} " . json_encode($risposta[1]));
}

$pren = [
    'data_registrazione' => '2098-12-01', 'data_visita' => '2099-01-10', 'ora_visita' => '09:00',
    'priorita' => 'B', 'ambulatorio' => 'A2', 'codice_fiscale' => 'RSSMRA80A01B157K',
    'codice_prestazione' => 'VCARD01', 'id_medico' => 1,
];

echo "== Lettura dati di prova\n";
[$s, $d] = chiama('GET', '/pazienti');
verifica('elenco pazienti (3 record)', $s === 200 && count($d) === 3);
[$s, $d] = chiama('GET', '/medici/1');
verifica('medico con prestazioni abilitate', $s === 200 && count($d['prestazioni']) === 3);
atteso('paziente inesistente -> 404', chiama('GET', '/pazienti/AAAAAAAAAAAAAAAA'), 404);
atteso('risorsa inesistente -> 404', chiama('GET', '/boh'), 404);
atteso('metodo non consentito -> 405', chiama('PUT', '/pazienti'), 405);

echo "== Vincolo 1: paziente\n";
$paz = ['codice_fiscale' => 'AAAAAA00A00A000A', 'cognome' => 'Test', 'nome' => 'Uno',
        'data_nascita' => '2000-01-01', 'sesso' => 'M', 'telefono' => '123'];
atteso('creazione valida', chiama('POST', '/pazienti', $paz), 201);
atteso('codice fiscale duplicato -> 409', chiama('POST', '/pazienti', $paz), 409);
atteso('CF di 15 caratteri -> 422', chiama('POST', '/pazienti', [...$paz, 'codice_fiscale' => 'AAAAAA00A00A000']), 422);
atteso('sesso X -> 422', chiama('POST', '/pazienti', [...$paz, 'codice_fiscale' => 'AAAAAA00A00A000B', 'sesso' => 'X']), 422);
atteso('telefono mancante -> 422', chiama('POST', '/pazienti', array_diff_key([...$paz, 'codice_fiscale' => 'AAAAAA00A00A000C'], ['telefono' => 1])), 422);
atteso('e-mail facoltativa (assente) ok', chiama('POST', '/pazienti', [...$paz, 'codice_fiscale' => 'AAAAAA00A00A000D']), 201);
atteso('e-mail presente ok', chiama('POST', '/pazienti', [...$paz, 'codice_fiscale' => 'AAAAAA00A00A000E', 'email' => 'x@y.it']), 201);
atteso('e-mail ripetuta -> 409', chiama('POST', '/pazienti', [...$paz, 'codice_fiscale' => 'AAAAAA00A00A000F', 'email' => 'x@y.it']), 409);
atteso('e-mail non valida -> 422', chiama('POST', '/pazienti', [...$paz, 'codice_fiscale' => 'AAAAAA00A00A000G', 'email' => 'nonvalida']), 422);
[$s, $d] = chiama('PATCH', '/pazienti/AAAAAA00A00A000A', ['telefono' => '999']);
verifica('modifica telefono', $s === 200 && $d['telefono'] === '999');

echo "== Vincolo 2: medico\n";
$med = ['id_medico' => 50, 'cognome' => 'Neri', 'nome' => 'Anna', 'specializzazione' => 'Pediatria', 'email' => 'a.neri@asst.example.it'];
atteso('creazione valida', chiama('POST', '/medici', $med), 201);
atteso('e-mail istituzionale duplicata -> 409', chiama('POST', '/medici', [...$med, 'id_medico' => 51]), 409);
atteso('codice non numerico -> 422', chiama('POST', '/medici', [...$med, 'id_medico' => 'abc']), 422);

echo "== Vincolo 3: prestazione\n";
$pre = ['codice' => 'T1', 'descrizione' => 'Test', 'branca' => 'Test', 'durata_min' => 30, 'ticket_eur' => 0];
atteso('ticket 0 (esente) ok', chiama('POST', '/prestazioni', $pre), 201);
atteso('durata 4 -> 422', chiama('POST', '/prestazioni', [...$pre, 'codice' => 'T2', 'durata_min' => 4]), 422);
atteso('durata 181 -> 422', chiama('POST', '/prestazioni', [...$pre, 'codice' => 'T3', 'durata_min' => 181]), 422);
atteso('durata 5 ammessa', chiama('POST', '/prestazioni', [...$pre, 'codice' => 'T4', 'durata_min' => 5]), 201);
atteso('durata 180 ammessa', chiama('POST', '/prestazioni', [...$pre, 'codice' => 'T6', 'durata_min' => 180]), 201);
atteso('ticket negativo -> 422', chiama('POST', '/prestazioni', [...$pre, 'codice' => 'T5', 'ticket_eur' => -1]), 422);

echo "== Vincoli 4-5-6-7: prenotazione\n";
[$s, $d] = chiama('POST', '/prenotazioni', $pren);
verifica('creazione valida con stato "Prenotata"', $s === 201 && $d['stato'] === 'Prenotata', json_encode($d));
$n = $d['numero'] ?? 0;
atteso('stesso medico, stesso giorno e ora -> 409', chiama('POST', '/prenotazioni', [...$pren, 'codice_fiscale' => 'VRDLRA92C45B157X']), 409);
atteso('stesso medico, ora diversa ok', chiama('POST', '/prenotazioni', [...$pren, 'ora_visita' => '09:30']), 201);
atteso('visita = data registrazione -> 422', chiama('POST', '/prenotazioni', [...$pren, 'data_registrazione' => '2099-01-10']), 422);
atteso('visita prima della registrazione -> 422', chiama('POST', '/prenotazioni', [...$pren, 'data_registrazione' => '2099-02-01']), 422);
atteso('priorità X -> 422', chiama('POST', '/prenotazioni', [...$pren, 'priorita' => 'X', 'ora_visita' => '10:00']), 422);
atteso('medico non abilitato -> 409', chiama('POST', '/prenotazioni', [...$pren, 'id_medico' => 2, 'ora_visita' => '10:00']), 409);
atteso('paziente inesistente -> 404', chiama('POST', '/prenotazioni', [...$pren, 'codice_fiscale' => 'ZZZZZZ00Z00Z000Z', 'ora_visita' => '10:00']), 404);
atteso('abilitazione del medico 2 a VCARD01', chiama('PUT', '/medici/2/prestazioni/VCARD01'), 201);
atteso('ora la prenotazione con il medico 2 è valida', chiama('POST', '/prenotazioni', [...$pren, 'id_medico' => 2, 'ora_visita' => '10:00']), 201);
[$s, $d] = chiama('PATCH', "/prenotazioni/$n/stato", ['stato' => 'Eseguita']);
verifica('cambio stato in Eseguita', $s === 200 && $d['stato'] === 'Eseguita');
atteso('stato non valido -> 422', chiama('PATCH', "/prenotazioni/$n/stato", ['stato' => 'Boh']), 422);
[$s, $d] = chiama('GET', '/medici/1/agenda?giorno=2099-01-10');
verifica('agenda del medico', $s === 200 && count($d) === 2);
[$s, $d] = chiama('GET', '/prenotazioni?priorita=B&dal=2099-01-01');
verifica('filtri su elenco prenotazioni', $s === 200 && count($d) >= 2);
atteso('eliminazione paziente con prenotazioni -> 409', chiama('DELETE', '/pazienti/RSSMRA80A01B157K'), 409);
atteso('eliminazione prenotazione', chiama('DELETE', "/prenotazioni/$n"), 204);
[$s, $d] = chiama('GET', '/statistiche/prestazioni');
verifica('statistiche per prestazione', $s === 200 && count($d) >= 4);

echo "== Vincoli applicati direttamente dal database (senza passare dall'API)\n";
$pdo = Cup\Db::pdo();
$tenta = function (string $nome, string $sql) use ($pdo): void {
    try { $pdo->exec($sql); verifica($nome, false, 'inserimento accettato'); }
    catch (PDOException $e) { verifica($nome, true); }
};
$ins = fn(string $campi, string $vals) => "INSERT INTO prenotazione (data_registrazione, data_visita, ora_visita, priorita, ambulatorio, codice_fiscale, codice_prestazione, id_medico $campi) VALUES ($vals)";
$tenta('trigger: medico non abilitato rifiutato',    $ins('', "'2098-01-01','2098-02-01','08:00','B','A1','RSSMRA80A01B157K','ECOADD1',1"));
$tenta('UNIQUE: stesso medico/giorno/ora rifiutato', $ins('', "'2098-01-01','2099-01-10','09:30','B','A1','RSSMRA80A01B157K','VCARD01',1"));
$tenta('CHECK: visita non successiva rifiutata',     $ins('', "'2098-02-01','2098-02-01','08:00','B','A1','RSSMRA80A01B157K','VCARD01',1"));
$tenta('CHECK: priorità non valida rifiutata',       $ins('', "'2098-01-01','2098-02-01','08:00','Z','A1','RSSMRA80A01B157K','VCARD01',1"));
$tenta('CHECK: stato non valido rifiutato',          $ins(', stato', "'2098-01-01','2098-02-01','08:00','B','A1','RSSMRA80A01B157K','VCARD01',1,'Boh'"));
$tenta('CHECK: durata 4 minuti rifiutata',           "INSERT INTO prestazione VALUES ('DBX1','x','x',4,1)");
$tenta('CHECK: ticket negativo rifiutato',           "INSERT INTO prestazione VALUES ('DBX2','x','x',30,-5)");
$tenta('CHECK: sesso non valido rifiutato',          "INSERT INTO paziente VALUES ('BBBBBB00B00B000B','x','x','2000-01-01','Q','1',NULL)");

echo "\nRisultato: $ok test superati, $ko falliti.\n";
exit($ko === 0 ? 0 : 1);
