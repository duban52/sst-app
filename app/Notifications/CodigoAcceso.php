<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CodigoAcceso extends Notification
{
    public function __construct(public string $codigo) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Tu código de acceso: {$this->codigo}")
            ->greeting('Hola, '.strtok($notifiable->name, ' '))
            ->line("Tu código para ingresar a SST Gestión es: **{$this->codigo}**")
            ->line('Vence en 10 minutos. Si no fuiste tú, cambia tu contraseña de inmediato.')
            ->salutation('SST Gestión');
    }
}
