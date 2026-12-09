<?php

namespace App\Models;

use App\Notifications\RestablecerClave;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    public const ROLES = [
        'superadmin' => 'Superadministrador',
        'gerencia' => 'Gerencia',
        'admin_sst' => 'Administrador SST',
        'supervisor' => 'Supervisor / coordinador',
        'gestion_humana' => 'Gestión humana',
        'operativo' => 'Personal operativo',
        'auditor' => 'Consulta / auditor',
    ];

    protected $attributes = ['activo' => true, 'rol' => 'operativo', 'dos_factores' => false, 'debe_cambiar_clave' => false, 'foto_path' => null];

    protected $fillable = ['name', 'email', 'password', 'rol', 'activo', 'empresa_id'];

    protected $hidden = ['password', 'remember_token', 'totp_secret'];

    /** Roles que deben usar app autenticadora: administran toda la información de una o varias empresas. */
    public const ROLES_AUTENTICADOR = ['superadmin', 'admin_sst'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'datos_aceptados_at' => 'datetime',
            'ultimo_acceso' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
            'dos_factores' => 'boolean',
            'totp_secret' => 'encrypted',
            'totp_activado_at' => 'datetime',
            'debe_cambiar_clave' => 'boolean',
            'fecha_nacimiento' => 'date',
        ];
    }

    public function empresa()
    {
        return $this->belongsTo(Empresa::class);
    }

    public function trabajador()
    {
        return $this->hasOne(Trabajador::class);
    }

    public function dispositivosConfiables()
    {
        return $this->hasMany(DispositivoConfiable::class);
    }

    public function requiereAutenticador(): bool
    {
        return in_array($this->rol, self::ROLES_AUTENTICADOR, true);
    }

    public function autenticadorActivo(): bool
    {
        return isset($this->attributes['totp_activado_at'], $this->attributes['totp_secret']);
    }

    public function esRol(string ...$roles): bool
    {
        return $this->rol === 'superadmin' || in_array($this->rol, $roles, true);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new RestablecerClave($token));
    }
}
