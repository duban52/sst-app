<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;

/** Aísla los datos por empresa: filtra cada consulta y asigna empresa_id al crear. */
trait PerteneceAEmpresa
{
    protected static function bootPerteneceAEmpresa(): void
    {
        static::addGlobalScope('empresa', function (Builder $q) {
            if ($id = Tenant::id()) {
                $q->where($q->getModel()->getTable().'.empresa_id', $id);
            }
        });

        static::creating(function ($model) {
            $model->empresa_id ??= Tenant::id();
        });
    }

    public function empresa()
    {
        return $this->belongsTo(Empresa::class);
    }
}
