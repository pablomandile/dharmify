<script setup lang="ts">
import { ChevronDown, ChevronUp, Search, X } from '@lucide/vue';
import { computed, watch } from 'vue';
import { MINIMO } from '@/lib/buscarEnTexto';

/**
 * Buscar dentro de la transcripción que se está leyendo.
 *
 * Como el buscar de un navegador: escribís, se resaltan todas, y con las
 * flechas (o Enter / Shift+Enter) se salta de una a la otra. Busca sobre el
 * texto que ya está cargado, así que anda también sin conexión.
 */
const props = defineProps<{
    /** Cuántas coincidencias encontró el texto. */
    total: number;
}>();

const termino = defineModel<string>({ default: '' });
const actual = defineModel<number>('actual', { default: 0 });

// Una búsqueda nueva arranca siempre por la primera.
watch(termino, () => (actual.value = 0));

const buscando = computed(() => termino.value.trim().length >= MINIMO);

const siguiente = () => {
    if (props.total) {
        actual.value = (actual.value + 1) % props.total;
    }
};

const anterior = () => {
    if (props.total) {
        actual.value = (actual.value - 1 + props.total) % props.total;
    }
};

const alTeclear = (evento: KeyboardEvent) => {
    if (evento.key === 'Enter') {
        evento.preventDefault();

        if (evento.shiftKey) {
            anterior();
        } else {
            siguiente();
        }
    }

    if (evento.key === 'Escape' && termino.value) {
        // Sin esto, Esc además cierra el panel entero.
        evento.stopPropagation();
        termino.value = '';
    }
};
</script>

<template>
    <div
        class="flex items-center gap-1 rounded-md border bg-background pr-1 shadow-xs focus-within:ring-[3px] focus-within:ring-ring/50"
    >
        <Search class="ml-2.5 size-4 shrink-0 text-muted-foreground" />

        <input
            v-model="termino"
            type="search"
            enterkeyhint="search"
            class="h-9 min-w-0 flex-1 bg-transparent px-1 text-sm outline-none [&::-webkit-search-cancel-button]:hidden"
            placeholder="Buscar en el texto…"
            aria-label="Buscar en el texto"
            @keydown="alTeclear"
        />

        <template v-if="buscando">
            <span
                class="shrink-0 px-1 text-xs text-muted-foreground tabular-nums"
                aria-live="polite"
            >
                <template v-if="total"
                    >{{ actual + 1 }} de {{ total }}</template
                >
                <template v-else>Sin resultados</template>
            </span>

            <button
                type="button"
                class="rounded p-1.5 hover:bg-accent disabled:opacity-40"
                :disabled="!total"
                aria-label="Coincidencia anterior"
                @click="anterior"
            >
                <ChevronUp class="size-4" />
            </button>
            <button
                type="button"
                class="rounded p-1.5 hover:bg-accent disabled:opacity-40"
                :disabled="!total"
                aria-label="Coincidencia siguiente"
                @click="siguiente"
            >
                <ChevronDown class="size-4" />
            </button>
        </template>

        <button
            v-if="termino"
            type="button"
            class="rounded p-1.5 hover:bg-accent"
            aria-label="Borrar la búsqueda"
            @click="termino = ''"
        >
            <X class="size-4" />
        </button>
    </div>
</template>
