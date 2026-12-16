<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Receta de termopanel guardada (etapa 3). No está conectada a ventanas ni a cotizaciones. */
class RecetaTermopanel extends Model
{
    protected $table = 'recetas_termopanel';

    protected $fillable = ['nombre', 'nota', 'activa', 'creado_por'];

    protected $casts = ['activa' => 'boolean'];

    public function versiones()
    {
        return $this->hasMany(RecetaTermopanelVersion::class, 'receta_id')->orderByDesc('numero');
    }
}
