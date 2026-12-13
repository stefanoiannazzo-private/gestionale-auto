<?php

namespace App\Support\Tenancy;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Accesso al disco privato confinato alla cartella del tenant corrente: tenants/{id}/...
 *
 * I percorsi sono sempre relativi al tenant; ".." , percorsi assoluti e byte nulli vengono
 * rifiutati. Nessun file è raggiungibile via URL pubblico: il download passa da controller
 * autorizzati (fasi successive).
 */
class TenantStorage
{
    public function __construct(private readonly TenantContext $context) {}

    public function disk(): Filesystem
    {
        return Storage::disk('private');
    }

    /**
     * Percorso completo sul disco per un percorso relativo al tenant corrente.
     */
    public function path(string $relative): string
    {
        return $this->root().'/'.$this->normalize($relative);
    }

    public function root(): string
    {
        return 'tenants/'.$this->context->idOrFail();
    }

    public function put(string $relative, $contents): string
    {
        $path = $this->path($relative);
        $this->disk()->put($path, $contents);

        return $path;
    }

    public function get(string $relative): ?string
    {
        return $this->disk()->get($this->path($relative));
    }

    public function exists(string $relative): bool
    {
        return $this->disk()->exists($this->path($relative));
    }

    public function delete(string $relative): bool
    {
        return $this->disk()->delete($this->path($relative));
    }

    /**
     * Verifica che un percorso completo memorizzato (es. in un record) appartenga al tenant corrente.
     */
    public function owns(string $fullPath): bool
    {
        $prefix = $this->root().'/';

        return str_starts_with($fullPath, $prefix)
            && $this->path(substr($fullPath, strlen($prefix))) === $fullPath;
    }

    private function normalize(string $relative): string
    {
        $relative = str_replace('\\', '/', $relative);

        if ($relative === '' || str_contains($relative, "\0") || str_starts_with($relative, '/')) {
            throw new InvalidArgumentException('Percorso non valido.');
        }

        $segments = array_values(array_filter(explode('/', $relative), fn ($s) => $s !== '' && $s !== '.'));

        foreach ($segments as $segment) {
            if ($segment === '..') {
                throw new InvalidArgumentException('Percorso non valido.');
            }
        }

        if ($segments === []) {
            throw new InvalidArgumentException('Percorso non valido.');
        }

        return implode('/', $segments);
    }
}
