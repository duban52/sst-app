<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VencimientosProximos extends Notification
{
    public function __construct(public string $empresa, public array $items) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $m = (new MailMessage)
            ->subject('Vencimientos próximos · '.$this->empresa)
            ->greeting('Hola, '.strtok($notifiable->name, ' '))
            ->line('Estos documentos están por vencer. Renuévalos a tiempo para que nadie trabaje ni conduzca con documentos vencidos:');
        foreach (collect($this->items)->sortBy('dias') as $i) {
            $cuando = $i['dias'] === 0 ? 'vence HOY' : "vence en {$i['dias']} ".($i['dias'] === 1 ? 'día' : 'días');
            $m->line("• {$i['quien']}: {$i['doc']}, $cuando ({$i['fecha']->format('d/m/Y')}).");
        }

        return $m->action('Ver en SST Gestión', route('inicio'))->salutation('SST Gestión');
    }
}
