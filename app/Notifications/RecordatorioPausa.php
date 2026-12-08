<?php

namespace App\Notifications;

use App\Models\Mensaje;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RecordatorioPausa extends Notification
{
    public function __construct(public Mensaje $mensaje) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->mensaje->titulo)->greeting('Hola, '.strtok($notifiable->name, ' '))
            ->line($this->mensaje->texto)->action('Confirmar en la app', route('inicio'))->salutation('SST Gestión');
    }
}
