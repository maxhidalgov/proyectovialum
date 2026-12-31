<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una fila de la orden de trabajo de termopaneles: un vidrio (termopanel) a fabricar. */
class OrdenTermopanel extends Model
{
    protected $table = 'ordenes_termopanel';

    protected $fillable = [
        'cotizacion_id', 'origen', 'clave', 'cliente', 'ventana', 'referencia', 'descripcion',
        'composicion', 'esp_ext_mm', 'camara_mm', 'esp_int_mm', 'tipo_vidrio',
        'ancho_mm', 'alto_mm', 'cantidad', 'sep_ancho_mm', 'sep_alto_mm',
        'color_texto', 'color_id', 'separador', 'es_propio', 'observaciones',
        'estado', 'entregada_at', 'entregada_por', 'anio_historico', 'aviso', 'documento_facturacion_id',
    ];

    protected $casts = [
        'es_propio'    => 'boolean',
        'entregada_at' => 'datetime',
    ];

    public function cotizacion()
    {
        return $this->belongsTo(Cotizacion::class);
    }

    public function color()
    {
        return $this->belongsTo(Color::class);
    }
}
