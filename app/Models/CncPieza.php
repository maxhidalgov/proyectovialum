<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un grupo de vidrios iguales a cortar en la CNC (una fila del archivo para la máquina). */
class CncPieza extends Model
{
    protected $table = 'cnc_piezas';

    protected $fillable = [
        'origen', 'orden_termopanel_id', 'cotizacion_id', 'clave', 'cliente', 'ventana',
        'ancho_mm', 'alto_mm', 'cantidad', 'espesor_mm', 'nota',
        'estado', 'exportada_at', 'exportada_por',
    ];

    protected $casts = ['exportada_at' => 'datetime'];
}
