<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Buscar una palabra en una transcripción sin que importen mayúsculas ni tildes.
 *
 * Es la misma regla que usa el panel en el navegador (`lib/buscarEnTexto.ts`):
 * si el álbum dice que "compasion" aparece en una charla, al abrirla el panel
 * tiene que encontrarla también. Por eso se resuelve acá, en PHP, y no con un
 * LIKE: el cotejo de MySQL y el de SQLite de las pruebas no coinciden entre sí,
 * y ninguno coincide exactamente con el del navegador.
 *
 * Se normaliza carácter por carácter, así cada posición del texto normalizado
 * es la misma posición en el original y los fragmentos se cortan del original,
 * con sus tildes.
 */
class BuscarEnTexto
{
    /** Desde cuántos caracteres se busca, igual que en el navegador. */
    public const MINIMO = 2;

    /** Cuánto texto se muestra a cada lado de la coincidencia. */
    private const CONTEXTO = 70;

    public static function normalizar(string $texto): string
    {
        $salida = '';

        foreach (mb_str_split($texto) as $caracter) {
            $base = mb_strtolower(Str::ascii($caracter));

            // Lo que no queda en un solo carácter (una ligadura, un símbolo que
            // Str::ascii borra) se deja como estaba, para no correr posiciones.
            $salida .= mb_strlen($base) === 1 ? $base : mb_strtolower($caracter);
        }

        return $salida;
    }

    /**
     * Cuántas veces aparece y hasta `$cuantos` fragmentos alrededor.
     *
     * @return array{coincidencias: int, fragmentos: list<string>}
     */
    public static function en(string $texto, string $termino, int $cuantos = 3): array
    {
        $buscado = self::normalizar(trim($termino));

        if (mb_strlen($buscado) < self::MINIMO) {
            return ['coincidencias' => 0, 'fragmentos' => []];
        }

        $normal = self::normalizar($texto);
        $largo = mb_strlen($buscado);
        $total = mb_strlen($texto);

        $coincidencias = 0;
        $fragmentos = [];
        $hastaDonde = -1;
        $desde = 0;

        while (($donde = mb_strpos($normal, $buscado, $desde)) !== false) {
            $coincidencias++;
            $desde = $donde + $largo;

            /*
             * Una coincidencia que cae dentro del fragmento anterior no abre
             * otro: "compasión... compasión" a diez palabras de distancia es un
             * solo lugar del texto, no dos.
             */
            if (count($fragmentos) >= $cuantos || $donde < $hastaDonde) {
                continue;
            }

            $inicio = max(0, $donde - self::CONTEXTO);
            $fin = min($total, $donde + $largo + self::CONTEXTO);
            $hastaDonde = $fin;

            $fragmento = preg_replace('/\s+/u', ' ', mb_substr($texto, $inicio, $fin - $inicio)) ?? '';

            $fragmentos[] = ($inicio > 0 ? '…' : '').trim($fragmento).($fin < $total ? '…' : '');
        }

        return ['coincidencias' => $coincidencias, 'fragmentos' => $fragmentos];
    }
}
