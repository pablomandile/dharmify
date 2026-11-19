<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\InvitacionPorLinkController;
use App\Http\Controllers\BibliotecaController;
use App\Http\Controllers\BusquedaEnTextosController;
use App\Http\Controllers\FavoritoController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\ListaController;
use App\Http\Controllers\PistaController;
use App\Http\Controllers\Settings\TamanioTextoController;
use App\Http\Controllers\TranscripcionController;
use Illuminate\Support\Facades\Route;

/*
 * La raíz no muestra landing: Dharmify es una biblioteca privada, así que quien
 * llega sin sesión va derecho al login y quien ya entró, a la app. Conserva el
 * nombre `home` porque es a donde vuelven el logout y los layouts de auth.
 */
Route::get('/', InicioController::class)->name('home');

/*
 * El respaldo que muestra el service worker cuando no hay conexión. Es una vista
 * suelta y no Inertia: tiene que poder mostrarse sin los assets compilados, que
 * es exactamente el caso en el que aparece.
 */
Route::view('sin-conexion', 'offline')->name('offline');

/*
 * El tamaño de letra. Fuera del grupo con sesión a propósito: quien no llega a
 * leer la pantalla de ingreso es quien más necesita agrandarla. Sin sesión se
 * guarda sólo en la cookie.
 */
Route::put('tamanio-texto', [TamanioTextoController::class, 'update'])->name('tamanio-texto.update');

/*
 * Ingreso con Google. Van en inglés y bajo /auth como el resto de las rutas de
 * autenticación, que las publica Fortify; el español es para el dominio.
 *
 * `guest`: alguien con la sesión abierta que llega acá ya está adentro, y
 * rehacer el flujo solo puede terminar cambiándole la cuenta sin querer.
 */
Route::middleware('guest')->group(function () {
    Route::get('auth/google/redirect', [GoogleController::class, 'redirigir'])
        ->name('google.redirect');

    Route::get('auth/google/callback', [GoogleController::class, 'volver'])
        ->name('google.callback');
});

/*
 * Un link de invitación. Fuera de `guest` a propósito: a quien ya tiene la
 * sesión abierta y recibe un link nuevo —porque le habían dejado de compartir
 * la biblioteca— hay que dejarlo usarlo sin obligarlo a desloguearse.
 *
 * `throttle` porque es lo único de la app que se puede probar a ciegas: 40
 * caracteres al azar no se adivinan, pero tampoco hay motivo para permitir que
 * alguien lo intente miles de veces.
 */
Route::get('invitacion/{token}', InvitacionPorLinkController::class)
    ->middleware('throttle:10,1')
    ->name('invitacion.aceptar');

Route::middleware(['auth', 'verified'])->group(function () {
    /*
     * La pantalla principal. Se llama `biblioteca` y no `dashboard`: no es un
     * tablero de métricas, es el catálogo, y el nombre de la ruta debería decir
     * lo mismo que la URL.
     */
    Route::get('biblioteca', [BibliotecaController::class, 'index'])->name('biblioteca');

    Route::get('series/{serie}', [BibliotecaController::class, 'serie'])->name('series.show');
    Route::get('series/{serie}/portada', [PistaController::class, 'portada'])->name('series.portada');

    /*
     * Cambiar la carátula a mano. Sólo el administrador: es el catálogo, no una
     * preferencia de cada persona.
     */
    Route::post('series/{serie}/portada', [PistaController::class, 'subirPortada'])
        ->middleware('admin')
        ->name('series.portada.subir');

    /*
     * Corregir el título. Sólo el administrador, por lo mismo que la carátula:
     * es el catálogo compartido y no una preferencia de cada persona.
     */
    Route::patch('series/{serie}', [BibliotecaController::class, 'renombrar'])
        ->middleware('admin')
        ->name('series.renombrar');

    /*
     * El audio. Va fuera del docroot y pasa por acá, que valida la sesión antes
     * de mandar un solo byte.
     */
    Route::get('pistas/{pista}/audio', [PistaController::class, 'audio'])->name('pistas.audio');
    Route::get('pistas/{pista}/bajar', [PistaController::class, 'descargar'])->name('pistas.bajar');
    Route::post('pistas/{pista}/restaurar', [PistaController::class, 'restaurar'])->name('pistas.restaurar');

    /*
     * El reproductor devuelve la duración exacta apenas carga el audio. Es lo
     * que completa las pocas pistas cuyo encabezado no alcanzó para calcularla.
     */
    Route::post('pistas/{pista}/duracion', [PistaController::class, 'duracion'])->name('pistas.duracion');

    /*
     * El texto de la enseñanza, para leerlo mientras suena.
     *
     * La de `.json` va primero y NO bajo /api/: el service worker tiene
     * prohibido cachear /api/ —una respuesta vieja ahí sería una mentira— y
     * ésta sí tiene que poder guardarse junto al audio para el colectivo.
     */
    Route::get('pistas/{pista}/transcripcion.json', [TranscripcionController::class, 'json'])
        ->name('pistas.transcripcion.json');

    Route::get('pistas/{pista}/transcripcion', [TranscripcionController::class, 'mostrar'])
        ->name('pistas.transcripcion');

    Route::get('pistas/{pista}/transcripcion/bajar', [TranscripcionController::class, 'bajar'])
        ->name('pistas.transcripcion.bajar');

    // Sólo los PDF, que el navegador dibuja solo en un iframe.
    Route::get('pistas/{pista}/transcripcion/ver', [TranscripcionController::class, 'ver'])
        ->name('pistas.transcripcion.ver');

    /*
     * Subir una transcripción. Sólo el administrador, y no sólo porque sea el
     * catálogo compartido: esto ESCRIBE en OneDrive, que es la única copia que
     * importa de toda la biblioteca.
     */
    Route::post('pistas/{pista}/transcripcion', [TranscripcionController::class, 'subir'])
        ->middleware('admin')
        ->name('pistas.transcripcion.subir');

    /*
     * Corregir el texto desde el panel. Admin por lo mismo que subir: esto
     * reescribe los documentos que están en OneDrive.
     */
    Route::put('pistas/{pista}/transcripcion', [TranscripcionController::class, 'editar'])
        ->middleware('admin')
        ->name('pistas.transcripcion.editar');

    /*
     * El estado va bajo /api porque el service worker tiene prohibido cachear
     * esa rama: una copia vieja diciendo "en la nube" cuando el archivo ya está
     * es peor que un error de red.
     */
    Route::get('api/pistas/{pista}/estado', [PistaController::class, 'estado'])->name('pistas.estado');
    Route::get('api/pistas/metadatos', [PistaController::class, 'metadatos'])->name('pistas.metadatos');

    // Buscar en las transcripciones de un álbum. Bajo /api para que el
    // service worker no guarde cada búsqueda.
    Route::get('api/series/{serie}/buscar-en-textos', BusquedaEnTextosController::class)
        ->middleware('throttle:60,1')
        ->name('series.buscar-en-textos');

    /*
     * Lo que está guardado en ESTE dispositivo. La pantalla no recibe datos del
     * servidor: los saca de la caché del navegador, porque lo que bajaste en el
     * teléfono no está en la computadora y el servidor no tiene forma de saberlo.
     */
    Route::inertia('descargas', 'Descargas')->name('descargas');

    /*
     * Va dentro del grupo con sesión, como todo lo demás.
     *
     * En movieboxd la misma pantalla es pública porque ahí hay algo que mostrarle
     * a quien llega de afuera. Dharmify no: la raíz manda al login y no existe
     * ninguna pantalla anónima, así que abrirle una excepción a ésta significaría
     * dibujarle la barra lateral entera —con su menú de cuenta— a alguien que no
     * tiene cuenta.
     */
    Route::inertia('acerca-de', 'AcercaDe')->name('acerca-de');

    /*
     * Favoritos y listas son de cada persona, no del catálogo: por eso no piden
     * ser administrador, y por eso cada consulta arranca desde el usuario.
     */
    Route::get('favoritos', [FavoritoController::class, 'index'])->name('favoritos');
    Route::post('favoritos/{pista}', [FavoritoController::class, 'alternar'])->name('favoritos.alternar');
    Route::post('series/{serie}/favoritos', [FavoritoController::class, 'alternarSerie'])->name('series.favoritos.alternar');

    Route::get('listas', [ListaController::class, 'index'])->name('listas');
    Route::post('listas', [ListaController::class, 'store'])->name('listas.store');
    Route::get('listas/{lista}', [ListaController::class, 'show'])->name('listas.show');
    Route::patch('listas/{lista}', [ListaController::class, 'update'])->name('listas.update');
    Route::delete('listas/{lista}', [ListaController::class, 'destroy'])->name('listas.destroy');
    Route::post('listas/{lista}/pistas', [ListaController::class, 'agregar'])->name('listas.agregar');
    Route::delete('listas/{lista}/pistas/{pista}', [ListaController::class, 'quitar'])->name('listas.quitar');
    Route::patch('listas/{lista}/pistas/{pista}', [ListaController::class, 'mover'])->name('listas.mover');
});

require __DIR__.'/settings.php';
