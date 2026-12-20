<script setup lang="ts">
import { ChevronRight, Folder, Music } from '@lucide/vue';
import { computed, nextTick, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/**
 * Navega las carpetas de OneDrive para elegir la de una fuente, en vez de
 * escribir la ruta a mano. Es el explorador de Puya, pero acá lo que se elige
 * es la carpeta raíz: cada subcarpeta de la elegida va a ser una serie.
 */

type Carpeta = { nombre: string; ruta: string };

type Respuesta = {
    ruta: string;
    variasRaices: boolean;
    migas: Carpeta[];
    carpetas: Carpeta[];
    audios: number;
    error: string | null;
};

const props = defineProps<{
    tipo: 'rclone' | 'local';
    /** Dónde arrancar: la ruta que ya estaba escrita, si hay. */
    desde?: string;
}>();

const emit = defineEmits<{
    elegir: [carpeta: Carpeta];
    cancelar: [];
}>();

const datos = ref<Respuesta | null>(null);
const cargando = ref(false);
const lista = ref<HTMLUListElement | null>(null);

/*
 * Con rclone cada carpeta tarda unos segundos. Si se toca otra antes de que
 * llegue la anterior, la respuesta vieja no tiene que pisar a la nueva.
 */
let pedido = 0;

const abrir = async (ruta: string) => {
    const este = ++pedido;
    cargando.value = true;

    const query = new URLSearchParams({ tipo: props.tipo, ruta });

    try {
        const res = await fetch(`/settings/fuentes/explorar?${query}`, {
            headers: { Accept: 'application/json' },
        });

        if (este !== pedido) {
            return;
        }

        if (res.status === 422 && ruta !== '') {
            // Lo que estaba escrito no es una ruta explorable: desde el inicio.
            return abrir('');
        }

        datos.value = res.ok
            ? ((await res.json()) as Respuesta)
            : {
                  ruta,
                  variasRaices: false,
                  migas: [],
                  carpetas: [],
                  audios: 0,
                  error: `No se pudo abrir la carpeta (error ${res.status}).`,
              };

        // La lista es la misma: sin esto, la carpeta nueva abre a la altura
        // donde se tocó la anterior, con las primeras fuera de vista.
        await nextTick();
        lista.value?.scrollTo({ top: 0 });
    } catch {
        if (este === pedido) {
            datos.value = {
                ruta,
                variasRaices: false,
                migas: [],
                carpetas: [],
                audios: 0,
                error: 'No hay conexión con el servidor.',
            };
        }
    } finally {
        if (este === pedido) {
            cargando.value = false;
        }
    }
};

onMounted(() => abrir(props.desde ?? ''));

/** En la lista de inicios (varios remotos) no hay carpeta que elegir todavía. */
const enUnaCarpeta = computed(() => !!datos.value?.ruta);

const nombreActual = computed(() => datos.value?.migas.at(-1)?.nombre ?? '');

const usar = () => {
    if (datos.value?.ruta) {
        emit('elegir', { ruta: datos.value.ruta, nombre: nombreActual.value });
    }
};
</script>

<template>
    <div class="space-y-3 rounded-md border bg-muted/20 p-3">
        <nav
            class="flex min-h-6 flex-wrap items-center gap-1 text-sm"
            aria-label="Carpeta actual"
        >
            <template v-if="datos?.variasRaices">
                <button
                    type="button"
                    class="rounded px-1.5 py-0.5 hover:bg-muted"
                    :class="{ 'font-medium': !datos.ruta }"
                    @click="abrir('')"
                >
                    Inicio
                </button>
                <ChevronRight
                    v-if="datos.migas.length"
                    class="size-4 shrink-0 text-muted-foreground"
                />
            </template>
            <template v-for="(m, i) in datos?.migas ?? []" :key="m.ruta">
                <ChevronRight
                    v-if="i > 0"
                    class="size-4 shrink-0 text-muted-foreground"
                />
                <button
                    type="button"
                    class="min-w-0 rounded px-1.5 py-0.5 break-all hover:bg-muted"
                    :class="{ 'font-medium': m.ruta === datos?.ruta }"
                    @click="abrir(m.ruta)"
                >
                    {{ m.nombre }}
                </button>
            </template>
            <Spinner v-if="cargando" class="ml-1 text-muted-foreground" />
        </nav>

        <div v-if="datos?.error" class="space-y-2">
            <p
                class="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm wrap-break-word text-destructive"
            >
                {{ datos.error }}
            </p>
            <Button
                v-if="datos.ruta"
                type="button"
                variant="outline"
                size="sm"
                :disabled="cargando"
                @click="abrir('')"
            >
                Volver al inicio
            </Button>
        </div>

        <p
            v-else-if="!datos && cargando"
            class="py-6 text-center text-sm text-muted-foreground"
        >
            Leyendo las carpetas…
        </p>

        <template v-else-if="datos">
            <ul
                v-if="datos.carpetas.length"
                ref="lista"
                class="max-h-64 divide-y overflow-y-auto rounded-md border bg-background"
                :class="{ 'opacity-60': cargando }"
            >
                <li v-for="c in datos.carpetas" :key="c.ruta">
                    <button
                        type="button"
                        class="flex min-h-11 w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-muted"
                        :disabled="cargando"
                        @click="abrir(c.ruta)"
                    >
                        <Folder class="size-4 shrink-0 text-muted-foreground" />
                        <span class="min-w-0 flex-1 wrap-break-word">{{
                            c.nombre
                        }}</span>
                        <ChevronRight
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                    </button>
                </li>
            </ul>

            <p
                v-else
                class="rounded-md border border-dashed p-4 text-center text-sm text-muted-foreground"
            >
                No hay subcarpetas acá.
            </p>

            <p
                v-if="enUnaCarpeta"
                class="flex items-start gap-2 text-xs text-muted-foreground"
            >
                <Music class="mt-0.5 size-3.5 shrink-0" />
                <span>
                    <template v-if="datos.carpetas.length">
                        {{ datos.carpetas.length }}
                        {{
                            datos.carpetas.length === 1
                                ? 'subcarpeta: sería una serie'
                                : 'subcarpetas: cada una sería una serie'
                        }}.
                    </template>
                    <template v-if="datos.audios">
                        {{ datos.audios }}
                        {{
                            datos.audios === 1
                                ? 'audio suelto'
                                : 'audios sueltos'
                        }}
                        en esta carpeta.
                    </template>
                    <template v-if="!datos.carpetas.length && !datos.audios">
                        Esta carpeta no tiene audios ni subcarpetas.
                    </template>
                </span>
            </p>
        </template>

        <div class="flex flex-wrap justify-end gap-2">
            <Button
                type="button"
                variant="ghost"
                size="sm"
                @click="emit('cancelar')"
            >
                Cancelar
            </Button>
            <Button
                type="button"
                size="sm"
                :disabled="!enUnaCarpeta || cargando"
                @click="usar"
            >
                Usar esta carpeta
            </Button>
        </div>
    </div>
</template>
