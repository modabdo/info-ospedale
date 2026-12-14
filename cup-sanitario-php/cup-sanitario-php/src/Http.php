<?php
declare(strict_types=1);

namespace Cup;

/** Errore che si traduce direttamente in una risposta HTTP. */
final class ApiException extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}

/** Funzioni di supporto per richiesta e risposta JSON. */
final class Http
{
    /** Legge e decodifica il corpo JSON della richiesta. */
    public static function body(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $dati = json_decode($raw, true);
        if (!is_array($dati)) {
            throw new ApiException(400, 'Il corpo della richiesta non è un JSON valido');
        }
        return $dati;
    }

    public static function json(mixed $dati, int $status = 200): never
    {
        http_response_code($status);
        if ($status !== 204) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($dati, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        }
        exit;
    }

    public static function vuoto(): never
    {
        self::json(null, 204);
    }
}
