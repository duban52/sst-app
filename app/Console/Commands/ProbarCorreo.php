<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** Verifica la configuración SMTP enviando un correo de prueba. */
class ProbarCorreo extends Command
{
    protected $signature = 'sst:probar-correo {email}';

    protected $description = 'Envía un correo de prueba para revisar la configuración SMTP';

    public function handle(): int
    {
        try {
            Mail::raw('Si recibes este correo, SST Gestión ya puede enviar códigos de acceso, alertas y recordatorios.', fn ($m) => $m->to($this->argument('email'))->subject('Prueba de correo de SST Gestión'));
        } catch (\Throwable $e) {
            $this->error('No se pudo enviar: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info('Enviado por '.config('mail.mailers.smtp.host').':'.config('mail.mailers.smtp.port').'. Revisa la bandeja de entrada y el spam.');

        return self::SUCCESS;
    }
}
