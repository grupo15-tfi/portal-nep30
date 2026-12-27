<?php

namespace App\Notifications;

use App\Models\Preinscripcion;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * #199: aviso al aspirante de que su preinscripción, que estaba aprobada, quedó sin efecto.
 */
class AprobacionAnulada extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Preinscripcion $preinscripcion)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $pre = $this->preinscripcion->loadMissing('curso.planEstudio');

        return (new MailMessage)
            ->subject('Tu preinscripción quedó sin efecto · N.E.P. y F.P. N.º 30')
            ->greeting("Hola, {$pre->nombre}:")
            ->line("Tu preinscripción a **{$pre->curso->planEstudio->nombre}** estaba aprobada, pero quedó sin efecto antes de completar la inscripción.")
            ->line("Motivo: {$pre->observacion}")
            ->line('Si querés cursar, podés volver a preinscribirte desde el sitio. Si creés que es un error, comunicate con la escuela.')
            ->salutation('Saludos, N.E.P. y F.P. N.º 30');
    }
}
