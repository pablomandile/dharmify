<?php

namespace App\Importacion;

/**
 * Qué se le puede pasar a rclone como carpeta a explorar.
 *
 * rclone acepta mucho más que «remoto:carpeta»: un camino suelto (`/home/...`)
 * lee el disco del servidor, `:http,url=...:` o `:sftp,...` arman una conexión
 * al vuelo, y algo que empiece con `-` lo toma como una opción. Por eso sólo
 * vale un remoto configurado, por su nombre: con eso rclone únicamente habla
 * con las nubes que ya están en su rclone.conf.
 *
 * Copiado de Puya, donde cuida lo mismo.
 */
final class RutaDeRclone
{
    /**
     * Un nombre de remoto de 2 caracteres o más (así `C:` de Windows no
     * cuenta), sin comas ni parámetros, seguido de `:`.
     */
    private const REMOTO = '/^[A-Za-z0-9_][A-Za-z0-9_. -]+:/';

    public static function esValida(string $ruta): bool
    {
        if (preg_match(self::REMOTO, $ruta, $m) !== 1) {
            return false;
        }

        return self::sinSubir(substr($ruta, strlen($m[0])));
    }

    /** Sin `..` que la saque de donde se empezó. */
    public static function sinSubir(string $carpeta): bool
    {
        return ! in_array('..', preg_split('#[/\\\\]#', $carpeta) ?: [], true);
    }
}
