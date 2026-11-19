<script setup lang="ts">
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useCerrarConAtras } from '@/composables/useCerrarConAtras';

/**
 * La carátula en grande.
 *
 * Las miniaturas son de 160 px y muchos flyers traen fechas, sede y nombres en
 * letra chica que así no se leen. Se cierra con la X, tocando afuera, con Esc
 * o con el Atrás del celular.
 */
defineProps<{
    src: string;
    titulo: string;
}>();

const abierto = defineModel<boolean>('open', { default: false });

useCerrarConAtras(abierto);
</script>

<template>
    <Dialog v-model:open="abierto">
        <DialogContent
            class="w-auto max-w-[calc(100%-2rem)] gap-0 overflow-hidden border-0 bg-transparent p-0 shadow-none sm:max-w-[min(90vw,48rem)] [&>[data-slot=dialog-close]]:top-2 [&>[data-slot=dialog-close]]:right-2 [&>[data-slot=dialog-close]]:rounded-full [&>[data-slot=dialog-close]]:bg-black/60 [&>[data-slot=dialog-close]]:p-2 [&>[data-slot=dialog-close]]:text-white [&>[data-slot=dialog-close]]:opacity-100 [&>[data-slot=dialog-close]_svg]:size-5"
        >
            <DialogTitle class="sr-only">Carátula de {{ titulo }}</DialogTitle>
            <DialogDescription class="sr-only">
                La carátula en tamaño grande.
            </DialogDescription>

            <img
                :src="src"
                :alt="`Carátula de ${titulo}`"
                class="max-h-[80vh] w-full rounded-lg object-contain"
            />
        </DialogContent>
    </Dialog>
</template>
