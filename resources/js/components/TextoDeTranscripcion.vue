<script setup lang="ts">
import { computed, nextTick, useTemplateRef, watch } from 'vue';
import type { Marca } from '@/composables/useTranscripcion';
import type { Trozo } from '@/lib/buscarEnTexto';
import { partir, terminoValido } from '@/lib/buscarEnTexto';

/**
 * El texto de una transcripción, en párrafos legibles.
 *
 * Lo usan el panel lateral y la pantalla completa, que muestran exactamente lo
 * mismo con distinto ancho.
 */
const props = defineProps<{
    texto: string | null;
    marcas: Marca[] | null;
    /** Lo que se busca: se resalta donde aparece. */
    buscar?: string;
    /** Cuál de las coincidencias es la actual, contando desde 0. */
    actual?: number;
}>();

const emit = defineEmits<{
    /** Cuántas veces aparece lo buscado, para el "3 de 12" del buscador. */
    coincidencias: [total: number];
}>();

/**
 * Desde qué silencio entre dos líneas se corta el párrafo.
 *
 * El mismo criterio que usa el servidor al aplanar el texto. Está acá otra vez
 * porque cuando hay marcas el texto se dibuja desde ellas y no desde la versión
 * aplanada: es lo que deja cada línea en su propio <span> con el segundo en que
 * se dice, y lo que va a hacer que resaltar al ritmo del audio sea agregar una
 * clase en vez de andar contando caracteres.
 */
const PAUSA = 2;

/** Con marcas, párrafos de líneas; sin marcas, párrafos de texto pelado. */
const parrafos = computed<Marca[][]>(() => {
    if (!props.marcas?.length) {
        return [];
    }

    const armados: Marca[][] = [];
    let actual: Marca[] = [];
    let finAnterior: number | null = null;

    for (const marca of props.marcas) {
        if (
            actual.length &&
            finAnterior !== null &&
            marca.inicio - finAnterior > PAUSA
        ) {
            armados.push(actual);
            actual = [];
        }

        actual.push(marca);
        finAnterior = marca.fin;
    }

    if (actual.length) {
        armados.push(actual);
    }

    return armados;
});

const sueltos = computed(() =>
    (props.texto ?? '').split(/\n{2,}/).filter((p) => p.trim() !== ''),
);

const termino = computed(() => terminoValido(props.buscar));

/*
 * Todo partido en trozos de una sola pasada, con la numeración corriendo de
 * un pedazo al siguiente: la coincidencia 7 es la séptima del texto entero, no
 * la séptima de su párrafo.
 */
const armado = computed(() => {
    let n = 0;

    const conMarcas = parrafos.value.map((parrafo) =>
        parrafo.map((marca) => {
            const { trozos, siguiente } = partir(marca.texto, termino.value, n);
            n = siguiente;

            return { inicio: marca.inicio, trozos };
        }),
    );

    const sinMarcas: Trozo[][] = conMarcas.length
        ? []
        : sueltos.value.map((parrafo) => {
              const { trozos, siguiente } = partir(parrafo, termino.value, n);
              n = siguiente;

              return trozos;
          });

    return { conMarcas, sinMarcas, total: n };
});

watch(
    () => armado.value.total,
    (total) => emit('coincidencias', total),
    { immediate: true },
);

const raiz = useTemplateRef<HTMLElement>('raiz');

/*
 * Llevar la coincidencia actual a la vista. En el panel el que scrollea es el
 * cuerpo del panel y en la pantalla completa la página: `scrollIntoView` busca
 * solo el contenedor que corresponde.
 */
watch(
    () => [props.actual, termino.value] as const,
    async ([actual]) => {
        if (actual === undefined || !termino.value) {
            return;
        }

        await nextTick();

        raiz.value
            ?.querySelector(`[data-coincidencia="${actual}"]`)
            ?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    },
    // Al abrir con la palabra ya puesta (desde la búsqueda del álbum).
    { immediate: true },
);

const claseDe = (n: number) =>
    n === props.actual
        ? 'rounded-sm bg-orange-300 text-inherit ring-2 ring-orange-400 dark:bg-orange-500/60'
        : 'rounded-sm bg-yellow-200 text-inherit dark:bg-yellow-500/40';
</script>

<template>
    <!--
        `leading-relaxed` y el ancho acotado no son adorno: esto se lee de
        corrido durante una charla de dos horas.
    -->
    <div ref="raiz" class="space-y-4 text-sm leading-relaxed">
        <template v-if="armado.conMarcas.length">
            <p v-for="(parrafo, i) in armado.conMarcas" :key="i">
                <span
                    v-for="linea in parrafo"
                    :key="linea.inicio"
                    :data-inicio="linea.inicio"
                >
                    <template v-for="(trozo, j) in linea.trozos" :key="j">
                        <mark
                            v-if="trozo.n !== null"
                            :data-coincidencia="trozo.n"
                            :class="claseDe(trozo.n)"
                            >{{ trozo.texto }}</mark
                        >
                        <template v-else>{{ trozo.texto }}</template>
                    </template>
                    <!--
                        El espacio entre una línea y la siguiente. Antes lo ponía
                        el blanco alrededor de {{ }}, que Vue borra en cuanto el
                        contenido es una lista de elementos.
                    -->
                    {{ ' ' }}
                </span>
            </p>
        </template>

        <template v-else>
            <p
                v-for="(parrafo, i) in armado.sinMarcas"
                :key="i"
                class="whitespace-pre-line"
            >
                <template v-for="(trozo, j) in parrafo" :key="j">
                    <mark
                        v-if="trozo.n !== null"
                        :data-coincidencia="trozo.n"
                        :class="claseDe(trozo.n)"
                        >{{ trozo.texto }}</mark
                    >
                    <template v-else>{{ trozo.texto }}</template>
                </template>
            </p>
        </template>
    </div>
</template>
