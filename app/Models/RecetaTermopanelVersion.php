<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecetaTermopanelVersion extends Model
{
    protected $table = 'recetas_termopanel_versiones';

    protected $fillable = ['receta_id', 'numero', 'ancho_mm', 'alto_mm', 'componentes', 'resultado', 'total', 'estado_total', 'comentario', 'creado_por'];

    protected $casts = ['componentes' => 'array', 'resultado' => 'array', 'total' => 'float', 'ancho_mm' => 'float', 'alto_mm' => 'float'];

    public function receta()
    {
        return $this->belongsTo(RecetaTermopanel::class, 'receta_id');
    }
}
