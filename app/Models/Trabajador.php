<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Trabajador extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $table = 'trabajadores';

    protected $attributes = ['activo' => true, 'apto_alturas' => false];

    protected $guarded = ['id', 'empresa_id', 'user_id', 'firma_path'];

    protected $casts = [
        'licencia_vence' => 'date',
        'licencias' => 'array',
        'alturas_certificado_vence' => 'date',
        'examen_medico_vence' => 'date',
        'apto_alturas' => 'boolean',
        'activo' => 'boolean',
    ];

    public const DOCUMENTOS = [
        'licencia_vence' => 'Licencia de conducción',
        'alturas_certificado_vence' => 'Certificado de alturas',
        'examen_medico_vence' => 'Examen médico ocupacional',
    ];

    /** Categorías de licencia de conducción (Ley 769 de 2002, art. 20, modificado por la Ley 1383 de 2010). */
    public const CATEGORIAS = [
        'A1' => 'A1 · Moto hasta 125 cc',
        'A2' => 'A2 · Moto de más de 125 cc',
        'B1' => 'B1 · Carro, camioneta o motocarro particular',
        'B2' => 'B2 · Camión, buseta o bus particular',
        'B3' => 'B3 · Vehículo articulado particular',
        'C1' => 'C1 · Carro, camioneta o motocarro de servicio público',
        'C2' => 'C2 · Camión, buseta o bus de servicio público',
        'C3' => 'C3 · Vehículo articulado de servicio público',
    ];

    protected static function booted(): void
    {
        // licencia_categoria y licencia_vence quedan como resumen: todas las categorías y el vencimiento más próximo.
        static::saving(function (Trabajador $t) {
            if (! $t->isDirty('licencias')) {
                return;
            }
            $lista = collect($t->licencias ?? [])
                ->map(fn ($l) => ['categoria' => ($l['categoria'] ?? null) ?: null, 'vence' => ($l['vence'] ?? null) ?: null])
                ->filter(fn ($l) => $l['categoria'] || $l['vence'])
                ->unique(fn ($l, $i) => $l['categoria'] ?? "sin-$i")
                ->sortBy(fn ($l) => ($i = array_search($l['categoria'], array_keys(self::CATEGORIAS), true)) === false ? 99 : $i)
                ->values();
            $t->attributes['licencias'] = $lista->isEmpty() ? null : json_encode($lista->all());
            $t->licencia_categoria = $lista->pluck('categoria')->filter()->implode(', ') ?: null;
            $t->licencia_vence = $lista->pluck('vence')->filter()->sort()->first();
        });
    }

    /** Licencias registradas: [['categoria' => 'A2', 'vence' => Carbon|null], ...]. Incluye la del registro antiguo de una sola licencia. */
    public function licenciasLista(): array
    {
        $lista = $this->licencias ?: (($this->licencia_categoria || $this->licencia_vence)
            ? [['categoria' => $this->licencia_categoria, 'vence' => $this->licencia_vence?->toDateString()]] : []);

        return array_map(fn ($l) => ['categoria' => $l['categoria'] ?? null, 'vence' => ! empty($l['vence']) ? Carbon::parse($l['vence']) : null], $lista);
    }

    /** "A2 vence 10/05/2029; B1 vence 02/03/2034" para listados y exportaciones. */
    public function licenciasTexto(): string
    {
        return collect($this->licenciasLista())
            ->map(fn ($l) => trim(($l['categoria'] ?? '').' vence '.($l['vence']?->format('d/m/Y') ?? 'sin fecha')))
            ->implode('; ');
    }

    public static function etiquetaLicencia(?string $categoria): string
    {
        return trim('Licencia de conducción '.$categoria);
    }

    /**
     * Licencias que habilitan para conducir el vehículo: moto, A1 (hasta 125 cc) o A2; carro y motocarro, B o C.
     * Una licencia antigua sin categoría registrada se toma como válida para cualquiera.
     */
    public function licenciasPara(Vehiculo $v): array
    {
        $sirve = fn (?string $c) => ! $c || match ($v->tipo) {
            'moto' => $c === 'A2' || ($c === 'A1' && (! $v->cilindraje || $v->cilindraje <= 125)),
            default => in_array($c[0], ['B', 'C'], true),
        };

        return array_values(array_filter($this->licenciasLista(), fn ($l) => $sirve($l['categoria'])));
    }

    /** Documentos con vencimiento, una entrada por licencia: [['doc' => etiqueta, 'fecha' => Carbon|null], ...]. */
    public function documentos(): array
    {
        $docs = array_map(fn ($l) => ['doc' => self::etiquetaLicencia($l['categoria']), 'fecha' => $l['vence']], $this->licenciasLista());
        foreach (self::DOCUMENTOS as $campo => $label) {
            if ($campo !== 'licencia_vence') {
                $docs[] = ['doc' => $label, 'fecha' => $this->$campo];
            }
        }

        return $docs;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Documentos vencidos a la fecha, por etiqueta. */
    public function vencidos(): array
    {
        return collect($this->documentos())
            ->filter(fn ($d) => $d['fecha'] && $d['fecha']->isPast() && ! $d['fecha']->isToday())
            ->pluck('doc')->all();
    }

    /** Motivos que impiden a este trabajador ejecutar trabajo en alturas (Res. 4272 de 2021). */
    public function impedimentosAlturas(): array
    {
        $motivos = [];
        if (! $this->apto_alturas) {
            $motivos[] = 'sin concepto médico apto para alturas';
        }
        if (! $this->alturas_certificado_vence || $this->alturas_certificado_vence->endOfDay()->isPast()) {
            $motivos[] = 'certificado de alturas vencido o sin registrar';
        }
        if ($this->examen_medico_vence && $this->examen_medico_vence->endOfDay()->isPast()) {
            $motivos[] = 'examen médico vencido';
        }
        if (! $this->arl) {
            $motivos[] = 'sin ARL registrada';
        }

        return $motivos;
    }
}
