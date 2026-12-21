<?php

namespace App\Http\Controllers;

use App\Models\ProductoColorProveedor;
use App\Services\RecetaCostoProductoService;
use Illuminate\Support\Facades\Log;

/** «Actualizar costo desde la receta»: ver el costo nuevo (solo lectura) y, si se confirma, guardarlo en la combinación. */
class RecetaCostoProductoController extends Controller
{
    public function vista($id)
    {
        return response()->json(['data' => RecetaCostoProductoService::calcular(ProductoColorProveedor::findOrFail($id))]);
    }

    public function aplicar($id)
    {
        $pcp = ProductoColorProveedor::findOrFail($id);
        $r = RecetaCostoProductoService::aplicar($pcp);
        Log::info('Costo de producto actualizado desde receta', ['pcp_id' => $pcp->id, 'usuario' => auth()->id(), 'receta' => $r['receta'], 'antes' => $r['costo_actual'], 'despues' => $r['costo_nuevo']]);
        return response()->json(['data' => $r]);
    }
}
