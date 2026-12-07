<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class RestablecerClave extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = url(route('password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()], false));
        $min = config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject('Restablecer tu contraseña de '.config('app.name'))
            ->greeting('Hola '.$notifiable->name)
            ->line('Recibimos una solicitud para crear o restablecer la contraseña de tu cuenta.')
            ->action('Crear nueva contraseña', $url)
            ->line("Este enlace sirve una sola vez y vence en {$min} minutos.")
            ->line('Si no solicitaste este cambio, ignora este correo: tu contraseña actual sigue funcionando.')
            ->salutation('Equipo SST');
    }
}
