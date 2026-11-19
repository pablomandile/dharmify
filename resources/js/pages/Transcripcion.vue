<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Download, Play } from '@lucide/vue';
import { ref } from 'vue';
import BuscadorDeTexto from '@/components/BuscadorDeTexto.vue';
import TextoDeTranscripcion from '@/components/TextoDeTranscripcion.vue';
import { Button } from '@/components/ui/button';
import type { FichaDeTranscripcion } from '@/composables/useTranscripcion';
import { useTranscripcion } from '@/composables/useTranscripcion';

const props = defineProps<{ transcripcion: FichaDeTranscripcion }>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Transcripción', href: '#' }],
    },
});

/*
 * El audio no se toca desde acá: si ya venía sonando, sigue sonando —el
 * reproductor vive en el layout— y si no, para eso está el botón que lleva a la
 * serie. Arrancar la reproducción sola al abrir una pantalla de lectura sería
 * una sorpresa desagradable en un colectivo.
 */
const serie = `/series/${props.transcripcion.serieId}`;

const { reabrirAlVolver, buscar: buscarEnElPanel } = useTranscripcion();

/*
 * Volver es volver: a la pantalla de antes, con el panel abierto como estaba.
 * Antes era un link fijo al álbum, y quien había llegado desde Favoritos o una
 * lista terminaba en otro lado. Sólo cuando no hay de dónde volver —se entró
 * por un link o se recargó— queda el álbum como respaldo.
 */
const vieneDelPanel =
    reabrirAlVolver.value?.pista === props.transcripcion.pista;

const volver = () => window.history.back();

/*
 * Si se venía buscando algo en el panel, la búsqueda sigue acá: se agrandó la
 * pantalla para leer mejor, no para empezar de nuevo.
 */
const buscar = ref(vieneDelPanel ? buscarEnElPanel.value : '');
const coincidenciaActual = ref(0);
const coincidencias = ref(0);
</script>

<template>
    <Head :title="transcripcion.titulo" />

    <div class="p-4">
        <div class="mx-auto max-w-2xl space-y-6">
            <!--
                Un botón y no un Link con @click: el Link de Inertia pisa el
                onClick que le llega de afuera con el suyo.
            -->
            <button
                v-if="vieneDelPanel"
                type="button"
                class="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                @click="volver"
            >
                <ArrowLeft class="size-4" />
                Volver
            </button>
            <Link
                v-else
                :href="serie"
                class="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="size-4" />
                Volver a {{ transcripcion.serie }}
            </Link>

            <div>
                <h1 class="text-2xl font-semibold">
                    {{ transcripcion.titulo }}
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ transcripcion.serie }}
                    <template v-if="transcripcion.palabras">
                        · unas
                        {{ transcripcion.palabras.toLocaleString('es-AR') }}
                        palabras
                    </template>
                </p>

                <div class="mt-4 flex flex-wrap gap-2">
                    <Button
                        :as="Link"
                        :href="serie"
                        variant="outline"
                        size="sm"
                    >
                        <Play class="size-4" />
                        Ir al audio
                    </Button>
                    <Button
                        :as="'a'"
                        :href="transcripcion.urlBajar"
                        variant="ghost"
                        size="sm"
                    >
                        <Download class="size-4" />
                        Descargar el original
                    </Button>
                </div>
            </div>

            <!--
                Ancho acotado y texto un punto más grande que en el panel: acá se
                viene a leer en serio, y una línea de 120 caracteres cansa a los
                cinco minutos.
            -->
            <!-- Pegado arriba: el texto es largo y se busca mientras se baja. -->
            <div class="sticky top-0 z-10 -mx-1 bg-background px-1 py-2">
                <BuscadorDeTexto
                    v-model="buscar"
                    v-model:actual="coincidenciaActual"
                    :total="coincidencias"
                />
            </div>

            <article class="border-t pt-6 text-base">
                <TextoDeTranscripcion
                    :texto="transcripcion.texto"
                    :marcas="transcripcion.marcas"
                    :buscar="buscar"
                    :actual="coincidenciaActual"
                    @coincidencias="coincidencias = $event"
                />
            </article>
        </div>
    </div>
</template>
