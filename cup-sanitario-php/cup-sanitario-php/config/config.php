<?php
// Parametri di connessione. Valori predefiniti per XAMPP (utente root, senza password).
// Si possono sovrascrivere con variabili d'ambiente.
return [
    'host' => getenv('CUP_DB_HOST') ?: '127.0.0.1',
    'port' => getenv('CUP_DB_PORT') ?: '3306',
    'name' => getenv('CUP_DB_NAME') ?: 'cup_sanitario',
    'user' => getenv('CUP_DB_USER') ?: 'root',
    'pass' => getenv('CUP_DB_PASS') !== false ? getenv('CUP_DB_PASS') : '',
];
