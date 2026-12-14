<?php
declare(strict_types=1);

namespace Cup;

/** Router minimale: associa metodo HTTP + percorso (con segnaposto {nome}) a una funzione. */
final class Router
{
    /** @var array<int,array{0:string,1:string,2:callable}> */
    private array $rotte = [];

    public function add(string $metodo, string $percorso, callable $gestore): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $percorso) . '/?$#';
        $this->rotte[] = [$metodo, $regex, $gestore];
    }

    public function dispatch(string $metodo, string $percorso): void
    {
        $consentiti = [];
        foreach ($this->rotte as [$m, $regex, $gestore]) {
            if (preg_match($regex, $percorso, $trovati)) {
                if ($m === $metodo) {
                    $params = array_filter($trovati, 'is_string', ARRAY_FILTER_USE_KEY);
                    $gestore(array_map('urldecode', $params));
                    return;
                }
                $consentiti[] = $m;
            }
        }
        if ($consentiti) {
            header('Allow: ' . implode(', ', array_unique($consentiti)));
            throw new ApiException(405, 'Metodo non consentito per questa risorsa');
        }
        throw new ApiException(404, 'Risorsa non trovata');
    }
}
