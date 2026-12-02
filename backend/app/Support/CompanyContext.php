<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

/**
 * Empresa activa para el global scope. Por defecto, la del usuario autenticado.
 * Los jobs pueden fijarla explícitamente con CompanyContext::run().
 */
class CompanyContext
{
    private static ?int $forced = null;

    public static function id(): ?int
    {
        if (self::$forced !== null) {
            return self::$forced;
        }
        // hasUser() no dispara la resolución del token (evita recursión).
        $user = Auth::hasUser() ? Auth::user() : null;

        return $user?->company_id;
    }

    /**
     * Ejecuta un callback con una empresa fija.
     */
    public static function run(int $companyId, callable $callback): mixed
    {
        $previous = self::$forced;
        self::$forced = $companyId;
        try {
            return $callback();
        } finally {
            self::$forced = $previous;
        }
    }
}
