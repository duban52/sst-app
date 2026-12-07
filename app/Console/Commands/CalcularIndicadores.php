<?php

namespace App\Console\Commands;

use App\Models\Empresa;
use App\Support\Indicadores;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Corre el día 1 de cada mes: guarda los indicadores mínimos del mes que cerró para cada empresa. */
class CalcularIndicadores extends Command
{
    protected $signature = 'sst:indicadores {--mes= : AAAA-MM; por defecto el mes anterior}';

    protected $description = 'Calcula y guarda los indicadores de la Res. 0312 del mes';

    public function handle(): int
    {
        $mes = $this->option('mes') ? Carbon::createFromFormat('Y-m', $this->option('mes')) : now()->subMonthNoOverflow();
        foreach (Empresa::where('activo', true)->get() as $empresa) {
            Indicadores::guardar($empresa->id, $mes->year, $mes->month);
        }
        $this->info('Indicadores de '.$mes->format('m/Y').' calculados.');

        return self::SUCCESS;
    }
}
