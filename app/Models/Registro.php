<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Registro extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    public const ESTADOS = [
        'borrador' => 'Pendiente de firmas',
        'pendiente' => 'Pendiente de aprobación',
        'aprobado' => 'Aprobado',
        'rechazado' => 'Rechazado',
        'cerrado' => 'Cerrado',
        'enviado' => 'Enviado',
    ];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = [
        'definicion' => 'array',
        'respuestas' => 'array',
        'alertas' => 'array',
        'aprobado_at' => 'datetime',
        'cerrado_at' => 'datetime',
    ];

    public function plantilla()
    {
        return $this->belongsTo(Plantilla::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function vehiculo()
    {
        return $this->belongsTo(Vehiculo::class)->withTrashed();
    }

    public function firmas()
    {
        return $this->hasMany(Firma::class);
    }

    public function aprobador()
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    /** El personal operativo solo ve lo que diligenció o lo que debe firmar. */
    public function scopeVisibles(Builder $q, User $user): Builder
    {
        if ($user->esRol('gerencia', 'admin_sst', 'supervisor', 'auditor')) {
            return $q;
        }
        $tid = $user->trabajador?->id;

        return $q->where(fn ($w) => $w->where('user_id', $user->id)
            ->when($tid, fn ($w) => $w->orWhereHas('firmas', fn ($f) => $f->where('trabajador_id', $tid))));
    }

    public function esPreoperacional(): bool
    {
        return str_starts_with($this->clave, 'preop_');
    }

    public function requiereAprobacion(): bool
    {
        return ! $this->esPreoperacional();
    }

    /** Con una sola firma el contenido queda bloqueado: lo firmado no se puede cambiar. */
    public function bloqueado(): bool
    {
        return $this->firmas->whereNotNull('firmado_at')->isNotEmpty();
    }

    public function hashContenido(): string
    {
        return hash('sha256', json_encode([$this->id, $this->clave, $this->plantilla_version, $this->respuestas, $this->vehiculo_id], JSON_UNESCAPED_UNICODE));
    }

    public function firmasCompletas(): bool
    {
        return $this->firmas->every(fn ($f) => $f->firmado_at);
    }

    /** Tras cada firma: si ya firmaron todos, pasa a aprobación. */
    public function actualizarEstado(): void
    {
        if ($this->estado === 'borrador' && $this->firmasCompletas()) {
            $this->estado = $this->requiereAprobacion() ? 'pendiente' : 'enviado';
            $this->save();
        }
    }

    public function titulo(): string
    {
        return $this->definicion['nombre'] ?? $this->plantilla?->nombre ?? $this->clave;
    }

    public function valor(string $id)
    {
        return $this->respuestas[$id] ?? null;
    }

    public static function empresaActual(): ?Empresa
    {
        return Empresa::find(Tenant::id());
    }
}
