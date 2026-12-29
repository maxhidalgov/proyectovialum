<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use Illuminate\Http\Request;
use App\Services\BsaleClientService;
use Illuminate\Http\JsonResponse;

class ClienteController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // Todos los clientes: los de Bsale y los que solo existen en la app (la tabla los marca "Local")
        return Cliente::query()
            ->orderBy('razon_social', 'asc')
            ->get();
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, BsaleClientService $bsale)
{
    $identification = $request->identification;
    if (!empty($identification)) {
        $identification = \App\Support\Rut::validar($identification);
        if ($identification === null) {
            return response()->json(['error' => 'RUT inválido: revisa el número y el dígito verificador (formato 12345678-9).'], 422);
        }
    }

    // Mismo RUT ya registrado: no duplicar (tampoco en Bsale)
    if (!empty($identification)) {
        $existente = Cliente::where('identification', $identification)->first();
        if ($existente) {
            $nombreEx = $existente->razon_social ?: trim($existente->first_name . ' ' . $existente->last_name);
            return response()->json(['message' => "Ya existe un cliente con el RUT {$identification}: {$nombreEx}."], 422);
        }
    }

    $cliente = Cliente::create([
        'tipo_cliente'   => $request->tipo_cliente,
        'razon_social'   => $request->razon_social,
        'giro'           => $request->giro,
        'ciudad'         => $request->ciudad,
        'comuna'         => $request->comuna,
        'address'          => $request->address,
        'latitud'        => $request->latitud,
        'longitud'       => $request->longitud,
        'first_name'     => $request->first_name,
        'last_name'      => $request->last_name,
        'email'          => $request->email,
        'identification' => $identification,
        'phone'       => $request->phone,
    ]);

    // Crear también en Bsale (necesita RUT). Si Bsale falla, el cliente queda en la app y se avisa.
    $aviso = null;
    if (empty($identification)) {
        $aviso = 'Guardado solo en la app: sin RUT no se puede registrar en Bsale.';
    } else {
        try {
            $esEmpresa = $request->tipo_cliente === 'empresa';
            $clienteBsale = $bsale->crearCliente([
                'firstName'    => $esEmpresa ? '' : trim((string) $request->first_name),
                'lastName'     => $esEmpresa ? '' : trim((string) $request->last_name),
                'company'      => $esEmpresa ? trim((string) $request->razon_social) : '',
                'code'         => $identification,
                'email'        => $request->email ?? '',
                'phone'        => $request->phone ?? '',
                'address'      => $request->address ?? '',
                'city'         => $request->ciudad ?? '',
                'municipality' => $request->comuna ?? '',
                'activity'     => $request->giro ?: ($esEmpresa ? 'Sin giro' : 'Particular'),
            ]);
            if (!empty($clienteBsale['id'])) {
                $cliente->bsale_id = $clienteBsale['id'];
                $cliente->save();
            }
        } catch (\Throwable $e) {
            \Log::warning('ClienteController@store: no se pudo crear en Bsale', ['cliente_id' => $cliente->id, 'error' => $e->getMessage()]);
            $aviso = 'Guardado en la app, pero no se pudo crear en Bsale: ' . $e->getMessage();
        }
    }

    return response()->json([
        'message' => $aviso ?? 'Cliente creado y registrado en Bsale.',
        'en_bsale' => !empty($cliente->bsale_id),
        'cliente' => $cliente,
    ]);
}

    /**
     * Display the specified resource.
     */
    public function show(Cliente $cliente)
    {
        $cliente->load([
            'cotizaciones.estado',
            'cotizaciones.vendedor',
        ]);

        // Facturas/boletas emitidas del cliente (directas o vía sus cotizaciones)
        $facturas = \DB::table('documentos_facturacion as df')
            ->leftJoin('cotizaciones as c', 'c.id', '=', 'df.cotizacion_id')
            ->where('df.estado', 'emitido')
            ->where(function ($q) use ($cliente) {
                $q->where('df.cliente_id', $cliente->id)
                  ->orWhere('c.cliente_id', $cliente->id);
            })
            ->select(
                'df.id', 'df.tipo_documento_bsale_id', 'df.numero_documento_bsale',
                'df.fecha_emision', 'df.monto', 'df.forma_pago', 'df.url_pdf_bsale'
            )
            ->orderByDesc('df.fecha_emision')
            ->limit(200)
            ->get();

        $data = $cliente->toArray();
        $data['facturas'] = $facturas;

        return response()->json($data);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Cliente $cliente)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Cliente $cliente)
    {
        //
    }

    // PATCH /api/clientes/{cliente}/descuento — descuento sobre productos de lista
    public function actualizarDescuento(Request $request, Cliente $cliente)
    {
        $data = $request->validate([
            'descuento_productos' => 'required|numeric|min:0|max:100',
        ]);

        $cliente->update(['descuento_productos' => $data['descuento_productos']]);

        return response()->json(['ok' => true, 'descuento_productos' => $cliente->descuento_productos]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Cliente $cliente)
    {
        //
    }

    public function importarTodos(BsaleClientService $bsale): JsonResponse
{
    $limit = 25;
    $offset = 0;
    $importados = 0;
    $totalClientes = 0;

    try {
        do {
            $response = $bsale->getClients($limit, $offset);

            $clientes = $response['items'] ?? [];
            $count = $response['count'] ?? 0;
            $totalClientes = $count;
            $obtenidos = count($clientes);

            foreach ($clientes as $c) {
                $query = Cliente::query();

                if (!empty($c['identification'])) {
                    $query->orWhere('identification', $c['identification']);
                }

                if (!empty($c['email'])) {
                    $query->orWhere('email', $c['email']);
                }

                $existe = $query->first();

                if (!$existe) {
                    Cliente::create([
                        'first_name'     => $c['firstName'],
                        'last_name'      => $c['lastName'],
                        'email'          => $c['email'],
                        'identification' => $c['identification'],
                        'telefono'       => $c['telefono'] ?? $c['phone'] ?? null,
                        'direccion'      => $c['direccion'] ?? $c['address'] ?? null,
                        'tipo_cliente'   => $c['tipo_cliente'] ?? null,
                        'razon_social'   => $c['razon_social'] ?? $c['company'] ?? null,
                        'giro'           => $c['giro'] ?? $c['activity'] ?? null,
                        'ciudad'         => $c['ciudad'] ?? $c['city'] ?? null,
                        'comuna'         => $c['comuna'] ?? $c['municipality'] ?? null,
                    ]);
                    $importados++;
                }
            }

            $offset += $limit;

        } while ($offset < $totalClientes); // seguimos hasta traer todos

        return response()->json([
            'message' => "✅ Se importaron $importados clientes de $totalClientes posibles.",
        ]);

    } catch (\Exception $e) {
        return response()->json(['error' => $e->getMessage()], 500);
    }
}
public function crearClienteBsale(Request $request, BsaleClientService $bsale)
{
    $validated = $request->validate([
        'firstName'         => 'nullable|string',
        'lastName'          => 'nullable|string',
        'company'           => 'nullable|string',
        'code'              => 'nullable|string',
        'email'             => 'nullable|email',
        'phone'             => 'nullable|string',
        'address'           => 'nullable|string',
        'city'              => 'nullable|string',
        'municipality'      => 'nullable|string',
        'activity'          => 'nullable|string',
        'note'              => 'nullable|string',
        'facebook'          => 'nullable|string',
        'twitter'           => 'nullable|string',
        'hasCredit'         => 'nullable|boolean',
        'maxCredit'         => 'nullable|numeric',
        'accumulatePoints'  => 'nullable|boolean',
        'dynamicAttributes' => 'nullable|array',
    ]);

    // RUT: se normaliza a 12345678-9 y se valida el dígito verificador (sin esto Bsale emite documentos con RUT mal formado)
    if (!empty($validated['code'])) {
        $rut = \App\Support\Rut::validar($validated['code']);
        if ($rut === null) {
            return response()->json(['error' => 'RUT inválido: revisa el número y el dígito verificador (formato 12345678-9).'], 422);
        }
        $validated['code'] = $rut;
    }

    // Persona sin RUT (cotización rápida, boleta a un particular): se guarda solo en la app. Bsale necesita el RUT
    // para identificar al cliente; si más adelante se le factura, se completa el RUT y se sincroniza.
    if (empty($validated['code'])) {
        if (empty($validated['company']) && trim(($validated['firstName'] ?? '') . ($validated['lastName'] ?? '')) === '') {
            return response()->json(['error' => 'Indica el nombre del cliente.'], 422);
        }
        if (!empty($validated['company'])) {
            return response()->json(['error' => 'Una empresa requiere RUT.'], 422);
        }
        $cliente = Cliente::create([
            'first_name'     => trim((string) ($validated['firstName'] ?? '')),
            'last_name'      => trim((string) ($validated['lastName'] ?? '')),
            'email'          => $validated['email'] ?? '',
            'identification' => null,
            'phone'          => $validated['phone'] ?? '',
            'address'        => $validated['address'] ?? '',
            'direccion'      => $validated['address'] ?? '',
            'tipo_cliente'   => 'persona',
            'razon_social'   => '',
            'giro'           => $validated['activity'] ?? '',
            'ciudad'         => $validated['city'] ?? '',
            'comuna'         => $validated['municipality'] ?? '',
        ]);

        return response()->json([
            'message' => '✅ Cliente creado en la app (sin RUT, no se registró en Bsale).',
            'cliente' => $cliente,
        ]);
    }

    try {
        $clienteBsale = $bsale->crearCliente($validated);

        // Guardamos en tu base también:
        $cliente = Cliente::create([
            'first_name'     => $clienteBsale['firstName'] ?? '',
            'last_name'      => $clienteBsale['lastName'] ?? '',
            'email'          => $clienteBsale['email'] ?? '',
            'identification' => $clienteBsale['code'] ?? '',
            'telefono'       => $clienteBsale['phone'] ?? '',
            'direccion'      => $clienteBsale['address'] ?? '',
            'tipo_cliente'   => ($clienteBsale['companyOrPerson'] ?? 0) == 1 ? 'empresa' : 'persona',
            'razon_social'   => $clienteBsale['company'] ?? '',
            'giro'           => $clienteBsale['activity'] ?? '',
            'ciudad'         => $clienteBsale['city'] ?? '',
            'comuna'         => $clienteBsale['municipality'] ?? '',
            'bsale_id'       => $clienteBsale['id'] ?? null,
        ]);

        return response()->json([
            'message' => '✅ Cliente creado en Bsale y guardado localmente.',
            'cliente' => $cliente,
        ]);

    } catch (\Throwable $e) {
        \Log::error('crearClienteBsale', ['error' => $e->getMessage()]);
        return response()->json(['error' => $e->getMessage()], 422);
    }
}

public function buscar(Request $request)
{
    $query = $request->input('q');

    $clientes = \App\Models\Cliente::buscarTexto($query)
        ->limit(20)
        ->get();

    return response()->json($clientes);
}

public function sincronizarBsale()
{
    try {
        \Illuminate\Support\Facades\Artisan::call('bsale:sincronizar-clientes');

        $output = \Illuminate\Support\Facades\Artisan::output();

        preg_match('/Total procesados:\s*(\d+)/i', $output, $mTotal);
        preg_match('/Nuevos clientes:\s*(\d+)/i', $output, $mNuevos);
        preg_match('/Actualizados:\s*(\d+)/i', $output, $mActualizados);
        preg_match('/Errores:\s*(\d+)/i', $output, $mErrores);

        return response()->json([
            'success' => true,
            'message' => 'Sincronización completada exitosamente',
            'stats' => [
                'total'       => isset($mTotal[1])       ? (int) $mTotal[1]       : 0,
                'nuevos'      => isset($mNuevos[1])      ? (int) $mNuevos[1]      : 0,
                'actualizados'=> isset($mActualizados[1])? (int) $mActualizados[1]: 0,
                'errores'     => isset($mErrores[1])     ? (int) $mErrores[1]     : 0,
            ],
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Error al sincronizar clientes: ' . $e->getMessage(),
        ], 500);
    }
}

}
