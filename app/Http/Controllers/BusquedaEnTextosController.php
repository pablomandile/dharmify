<?php

namespace App\Http\Controllers;

use App\Models\Fuente;
use App\Models\Serie;
use App\Models\Transcripcion;
use App\Support\BuscarEnTexto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Buscar una palabra en todas las transcripciones de un álbum.
 *
 * "¿En qué charla del retiro habló de los cuatro inconmensurables?" Sin esto
 * hay que abrir las transcripciones una por una.
 *
 * Va bajo /api/ porque el service worker no cachea esa rama: guardar cada
 * búsqueda llenaría la caché del teléfono de respuestas que nadie va a repetir.
 */
class BusquedaEnTextosController extends Controller
{
    public function __invoke(Request $request, Serie $serie): JsonResponse
    {
        abort_unless(
            Fuente::visiblesPara($request->user())->contains($serie->fuente_id),
            404,
        );

        $datos = $request->validate([
            'q' => ['required', 'string', 'min:'.BuscarEnTexto::MINIMO, 'max:120'],
        ]);

        /*
         * Se recorren en PHP y no con un LIKE: un álbum son unas decenas de
         * documentos, y la regla de qué coincide tiene que ser la misma que
         * la del panel en el navegador (ver BuscarEnTexto).
         */
        $resultados = Transcripcion::query()
            ->join('pistas', 'pistas.id', '=', 'transcripciones.pista_id')
            ->where('pistas.serie_id', $serie->id)
            ->whereNotNull('transcripciones.texto')
            ->orderBy('pistas.orden')
            ->get(['transcripciones.pista_id', 'transcripciones.texto'])
            ->map(fn (Transcripcion $t) => [
                'pista' => $t->pista_id,
                ...BuscarEnTexto::en((string) $t->texto, $datos['q']),
            ])
            ->filter(fn (array $r) => $r['coincidencias'] > 0)
            ->values();

        return response()->json(['resultados' => $resultados]);
    }
}
