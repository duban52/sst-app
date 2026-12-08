<?php

namespace App\Console\Commands;

use App\Notifications\RecordatorioPausa;
use App\Support\Mensajes;
use Illuminate\Console\Command;

/** Corre cada minuto: entrega los recordatorios programados (pausas activas y visuales) en la app y por correo. */
class Recordatorios extends Command
{
    protected $signature = 'sst:recordatorios';

    protected $description = 'Envía los recordatorios programados de pausas activas y visuales';

    public function handle(): int
    {
        $entregas = Mensajes::programados(now());
        foreach ($entregas as [, $u, $m]) {
            $u->notify(new RecordatorioPausa($m));
        }
        $this->info(count($entregas).' recordatorios entregados.');

        return self::SUCCESS;
    }
}
