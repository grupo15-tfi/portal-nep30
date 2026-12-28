<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** #200: avisa al Auditor que respondieron su observación. Tampoco incluye el contenido. */
class ObservacionRespondida extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Respondieron tu observación · N.E.P. y F.P. N.º 30')
            ->greeting("Hola, {$notifiable->nombre}:")
            ->line('La administración respondió una de tus observaciones y la marcó como resuelta.')
            ->action('Ver la respuesta', route('auditor.observaciones'))
            ->line('Por privacidad, el contenido se ve solamente en el portal.')
            ->salutation('Saludos, N.E.P. y F.P. N.º 30');
    }
}
