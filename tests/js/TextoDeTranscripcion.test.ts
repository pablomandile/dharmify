import { describe, expect, it, vi } from 'vitest';
import { createApp, nextTick } from 'vue';
import TextoDeTranscripcion from '@/components/TextoDeTranscripcion.vue';

/**
 * El texto con lo buscado resaltado.
 *
 * Partir cada línea en trozos para meter los <mark> cambia cómo Vue trata los
 * espacios: lo que se cuida acá es que las líneas sigan separadas entre sí y
 * que el conteo llegue al buscador.
 */
const montar = (props: Record<string, unknown>) => {
    const contenedor = document.createElement('div');
    document.body.appendChild(contenedor);
    createApp(TextoDeTranscripcion, props).mount(contenedor);

    return contenedor;
};

const marcas = [
    { inicio: 0, fin: 2, texto: 'Buenas tardes.' },
    { inicio: 2.5, fin: 5, texto: 'Hoy hablamos de compasión.' },
];

describe('TextoDeTranscripcion', () => {
    it('las líneas no quedan pegadas una con la otra', async () => {
        const contenedor = montar({ texto: null, marcas });
        await nextTick();

        expect(contenedor.textContent?.replace(/\s+/g, ' ').trim()).toBe(
            'Buenas tardes. Hoy hablamos de compasión.',
        );
    });

    it('resalta lo buscado y avisa cuántas veces aparece', async () => {
        Element.prototype.scrollIntoView = vi.fn();
        const alContar = vi.fn();

        const contenedor = montar({
            texto: null,
            marcas,
            buscar: 'COMPASION',
            actual: 0,
            onCoincidencias: alContar,
        });
        await nextTick();

        const resaltados = contenedor.querySelectorAll('mark');
        expect(resaltados).toHaveLength(1);
        expect(resaltados[0].textContent).toBe('compasión');
        expect(alContar).toHaveBeenLastCalledWith(1);
    });

    it('sin marcas de tiempo también busca, en el texto pelado', async () => {
        const alContar = vi.fn();

        montar({
            texto: 'Primer párrafo con vacuidad.\n\nSegundo, también vacuidad.',
            marcas: null,
            buscar: 'vacuidad',
            onCoincidencias: alContar,
        });
        await nextTick();

        expect(alContar).toHaveBeenLastCalledWith(2);
    });
});
