<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cliente extends Model
{
    protected $fillable = [
        'bsale_id',
        'tipo_cliente',
        'first_name',
        'last_name',
        'email',
        'identification',
        'phone',
        'address',
        'razon_social',
        'giro',
        'ciudad',
        'comuna',
        'latitud',
        'longitud',
        'direccion',
        'descuento_productos',
    ];

    protected $casts = [
        'descuento_productos' => 'decimal:2',
    ];

    /**
     * Búsqueda por palabras: cada palabra debe aparecer en alguno de los campos, en cualquier orden.
     * Así "francisco lo" o "Maximiliano Hidalgo" encuentran aunque nombre y apellido estén en campos
     * separados o haya un segundo nombre delante.
     */
    public function scopeBuscarTexto($query, ?string $texto, array $campos = ['razon_social', 'first_name', 'last_name', 'identification'])
    {
        foreach (preg_split('/\s+/u', trim((string) $texto), -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
            $query->where(function ($q) use ($palabra, $campos) {
                foreach ($campos as $campo) {
                    $q->orWhere($campo, 'like', "%{$palabra}%");
                }
            });
        }

        return $query;
    }

    public function cotizaciones()
    {
        return $this->hasMany(\App\Models\Cotizacion::class, 'cliente_id');
    }

    public function contactos()
    {
        return $this->hasMany(\App\Models\ClienteContacto::class, 'cliente_id');
    }
}