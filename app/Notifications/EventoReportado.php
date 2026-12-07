<?php

namespace App\Notifications;

use App\Models\Evento;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EventoReportado extends Notification
{
    public function __construct(public Evento $evento) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $e = $this->evento;
        $m = (new MailMessage)
            ->subject(Evento::TIPOS[$e->tipo].' reportado')
            ->greeting('Hola, '.strtok($notifiable->name, ' '))
            ->line(Evento::TIPOS[$e->tipo].' el '.$e->ocurrido_at->format('d/m/Y g:i a')." en {$e->lugar}.");
        if ($e->esAccidente()) {
            $m->line('El FURAT debe llegar a la ARL a más tardar el '.$e->furatLimite()->format('d/m/Y').' y la investigación cerrarse antes del '.$e->investigacionLimite()->format('d/m/Y').'.');
        }

        // Sin datos de la lesión en el correo: se consultan dentro de la aplicación.
        return $m->action('Ver el reporte', route('eventos.show', $e))->salutation('SST Gestión');
    }
}
