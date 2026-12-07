<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentoLectura extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['leido_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
