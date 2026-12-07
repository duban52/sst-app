<?php

namespace App\Models;

use App\Support\Estandares0312;
use Illuminate\Database\Eloquent\Model;

class Autoevaluacion extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'autoevaluaciones';

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['cerrada_at' => 'datetime', 'puntaje' => 'float'];

    public const CALIFICACIONES = ['cumple' => 'Cumple', 'no_cumple' => 'No cumple', 'no_aplica' => 'No aplica'];

    public function items()
    {
        return $this->hasMany(AutoevaluacionItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function recalcular(): void
    {
        $this->update(['puntaje' => Estandares0312::puntaje($this->estandares, $this->items()->pluck('calificacion', 'codigo')->all())]);
    }

    public function valoracion(): array
    {
        return Estandares0312::valoracion($this->puntaje);
    }
}
