<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * #200: avisa a los administradores que hay una observación del Auditor.
 * No incluye el contenido: puede nombrar a una persona (Ley 25.326). Se lee en el portal.
 */
class ObservacionNueva extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Hay una observación nueva del Auditor · N.E.P. y F.P. N.º 30')
            ->greeting("Hola, {$notifiable->nombre}:")
            ->line('El Auditor registró una observación y espera una respuesta.')
            ->action('Ver las observaciones', route('admin.observaciones'))
            ->line('Por privacidad, el contenido se ve solamente en el portal.')
            ->salutation('Saludos, N.E.P. y F.P. N.º 30');
    }
}
