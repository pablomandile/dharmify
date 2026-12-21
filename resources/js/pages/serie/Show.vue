<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Check,
    Heart,
    ImageUp,
    Loader2,
    Pencil,
    Search,
    Smartphone,
    X,
} from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import CaratulaAmpliada from '@/components/CaratulaAmpliada.vue';
import FilaDePista from '@/components/FilaDePista.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useOffline } from '@/composables/useOffline';
import { useTranscripcion } from '@/composables/useTranscripcion';
import { MINIMO, partir, terminoValido } from '@/lib/buscarEnTexto';
import type { FichaDePista } from '@/types/biblioteca';

const props = defineProps<{
    serie: {
        id: number;
        titulo: string;
        carpeta: string;
        tipo: string | null;
        anio: number | null;
        idioma: string;
        portada: string | null;
        portada_origen: string | null;
        maestros: { nombre: string; slug: string }[];
    };
    pistas: FichaDePista[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dharma', href: '/biblioteca' }],
    },
});

const { revisar, guardadas, guardar, borrar } = useOffline();

const caratulaAbierta = ref(false);

/*
 * Buscar en las transcripciones del álbum.
 *
 * "¿En qué charla habló de los cuatro inconmensurables?" Con esto la lista se
 * reduce a las que lo mencionan, cada una con los pedazos donde aparece, y
 * tocar un pedazo abre el panel con la palabra ya resaltada.
 *
 * Busca en el servidor: los textos no viajan con la lista (pesan decenas de KB
 * cada uno). Sin conexión el campo se apaga en vez de fallar.
 */
type Resultado = { pista: number; coincidencias: number; fragmentos: string[] };

const { abrir: abrirTranscripcion } = useTranscripcion();

const hayTranscripciones = computed(() =>
    props.pistas.some((p) => p.transcripcion),
);

const textoBuscado = ref('');
const resultados = ref<Map<number, Resultado> | null>(null);
const buscandoEnTextos = ref(false);
const errorDeBusqueda = ref<string | null>(null);

const enLinea = ref(true);
const mirarLaRed = () => (enLinea.value = navigator.onLine);

onMounted(() => {
    mirarLaRed();
    window.addEventListener('online', mirarLaRed);
    window.addEventListener('offline', mirarLaRed);
});

onUnmounted(() => {
    window.removeEventListener('online', mirarLaRed);
    window.removeEventListener('offline', mirarLaRed);
});

let temporizador: ReturnType<typeof setTimeout>;
let pedido: AbortController | null = null;

const buscarEnTextos = async (termino: string) => {
    pedido?.abort();
    pedido = new AbortController();

    buscandoEnTextos.value = true;
    errorDeBusqueda.value = null;

    try {
        const res = await fetch(
            `/api/series/${props.serie.id}/buscar-en-textos?q=${encodeURIComponent(termino)}`,
            {
                headers: { Accept: 'application/json' },
                signal: pedido.signal,
            },
        );

        if (!res.ok) {
            throw new Error('no se pudo');
        }

        const datos = (await res.json()) as { resultados: Resultado[] };
        resultados.value = new Map(datos.resultados.map((r) => [r.pista, r]));
        buscandoEnTextos.value = false;
    } catch (e) {
        // Uno nuevo reemplazó a éste: no es un error, y el nuevo sigue cargando.
        if ((e as Error).name === 'AbortError') {
            return;
        }

        resultados.value = null;
        errorDeBusqueda.value = 'No se pudo buscar. Probá de nuevo.';
        buscandoEnTextos.value = false;
    }
};

// Se espera a que deje de tipear, como el buscador de la biblioteca.
watch(textoBuscado, (valor) => {
    clearTimeout(temporizador);

    if (valor.trim().length < MINIMO) {
        pedido?.abort();
        resultados.value = null;
        buscandoEnTextos.value = false;
        errorDeBusqueda.value = null;

        return;
    }

    temporizador = setTimeout(() => buscarEnTextos(valor.trim()), 350);
});

/** Con búsqueda, sólo las pistas donde aparece; sin búsqueda, todas. */
const pistasVisibles = computed(() =>
    props.pistas
        .map((pista, i) => ({ pista, numero: i + 1 }))
        .filter(
            ({ pista }) =>
                resultados.value === null || resultados.value.has(pista.id),
        ),
);

const resaltar = (fragmento: string) =>
    partir(fragmento, terminoValido(textoBuscado.value)).trozos;

const leerDonde = (pista: FichaDePista) =>
    abrirTranscripcion(pista.id, pista.titulo, textoBuscado.value.trim());

onMounted(revisar);

const ficha = (p: FichaDePista) => ({
    titulo: p.titulo,
    serie: p.serie,
    serieId: p.serieId,
    portada: p.portada,
    duracion_seg: p.duracion_seg,
    bytes: p.bytes,
});

/*
 * El botón de la carpeta entera es un atajo al mismo botón de cada fila: pide
 * lo mismo, guarda en la misma caché del dispositivo y no toca el server. No
 * es "descargar el archivo" (eso es el ícono de descarga de cada fila, que sí
 * baja el mp3 al disco) — esto guarda para escuchar sin conexión desde la app.
 */
const faltanOffline = computed(() =>
    props.pistas.filter((p) => !guardadas.value.has(p.id)),
);

const todaGuardadaOffline = computed(
    () => props.pistas.length > 0 && faltanOffline.value.length === 0,
);

const guardandoCarpeta = ref(false);
const progresoCarpeta = ref<{ hecho: number; total: number } | null>(null);

const guardarCarpetaOffline = async () => {
    const faltan = faltanOffline.value;

    if (!faltan.length || guardandoCarpeta.value) {
        return;
    }

    guardandoCarpeta.value = true;

    /*
     * Una por una, no todas juntas: cada guardar() ya trae de la nube si hace
     * falta y junta el archivo entero en memoria, y una carpeta puede tener
     * decenas de pistas de decenas de MB cada una.
     */
    for (let i = 0; i < faltan.length; i++) {
        progresoCarpeta.value = { hecho: i, total: faltan.length };
        await guardar(faltan[i].id, ficha(faltan[i]));
    }

    progresoCarpeta.value = null;
    guardandoCarpeta.value = false;
};

const quitarCarpetaOffline = async () => {
    if (guardandoCarpeta.value) {
        return;
    }

    for (const pista of props.pistas) {
        if (guardadas.value.has(pista.id)) {
            await borrar(pista.id);
        }
    }
};

const alternarCarpetaOffline = () =>
    todaGuardadaOffline.value
        ? quitarCarpetaOffline()
        : guardarCarpetaOffline();

/*
 * El álbum entero en favoritos. Son las mismas marcas de cada pista puestas de
 * una: el corazón se ve lleno sólo si están todas, y tocarlo así las saca.
 */
const albumFavorito = computed(
    () => props.pistas.length > 0 && props.pistas.every((p) => p.favorita),
);

const marcandoAlbum = ref(false);

const alternarAlbumFavorito = () =>
    router.post(
        `/series/${props.serie.id}/favoritos`,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (marcandoAlbum.value = true),
            onFinish: () => (marcandoAlbum.value = false),
        },
    );

const etiquetaTipo: Record<string, string> = {
    retiro: 'Retiro',
    curso: 'Curso',
    festival: 'Festival',
    programa: 'Programa',
    iniciacion: 'Iniciación',
    charla: 'Charla',
    entrevista: 'Entrevista',
    visita: 'Visita',
    oraciones: 'Oraciones',
    practica: 'Práctica',
};

const enMegas = (bytes: number) => `${Math.round(bytes / 1048576)} MB`;

const duracion = (segundos: number | null) => {
    if (!segundos) {
        return null;
    }

    const h = Math.floor(segundos / 3600);
    const m = Math.round((segundos % 3600) / 60);

    return h ? `${h} h ${m} min` : `${m} min`;
};

const pesoTotal = computed(() =>
    props.pistas.reduce((suma, p) => suma + p.bytes, 0),
);

/*
 * El total sólo se muestra si todas las pistas están medidas: con una sola sin
 * medir, la suma queda corta y diría que un retiro de doce horas dura nueve.
 */
const duracionTotal = computed(() =>
    props.pistas.length && props.pistas.every((p) => p.duracion_seg)
        ? props.pistas.reduce((suma, p) => suma + (p.duracion_seg ?? 0), 0)
        : null,
);

/*
 * Cambiar la carátula.
 *
 * Sólo el administrador: es el catálogo compartido, no una preferencia de cada
 * persona. La imagen queda marcada como puesta a mano y ningún barrido posterior
 * la reemplaza.
 */
const page = usePage();
const esAdmin = computed(() => page.props.auth?.esAdmin === true);
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string>,
);

/*
 * Corregir el título a mano.
 *
 * Las dos fuentes automáticas fallan de maneras que ningún programa arregla: el
 * nombre de la carpeta a veces está mal escrito y la etiqueta del mp3 también.
 * Queda marcado como manual y ningún barrido posterior lo pisa.
 */
const renombrando = ref(false);
const titulo = useForm({ titulo: props.serie.titulo });

const renombrar = () =>
    titulo.patch(`/series/${props.serie.id}`, {
        preserveScroll: true,
        onSuccess: () => (renombrando.value = false),
    });

const archivo = ref<HTMLInputElement | null>(null);
const subiendo = ref(false);

const elegirPortada = () => archivo.value?.click();

const subirPortada = (evento: Event) => {
    const elegido = (evento.target as HTMLInputElement).files?.[0];

    if (!elegido) {
        return;
    }

    subiendo.value = true;

    router.post(
        `/series/${props.serie.id}/portada`,
        { imagen: elegido },
        {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                subiendo.value = false;

                // Sin esto, elegir el mismo archivo dos veces seguidas no
                // dispara el evento y parece que el botón dejó de andar.
                if (archivo.value) {
                    archivo.value.value = '';
                }
            },
        },
    );
};
</script>

<template>
    <Head :title="serie.titulo" />

    <div class="space-y-6 p-4">
        <Link
            href="/biblioteca"
            class="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
        >
            <ArrowLeft class="size-4" />
            Volver a la biblioteca
        </Link>

        <div class="flex flex-col gap-5 sm:flex-row sm:items-end">
            <!--
                La carátula: el flyer de la carpeta, la imagen embebida en un
                audio, o una que dibujamos nosotros cuando no existe ninguna.
            -->
            <div class="w-40 shrink-0 space-y-2">
                <button
                    type="button"
                    class="relative block aspect-square w-full overflow-hidden rounded-xl border bg-linear-to-br from-primary/25 via-primary/5 to-transparent enabled:cursor-zoom-in"
                    :disabled="!serie.portada"
                    aria-label="Ampliar la carátula"
                    @click="caratulaAbierta = true"
                >
                    <img
                        v-if="serie.portada"
                        :src="serie.portada"
                        alt=""
                        class="size-full object-cover"
                        onerror="this.style.display = 'none'"
                    />
                </button>

                <CaratulaAmpliada
                    v-if="serie.portada"
                    v-model:open="caratulaAbierta"
                    :src="serie.portada"
                    :titulo="serie.titulo"
                />

                <template v-if="esAdmin">
                    <input
                        ref="archivo"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="hidden"
                        @change="subirPortada"
                    />

                    <Button
                        variant="outline"
                        size="sm"
                        class="w-full"
                        :disabled="subiendo"
                        @click="elegirPortada"
                    >
                        <Loader2 v-if="subiendo" class="size-4 animate-spin" />
                        <ImageUp v-else class="size-4" />
                        {{ subiendo ? 'Subiendo…' : 'Cambiar carátula' }}
                    </Button>

                    <p v-if="errors.imagen" class="text-xs text-destructive">
                        {{ errors.imagen }}
                    </p>
                    <p
                        v-else-if="serie.portada_origen === 'generada'"
                        class="text-xs text-muted-foreground"
                    >
                        Esta serie no trae imagen propia: la carátula la
                        dibujamos nosotros.
                    </p>
                </template>
            </div>

            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <Badge v-if="serie.tipo" variant="secondary">
                        {{ etiquetaTipo[serie.tipo] ?? serie.tipo }}
                    </Badge>
                    <Badge v-if="serie.anio" variant="outline">
                        {{ serie.anio }}
                    </Badge>
                    <Badge v-if="serie.idioma === 'en'" variant="outline">
                        Inglés
                    </Badge>
                </div>

                <form
                    v-if="renombrando"
                    class="mt-2 flex max-w-xl flex-wrap gap-2"
                    @submit.prevent="renombrar"
                >
                    <Input
                        v-model="titulo.titulo"
                        class="min-w-0 flex-1"
                        maxlength="200"
                        autofocus
                    />
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="titulo.processing"
                    >
                        Guardar
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        @click="renombrando = false"
                    >
                        Cancelar
                    </Button>
                </form>

                <div v-else class="mt-2 flex items-start gap-2">
                    <h1 class="text-2xl font-semibold">{{ serie.titulo }}</h1>

                    <button
                        v-if="esAdmin"
                        class="mt-1 rounded-md p-1.5 text-muted-foreground hover:bg-accent hover:text-foreground"
                        aria-label="Corregir el título"
                        title="Corregir el título"
                        @click="renombrando = true"
                    >
                        <Pencil class="size-4" />
                    </button>
                </div>

                <p
                    v-if="titulo.errors.titulo"
                    class="mt-1 text-sm text-destructive"
                >
                    {{ titulo.errors.titulo }}
                </p>

                <p
                    v-if="serie.maestros.length"
                    class="mt-1 text-muted-foreground"
                >
                    {{ serie.maestros.map((m) => m.nombre).join(' · ') }}
                </p>

                <p class="mt-2 text-sm text-muted-foreground">
                    {{ pistas.length }}
                    {{ pistas.length === 1 ? 'audio' : 'audios' }}
                    <template v-if="duracion(duracionTotal)">
                        · {{ duracion(duracionTotal) }}
                    </template>
                    · {{ enMegas(pesoTotal) }}
                </p>

                <!--
                    El nombre original de la carpeta, que suele traer sede, semana
                    o el evento completo: datos que el título ya no muestra y que
                    a veces son la única forma de reconocer una grabación.
                    Si el título ya es la carpeta entera, repetirla no suma nada.
                -->
                <p
                    v-if="serie.carpeta && serie.carpeta !== serie.titulo"
                    class="mt-3 font-mono text-xs text-muted-foreground/70"
                >
                    {{ serie.carpeta }}
                </p>
            </div>
        </div>

        <div class="flex flex-wrap justify-end gap-2">
            <Button
                variant="outline"
                size="sm"
                :disabled="!pistas.length || marcandoAlbum"
                :class="albumFavorito && 'border-primary/40 text-primary'"
                :title="
                    albumFavorito
                        ? 'Todo el álbum está en favoritos — tocá para quitarlo'
                        : 'Marcar todas las enseñanzas del álbum como favoritas'
                "
                :aria-label="
                    albumFavorito
                        ? 'Quitar el álbum de favoritos'
                        : 'Marcar el álbum entero como favorito'
                "
                @click="alternarAlbumFavorito"
            >
                <Heart
                    class="size-4"
                    :class="albumFavorito && 'fill-current'"
                />
                Favorito
            </Button>

            <Button
                variant="outline"
                size="sm"
                :disabled="guardandoCarpeta || !pistas.length"
                :class="todaGuardadaOffline && 'border-primary/40 text-primary'"
                :title="
                    todaGuardadaOffline
                        ? 'Guardada en este dispositivo — tocá para quitarla'
                        : 'Guardar toda la carpeta en este dispositivo para escuchar sin conexión'
                "
                :aria-label="
                    todaGuardadaOffline
                        ? 'Quitar la carpeta de este dispositivo'
                        : 'Guardar la carpeta para escuchar sin conexión'
                "
                @click="alternarCarpetaOffline"
            >
                <Loader2 v-if="guardandoCarpeta" class="size-4 animate-spin" />
                <Check v-else-if="todaGuardadaOffline" class="size-4" />
                <Smartphone v-else class="size-4" />

                <template v-if="guardandoCarpeta">
                    Guardando…
                    {{ progresoCarpeta?.hecho ?? 0 }}/{{
                        progresoCarpeta?.total ?? faltanOffline.length
                    }}
                </template>
                <template v-else>Offline</template>
            </Button>
        </div>

        <div v-if="hayTranscripciones" class="space-y-2">
            <div
                class="flex items-center gap-1 rounded-md border bg-background pr-1 shadow-xs focus-within:ring-[3px] focus-within:ring-ring/50"
                :class="!enLinea && 'opacity-60'"
            >
                <Loader2
                    v-if="buscandoEnTextos"
                    class="ml-2.5 size-4 shrink-0 animate-spin text-muted-foreground"
                />
                <Search
                    v-else
                    class="ml-2.5 size-4 shrink-0 text-muted-foreground"
                />
                <input
                    v-model="textoBuscado"
                    type="search"
                    enterkeyhint="search"
                    class="h-9 min-w-0 flex-1 bg-transparent px-1 text-sm outline-none [&::-webkit-search-cancel-button]:hidden"
                    :placeholder="
                        enLinea
                            ? 'Buscar en las transcripciones del álbum…'
                            : 'Sin conexión: la búsqueda necesita internet'
                    "
                    aria-label="Buscar en las transcripciones del álbum"
                    :disabled="!enLinea"
                />
                <button
                    v-if="textoBuscado"
                    type="button"
                    class="rounded p-1.5 hover:bg-accent"
                    aria-label="Borrar la búsqueda"
                    @click="textoBuscado = ''"
                >
                    <X class="size-4" />
                </button>
            </div>

            <p v-if="errorDeBusqueda" class="text-sm text-destructive">
                {{ errorDeBusqueda }}
            </p>
            <p
                v-else-if="resultados !== null"
                class="text-sm text-muted-foreground"
                aria-live="polite"
            >
                <template v-if="resultados.size">
                    Aparece en {{ resultados.size }} de {{ pistas.length }}
                    {{ pistas.length === 1 ? 'audio' : 'audios' }}. Tocá un
                    fragmento para leerlo en el texto.
                </template>
                <template v-else>
                    No aparece en ninguna transcripción de este álbum.
                </template>
            </p>
        </div>

        <div
            v-if="pistasVisibles.length"
            class="divide-y overflow-hidden rounded-xl border"
        >
            <div v-for="{ pista, numero } in pistasVisibles" :key="pista.id">
                <FilaDePista :pista="pista" :cola="pistas" :indice="numero" />

                <!--
                    Los pedazos donde aparece. Cada uno abre el panel con la
                    palabra resaltada y parado en la primera.
                -->
                <div
                    v-if="resultados?.get(pista.id)"
                    class="space-y-1.5 px-3 pb-3 sm:pl-14"
                >
                    <button
                        v-for="(fragmento, j) in resultados.get(pista.id)
                            ?.fragmentos"
                        :key="j"
                        type="button"
                        class="block w-full rounded-md bg-muted/50 px-3 py-2 text-left text-sm leading-relaxed text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        @click="leerDonde(pista)"
                    >
                        <template
                            v-for="(trozo, k) in resaltar(fragmento)"
                            :key="k"
                        >
                            <mark
                                v-if="trozo.n !== null"
                                class="rounded-sm bg-yellow-200 text-inherit dark:bg-yellow-500/40"
                                >{{ trozo.texto }}</mark
                            >
                            <template v-else>{{ trozo.texto }}</template>
                        </template>
                    </button>

                    <p
                        v-if="
                            (resultados.get(pista.id)?.coincidencias ?? 0) >
                            (resultados.get(pista.id)?.fragmentos.length ?? 0)
                        "
                        class="text-xs text-muted-foreground"
                    >
                        {{ resultados.get(pista.id)?.coincidencias }}
                        veces en total
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
