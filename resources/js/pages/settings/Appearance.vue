<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import SelectorTamanioTexto from '@/components/SelectorTamanioTexto.vue';
import { edit } from '@/routes/appearance';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Apariencia',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Apariencia" />

    <h1 class="sr-only">Configuración de apariencia</h1>

    <!--
        El tamaño de letra va primero: es a lo que viene la mayoría de quien
        abre esta pantalla.
    -->
    <div class="space-y-6">
        <Heading
            variant="small"
            title="Tamaño de la letra"
            description="Se guarda en tu cuenta: te sigue a cualquier dispositivo"
        />
        <SelectorTamanioTexto />
    </div>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Apariencia"
            description="Elegí cómo se ve la app"
        />
        <AppearanceTabs />
    </div>
</template>
