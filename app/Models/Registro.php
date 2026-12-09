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
        'diligenciado_at' => 'datetime',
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

    /** ATS o permiso del que salió este registro. */
    public function origen()
    {
        return $this->belongsTo(Registro::class, 'origen_id');
    }

    public function derivados()
    {
        return $this->hasMany(Registro::class, 'origen_id');
    }

    /** Capacitación de seguridad vial: cuenta para el PESV (paso 10 e indicadores 11 y 12). */
    public function esFormacionVial(): bool
    {
        return str_starts_with($this->respuestas['categoria'] ?? '', 'PESV') || ($this->respuestas['seguridad_vial'] ?? null) === 'Si';
    }

    public function aprobador()
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    /** El personal operativo solo ve lo que diligenció o lo que debe firmar; gestión humana además ve permisos y EPP. */
    public function scopeVisibles(Builder $q, User $user): Builder
    {
        if ($user->esRol('gerencia', 'admin_sst', 'supervisor', 'auditor')) {
            return $q;
        }
        $tid = $user->trabajador?->id;

        return $q->where(fn ($w) => $w->where('user_id', $user->id)
            ->when($tid, fn ($w) => $w->orWhereHas('firmas', fn ($f) => $f->where('trabajador_id', $tid)))
            ->when($user->rol === 'gestion_humana', fn ($w) => $w->orWhereIn('clave', ['permiso', 'epp'])));
    }

    /** aprobacion: firmas y luego visto bueno del supervisor; firmas: las firmas son la aprobación; registro: queda enviado. */
    public function flujo(): string
    {
        return $this->esPreoperacional() ? 'registro' : ($this->definicion['flujo'] ?? 'aprobacion');
    }

    /** Quién puede capturar una firma: el firmante; en formatos de campo, también quien diligenció o un supervisor (un solo celular para la cuadrilla). */
    public function puedeFirmar(Firma $f, User $u): bool
    {
        if ($f->firmado_at || in_array($this->estado, ['rechazado', 'cerrado'])) {
            return false;
        }
        if ($f->trabajador?->user_id === $u->id) {
            return true;
        }

        return empty($this->definicion['firma_personal']) && ($this->user_id === $u->id || $u->esRol('admin_sst', 'supervisor'));
    }

    /** Puede aprobar o rechazar: supervisor o SST; los permisos laborales, también gestión humana. */
    public function puedeDecidir(User $u): bool
    {
        return $u->esRol('supervisor', 'admin_sst') || ($this->clave === 'permiso' && $u->rol === 'gestion_humana');
    }

    public function esPreoperacional(): bool
    {
        return str_starts_with($this->clave, 'preop_');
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

    /** Tras cada firma: si ya firmaron todos, sigue según el flujo del formato. */
    public function actualizarEstado(?User $quien = null): void
    {
        if ($this->estado !== 'borrador' || ! $this->firmasCompletas()) {
            return;
        }
        match ($this->flujo()) {
            'firmas' => $this->fill(['estado' => 'aprobado', 'aprobado_por' => $quien?->id, 'aprobado_at' => now()]),
            'registro' => $this->estado = 'enviado',
            default => $this->estado = 'pendiente',
        };
        $this->save();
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
