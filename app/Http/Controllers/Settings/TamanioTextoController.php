<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\TamanioTextoUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;

class TamanioTextoController extends Controller
{
    /**
     * Guarda el tamaño de letra elegido.
     *
     * En los dos lados, y cada uno cumple una función distinta: la cookie evita
     * el salto de tamaño en la próxima carga —el servidor la lee antes de
     * renderizar— y la columna del usuario hace que la preferencia lo siga a
     * otro dispositivo.
     *
     * No pide sesión: quien no llega a leer la pantalla de ingreso es quien más
     * necesita agrandar la letra. Sin sesión queda sólo la cookie.
     */
    public function update(TamanioTextoUpdateRequest $request): RedirectResponse
    {
        $tamanio = $request->tamanio();

        $request->user()?->forceFill(['tamanio_texto' => $tamanio])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Listo, cambiamos el tamaño de la letra.']);

        return back()->withCookie(Cookie::forever('tamanio_texto', $tamanio->value));
    }
}
