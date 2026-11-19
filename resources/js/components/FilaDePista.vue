<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import {
    Check,
    Cloud,
    Download,
    FileText,
    HardDrive,
    Heart,
    ListPlus,
    Loader2,
    Pause,
    Play,
    Plus,
    Smartphone,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useOffline } from '@/composables/useOffline';
import { useReproductor } from '@/composables/useReproductor';
import { useTranscripcion } from '@/composables/useTranscripcion';
import type { FichaDePista, ListaBreve } from '@/types/biblioteca';

/**
 * Una enseñanza en una lista.
 *
 * Vive en un componente y no en cada pantalla porque son cuatro las que muestran
 * pistas —la serie, los favoritos, una lista y las descargas— y cada botón que
 * se agregue tendría que copiarse cuatro veces. Ya pasó con la duración.
 */
const props = defineProps<{
    pista: FichaDePista;
    /** Lo que suena después cuando ésta termina. */
    cola: FichaDePista[];
    indice?: number;
    /** En favoritos y en una lista, de qué serie salió cada enseñanza. */
    mostrarSerie?: boolean;
}>();

/*
 * Las listas se buscan acá y no llegan por prop: el menú de "agregar a" cuelga
 * de cada enseñanza, y hacer que cuatro pantallas las pasen hacia abajo es la
 * clase de cableado que después se olvida en la quinta.
 */
const page = usePage();
const listas = computed(() => (page.props.listas ?? []) as ListaBreve[]);

// Para que el administrador pueda subir una transcripción donde todavía no hay.
const esAdmin = computed(() => Boolean(page.props.auth?.esAdmin));

// Renombrada: la prop `cola` es lo que ESTA pantalla quiere que suene después,
// y `colaDelReproductor` es lo que el reproductor tiene cargado ahora. Tenerlas
// con el mismo nombre en el mismo archivo es pedir confundirlas.
const {
    actual,
    sonando,
    avisos,
    enServer,
    cola: colaDelReproductor,
    reproducir,
    alternar,
} = useReproductor();
const { guardadas, progreso, guardar, borrar } = useOffline();
const { abrir: abrirTranscripcion } = useTranscripcion();

const paraReproducir = (p: FichaDePista) => ({
    id: p.id,
    titulo: p.titulo,
    serie: p.serie,
    serieId: p.serieId,
    en_server: p.en_server,
    en_nube: p.en_nube,
});

const tocar = () => {
    colaDelReproductor.value = props.cola.map(paraReproducir);

    if (actual.value?.id === props.pista.id) {
        alternar();

        return;
    }

    reproducir(paraReproducir(props.pista));
};

const esActual = () => actual.value?.id === props.pista.id;
const estaSonando = () => esActual() && sonando.value;
const estaEnServer = () =>
    props.pista.en_server || enServer[props.pista.id] === true;

const trayendo = ref(false);

/*
 * Si el audio sigue en la nube, el enlace de descarga contesta un JSON y eso es
 * lo que se veía en pantalla. Se pregunta, se trae al server y recién entonces
 * se baja.
 */
const bajar = async (e: Event) => {
    if (estaEnServer()) {
        return;
    }

    e.preventDefault();

    if (trayendo.value) {
        return;
    }

    if (!props.pista.en_nube) {
        toast.error('Este audio no está disponible.');

        return;
    }

    if (!confirm('Este audio está en la nube. ¿Descargar de la nube?')) {
        return;
    }

    trayendo.value = true;
    const aviso = toast.loading('Trayendo de la nube…');

    try {
        const res = await fetch(`/pistas/${props.pista.id}/restaurar`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN':
                    document.querySelector<HTMLMetaElement>(
                        'meta[name="csrf-token"]',
                    )?.content ?? '',
                Accept: 'application/json',
            },
        });
        const datos = await res.json();

        if (datos.estado !== 'listo') {
            toast.error(datos.mensaje ?? 'No se pudo traer de la nube.', {
                id: aviso,
            });

            return;
        }

        enServer[props.pista.id] = true;
        toast.dismiss(aviso);
        window.location.href = `/pistas/${props.pista.id}/bajar`;
    } catch {
        toast.error('No se pudo traer de la nube.', { id: aviso });
    } finally {
        trayendo.value = false;
    }
};

const ficha = () => ({
    titulo: props.pista.titulo,
    serie: props.pista.serie,
    serieId: props.pista.serieId,
    portada: props.pista.portada,
    duracion_seg: props.pista.duracion_seg,
    bytes: props.pista.bytes,
});

const enMegas = (bytes: number) => `${Math.round(bytes / 1048576)} MB`;

const duracion = (segundos: number | null) => {
    if (!segundos) {
        return null;
    }

    const h = Math.floor(segundos / 3600);
    const m = Math.round((segundos % 3600) / 60);

    return h ? `${h} h ${m} min` : `${m} min`;
};

/*
 * `preserveScroll` en todo lo que toca el corazón o una lista: sin eso, marcar
 * una enseñanza en el puesto veinte de un retiro devuelve la página al principio
 * y hay que volver a buscar dónde se estaba.
 */
const alternarFavorita = () =>
    router.post(
        `/favoritos/${props.pista.id}`,
        {},
        { preserveScroll: true, preserveState: true },
    );

const agregarA = (listaId: number) =>
    router.post(
        `/listas/${listaId}/pistas`,
        { pista_id: props.pista.id },
        { preserveScroll: true, preserveState: true },
    );

const creando = ref(false);
const nombreNuevo = ref('');

const crearYAgregar = () => {
    if (!nombreNuevo.value.trim()) {
        return;
    }

    router.post(
        '/listas',
        { nombre: nombreNuevo.value.trim(), pista_id: props.pista.id },
        {
            preserveScroll: true,
            onFinish: () => {
                nombreNuevo.value = '';
                creando.value = false;
            },
        },
    );
};
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-x-3 gap-y-1.5 px-3 py-2.5 transition-colors sm:flex-nowrap"
        :class="esActual() ? 'bg-primary/10' : 'hover:bg-accent/40'"
    >
        <button
            class="order-5 grid size-9 shrink-0 place-items-center rounded-full border transition-colors sm:order-0"
            :class="
                esActual()
                    ? 'border-primary bg-primary text-primary-foreground'
                    : 'hover:border-primary hover:text-primary'
            "
            :aria-label="
                estaSonando() ? 'Pausar' : `Reproducir ${pista.titulo}`
            "
            @click="tocar"
        >
            <Loader2
                v-if="avisos[pista.id] === 'Trayendo de la nube…'"
                class="size-4 animate-spin"
            />
            <Pause v-else-if="estaSonando()" class="size-4" />
            <Play v-else class="size-4" />
        </button>

        <span
            v-if="indice !== undefined"
            class="order-1 w-5 shrink-0 text-right text-xs text-muted-foreground tabular-nums sm:order-0"
        >
            {{ indice }}
        </span>

        <button
            class="order-2 min-w-0 flex-1 text-left sm:order-0"
            @click="tocar"
        >
            <p
                class="truncate text-sm"
                :class="esActual() && 'font-medium text-primary'"
            >
                {{ pista.titulo }}
            </p>
            <p class="truncate text-xs text-muted-foreground">
                <template v-if="avisos[pista.id]">
                    {{ avisos[pista.id] }}
                </template>
                <template v-else-if="progreso[pista.id]">
                    Guardando… {{ progreso[pista.id] }}
                </template>
                <!--
                    En celular no entra todo esto junto al título: serie, fecha,
                    duración y peso quedan para pantallas anchas, y la duración
                    sola se repite aparte, al final de la primera línea.
                -->
                <template v-else>
                    <span class="hidden sm:inline">
                        <template v-if="mostrarSerie">
                            {{ pista.serie }} ·
                        </template>
                        <template v-if="pista.grabada_el">
                            {{ pista.grabada_el }} ·
                        </template>
                        <template v-if="duracion(pista.duracion_seg)">
                            {{ duracion(pista.duracion_seg) }} ·
                        </template>
                        {{ enMegas(pista.bytes) }}
                    </span>
                </template>
            </p>
        </button>

        <span
            v-if="!avisos[pista.id] && !progreso[pista.id]"
            class="order-3 shrink-0 text-xs text-muted-foreground tabular-nums sm:hidden"
        >
            {{ duracion(pista.duracion_seg) ?? enMegas(pista.bytes) }}
        </span>

        <!--
            Dónde está el archivo. Cambia lo que pasa al darle play: lo que está
            en el servidor arranca al toque; lo que sólo está en la nube se trae
            primero, y la pastilla pasa a "En el server" sin recargar la página.
        -->
        <span
            class="hidden shrink-0 items-center gap-1 rounded-full border px-2 py-0.5 text-[0.6875rem] sm:inline-flex"
            :class="
                estaEnServer()
                    ? 'border-primary/40 text-primary'
                    : 'text-muted-foreground'
            "
        >
            <HardDrive v-if="estaEnServer()" class="size-3" />
            <Cloud v-else class="size-3" />
            {{ estaEnServer() ? 'En el server' : 'En la nube' }}
        </span>

        <!--
            En celular todos los botones —play incluido— pasan a una segunda
            línea: arriba queda la identificación (número, nombre, duración),
            abajo la acción. Este div vacío fuerza el salto de línea.
        -->
        <div class="order-4 h-0 basis-full sm:hidden"></div>

        <div class="order-6 flex shrink-0 items-center gap-0.5 sm:order-0">
            <button
                class="rounded-md p-2 transition-colors hover:bg-accent"
                :class="
                    pista.favorita
                        ? 'text-primary'
                        : 'text-muted-foreground hover:text-foreground'
                "
                :aria-label="
                    pista.favorita
                        ? 'Quitar de favoritos'
                        : 'Marcar como favorita'
                "
                :title="
                    pista.favorita
                        ? 'Quitar de favoritos'
                        : 'Marcar como favorita'
                "
                @click="alternarFavorita"
            >
                <Heart
                    class="size-4"
                    :class="pista.favorita && 'fill-current'"
                />
            </button>

            <DropdownMenu>
                <DropdownMenuTrigger
                    class="rounded-md p-2 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                    aria-label="Agregar a una lista"
                    title="Agregar a una lista"
                >
                    <ListPlus class="size-4" />
                </DropdownMenuTrigger>

                <DropdownMenuContent align="end" class="w-56">
                    <DropdownMenuLabel>Agregar a una lista</DropdownMenuLabel>

                    <DropdownMenuItem
                        v-for="lista in listas"
                        :key="lista.id"
                        @select="agregarA(lista.id)"
                    >
                        {{ lista.nombre }}
                    </DropdownMenuItem>

                    <DropdownMenuSeparator v-if="listas.length" />

                    <!--
                        El campo se queda abierto al elegir "Lista nueva": si el
                        menú se cerrara habría que volver a abrirlo para escribir,
                        que es justo lo que uno no espera.
                    -->
                    <DropdownMenuItem
                        v-if="!creando"
                        @select="
                            (e: Event) => {
                                e.preventDefault();
                                creando = true;
                            }
                        "
                    >
                        <Plus class="size-4" />
                        Lista nueva…
                    </DropdownMenuItem>

                    <div v-else class="p-1">
                        <input
                            v-model="nombreNuevo"
                            class="w-full rounded-md border bg-background px-2 py-1.5 text-sm"
                            placeholder="Nombre de la lista"
                            autofocus
                            @keydown.enter.prevent="crearYAgregar"
                            @keydown.stop
                        />
                    </div>
                </DropdownMenuContent>
            </DropdownMenu>

            <button
                class="rounded-md p-2 text-muted-foreground hover:bg-accent hover:text-foreground"
                :class="guardadas.has(pista.id) && 'text-primary'"
                :title="
                    guardadas.has(pista.id)
                        ? 'Guardado en este dispositivo — tocá para quitarlo'
                        : 'Guardar en este dispositivo para escuchar sin conexión'
                "
                :aria-label="
                    guardadas.has(pista.id)
                        ? 'Quitar de este dispositivo'
                        : 'Guardar para escuchar sin conexión'
                "
                @click="
                    guardadas.has(pista.id)
                        ? borrar(pista.id)
                        : guardar(pista.id, ficha())
                "
            >
                <Check v-if="guardadas.has(pista.id)" class="size-4" />
                <Smartphone v-else class="size-4" />
            </button>

            <button
                v-if="pista.transcripcion || esAdmin"
                class="rounded-md p-2 hover:bg-accent hover:text-foreground"
                :class="
                    pista.transcripcion
                        ? 'text-muted-foreground'
                        : 'text-muted-foreground/40'
                "
                :title="
                    pista.transcripcion
                        ? 'Leer la transcripción'
                        : 'Todavía no tiene transcripción — tocá para subir una'
                "
                :aria-label="
                    pista.transcripcion
                        ? 'Leer la transcripción'
                        : 'Subir una transcripción'
                "
                @click="abrirTranscripcion(pista.id, pista.titulo)"
            >
                <FileText class="size-4" />
            </button>

            <a
                :href="`/pistas/${pista.id}/bajar`"
                class="rounded-md p-2 text-muted-foreground hover:bg-accent hover:text-foreground"
                title="Descargar el audio"
                aria-label="Descargar"
                @click="bajar"
            >
                <Download class="size-4" />
            </a>

            <!-- Lo que sólo tiene sentido en una pantalla: quitar de la lista,
                 subirla o bajarla. -->
            <slot name="acciones" />
        </div>
    </div>
</template>
