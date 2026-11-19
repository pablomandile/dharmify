<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Heart, Play } from '@lucide/vue';
import { computed, onMounted } from 'vue';
import FilaDePista from '@/components/FilaDePista.vue';
import { Button } from '@/components/ui/button';
import { useOffline } from '@/composables/useOffline';
import { useReproductor } from '@/composables/useReproductor';
import type { FichaDePista } from '@/types/biblioteca';

type Grupo = {
    serieId: number;
    serie: string;
    portada: string | null;
    pistas: FichaDePista[];
};

const props = defineProps<{
    grupos: Grupo[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Favoritos', href: '/favoritos' }],
    },
});

const { revisar } = useOffline();
const { cola, reproducir } = useReproductor();

onMounted(revisar);

const pistas = computed(() => props.grupos.flatMap((g) => g.pistas));

const sumar = (lista: FichaDePista[]) =>
    lista.every((p) => p.duracion_seg)
        ? lista.reduce((suma, p) => suma + (p.duracion_seg ?? 0), 0)
        : null;

const duracionTotal = computed(() => sumar(pistas.value));

const enHoras = (segundos: number | null) => {
    if (!segundos) {
        return null;
    }

    const h = Math.floor(segundos / 3600);
    const m = Math.round((segundos % 3600) / 60);

    return h ? `${h} h ${m} min` : `${m} min`;
};

const escuchar = (lista: FichaDePista[]) => {
    if (!lista.length) {
        return;
    }

    cola.value = lista.map((p) => ({
        id: p.id,
        titulo: p.titulo,
        serie: p.serie,
        serieId: p.serieId,
        en_server: p.en_server,
        en_nube: p.en_nube,
    }));

    reproducir(cola.value[0]);
};
</script>

<template>
    <Head title="Favoritos" />

    <div class="space-y-6 p-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold">Favoritos</h1>
                <p class="text-sm text-muted-foreground">
                    <template v-if="pistas.length">
                        {{ pistas.length }}
                        {{ pistas.length === 1 ? 'enseñanza' : 'enseñanzas' }}
                        en {{ grupos.length }}
                        {{ grupos.length === 1 ? 'álbum' : 'álbumes' }}
                        <template v-if="enHoras(duracionTotal)">
                            · {{ enHoras(duracionTotal) }}
                        </template>
                    </template>
                    <template v-else>
                        Lo que marques con el corazón aparece acá.
                    </template>
                </p>
            </div>

            <Button v-if="pistas.length" @click="escuchar(pistas)">
                <Play class="size-4" />
                Escuchar todo
            </Button>
        </div>

        <div
            v-if="!pistas.length"
            class="rounded-lg border border-dashed p-10 text-center"
        >
            <Heart class="mx-auto size-8 text-muted-foreground/60" />
            <p class="mt-3 text-sm text-muted-foreground">
                Todavía no marcaste ninguna enseñanza.
            </p>
            <p class="mt-1 text-sm text-muted-foreground">
                El corazón está al costado de cada audio, y arriba de cada álbum
                para marcarlo entero.
            </p>
            <Button as-child variant="outline" size="sm" class="mt-4">
                <Link href="/biblioteca">Ir a la biblioteca</Link>
            </Button>
        </div>

        <!--
            Un bloque por álbum, el marcado más recientemente arriba. Adentro,
            las pistas en el orden del álbum, que es como se escuchan.
        -->
        <div v-else class="space-y-4">
            <section
                v-for="grupo in grupos"
                :key="grupo.serieId"
                class="overflow-hidden rounded-xl border"
            >
                <div class="flex items-center gap-3 border-b bg-muted/30 p-3">
                    <div
                        class="size-12 shrink-0 overflow-hidden rounded-lg bg-linear-to-br from-primary/30 to-transparent"
                    >
                        <img
                            v-if="grupo.portada"
                            :src="grupo.portada"
                            alt=""
                            class="size-full object-cover"
                            onerror="this.style.display = 'none'"
                        />
                    </div>

                    <div class="min-w-0 flex-1">
                        <Link
                            :href="`/series/${grupo.serieId}`"
                            class="font-medium hover:text-primary"
                        >
                            {{ grupo.serie }}
                        </Link>

                        <p class="text-xs text-muted-foreground">
                            {{ grupo.pistas.length }}
                            {{ grupo.pistas.length === 1 ? 'audio' : 'audios' }}
                            <template v-if="enHoras(sumar(grupo.pistas))">
                                · {{ enHoras(sumar(grupo.pistas)) }}
                            </template>
                        </p>
                    </div>

                    <Button
                        variant="ghost"
                        size="sm"
                        :aria-label="`Escuchar ${grupo.serie}`"
                        @click="escuchar(grupo.pistas)"
                    >
                        <Play class="size-4" />
                        <span class="hidden sm:inline">Escuchar</span>
                    </Button>
                </div>

                <div class="divide-y">
                    <FilaDePista
                        v-for="pista in grupo.pistas"
                        :key="pista.id"
                        :pista="pista"
                        :cola="grupo.pistas"
                    />
                </div>
            </section>
        </div>
    </div>
</template>
