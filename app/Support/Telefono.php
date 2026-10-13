<?php

namespace App\Support;

/** Celulares colombianos guardados con indicativo (57) para los enlaces de WhatsApp. */
class Telefono
{
    public const PATRON = '/^573\d{9}$/';

    /** "300 123 4567", "+57 300-123-4567" y "573001234567" quedan como "573001234567". */
    public static function normalizar(?string $telefono): string
    {
        $digitos = preg_replace('/\D/', '', (string) $telefono);

        return strlen($digitos) === 10 ? '57'.$digitos : $digitos;
    }

    public static function esValido(?string $telefono): bool
    {
        return preg_match(self::PATRON, self::normalizar($telefono)) === 1;
    }
}
