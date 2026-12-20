<?php

namespace App\Http\Controllers;

use App\Importacion\CompletarPortadas;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Una tanda de carátulas. La pantalla de Fuentes la pide una y otra vez, al
 * terminar de refrescar, hasta que `faltan` llega a cero.
 */
class CompletarPortadasController extends Controller
{
    public function __invoke(CompletarPortadas $completar): JsonResponse
    {
        /*
         * Una sola tanda a la vez: con dos pestañas abiertas, las dos leerían
         * la misma serie de la nube al mismo tiempo. La otra espera y reintenta.
         */
        $candado = Cache::lock('portadas:tanda', 300);

        if (! $candado->get()) {
            return response()->json(['ocupado' => true, 'faltan' => CompletarPortadas::pendientes()->count()]);
        }

        // Una serie sin carátula en ningún lado son hasta seis lecturas de la nube.
        @set_time_limit(300);

        try {
            return response()->json([...$completar->tanda(), 'ocupado' => false]);
        } catch (Throwable $e) {
            return response()->json([
                'error' => "No se pudo leer la nube: {$e->getMessage()}",
                'faltan' => CompletarPortadas::pendientes()->count(),
            ], 503);
        } finally {
            $candado->release();
        }
    }
}
