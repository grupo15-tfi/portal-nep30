<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * #200: avisos por correo a usuarios del campus. Si el envío falla, la acción ya se guardó: queda en el
 * log, sin datos personales, y sigue con los demás (como CorreoAspirante).
 */
class CorreoUsuario
{
    /** @param iterable<User> $usuarios */
    public static function enviar(iterable $usuarios, Notification $correo): void
    {
        foreach ($usuarios as $usuario) {
            try {
                $usuario->notify(clone $correo);
            } catch (Throwable $e) {
                Log::warning('No se pudo enviar el correo al usuario', [
                    'usuario_id' => $usuario->id,
                    'correo'     => class_basename($correo),
                    'error'      => $e::class,
                ]);
            }
        }
    }
}
