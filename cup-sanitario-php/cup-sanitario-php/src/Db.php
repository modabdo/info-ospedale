<?php
declare(strict_types=1);

namespace Cup;

use PDO;
use PDOStatement;

/** Connessione unica al database (PDO) e piccole funzioni di utilità. */
final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = require __DIR__ . '/../config/config.php';
            self::$pdo = new PDO(
                "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4",
                $c['user'], $c['pass'],
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,   // prepared statement reali
                ]
            );
        }
        return self::$pdo;
    }

    public static function run(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    /** @return array<int,array> */
    public static function all(string $sql, array $params = []): array
    {
        return array_map([self::class, 'fix'], self::run($sql, $params)->fetchAll());
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $r = self::run($sql, $params)->fetch();
        return $r === false ? null : self::fix($r);
    }

    public static function exec(string $sql, array $params = []): int
    {
        return self::run($sql, $params)->rowCount();
    }

    /** I DECIMAL arrivano come stringa: li convertiamo in numero JSON. */
    private static function fix(array $r): array
    {
        if (isset($r['ticket_eur'])) {
            $r['ticket_eur'] = (float) $r['ticket_eur'];
        }
        return $r;
    }
}
