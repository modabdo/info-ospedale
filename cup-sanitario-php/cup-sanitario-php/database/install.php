<?php
/**
 * Installazione del database: esegue schema.sql (e seed.sql).
 * Uso:  php database/install.php            (schema + dati di prova)
 *       php database/install.php --no-seed  (solo schema)
 * Gestisce anche le direttive "DELIMITER" usate per i trigger.
 */
declare(strict_types=1);

$cfg = require __DIR__ . '/../config/config.php';
$pdo = new PDO(
    "mysql:host={$cfg['host']};port={$cfg['port']};charset=utf8mb4",
    $cfg['user'], $cfg['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

function esegui_file(PDO $pdo, string $file): int
{
    $delim = ';';
    $buf = '';
    $n = 0;
    foreach (preg_split('/\R/', file_get_contents($file)) as $riga) {
        $t = trim($riga);
        if (preg_match('/^DELIMITER\s+(\S+)$/i', $t, $m)) { $delim = $m[1]; continue; }
        if ($t === '' || str_starts_with($t, '--')) { continue; }
        $buf .= $riga . "\n";
        if (str_ends_with($t, $delim)) {
            $pdo->exec(substr(rtrim($buf), 0, -strlen($delim)));
            $buf = '';
            $n++;
        }
    }
    return $n;
}

echo "Creazione schema... ";
echo esegui_file($pdo, __DIR__ . '/schema.sql') . " istruzioni eseguite.\n";

if (!in_array('--no-seed', $argv ?? [], true)) {
    echo "Inserimento dati di prova... ";
    echo esegui_file($pdo, __DIR__ . '/seed.sql') . " istruzioni eseguite.\n";
}
echo "Database '{$cfg['name']}' pronto.\n";
