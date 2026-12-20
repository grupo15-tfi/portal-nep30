<?php

namespace App\Support;

/**
 * #189: un único lugar que dice si el envío de correo está activo.
 * Con el mailer «log» o «array» los mensajes no salen a ningún lado (se escriben
 * en un archivo o quedan en memoria), así que ninguna pantalla debe decir que se mandó.
 */
class Correo
{
    /** Mailers que no envían nada de verdad */
    public const INACTIVOS = ['log', 'array'];

    public static function activo(): bool
    {
        return ! in_array(config('mail.default'), self::INACTIVOS, true);
    }
}
