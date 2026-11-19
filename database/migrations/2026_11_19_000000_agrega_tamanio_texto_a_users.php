<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * El tamaño de letra vive también en la cuenta, no sólo en una cookie:
         * la cookie evita el salto de tamaño al cargar, pero la columna es lo
         * que hace que la preferencia siga a la persona a otro dispositivo.
         *
         * `string` y no un ENUM de MySQL: sumar un tamaño después sería un
         * cambio de tipo, y el enum de PHP ya valida en la entrada. El default
         * va escrito acá y no leído del enum: una migración tiene que dar
         * siempre el mismo resultado aunque el código cambie después.
         */
        Schema::table('users', function (Blueprint $table) {
            $table->string('tamanio_texto', 20)->default('normal')->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('tamanio_texto');
        });
    }
};
