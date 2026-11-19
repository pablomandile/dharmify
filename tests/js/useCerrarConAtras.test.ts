import { describe, expect, it, vi } from 'vitest';
import { nextTick, ref } from 'vue';

/**
 * El Atrás del celular con un diálogo abierto.
 *
 * Lo que se cuida: que cierre el diálogo SIN que Inertia se entere —si se
 * entera, vuelve a montar la página y se pierde el scroll—, y que cerrar con
 * la X no deje una entrada de más en el historial.
 */
const navegaciones: Array<() => void> = [];

vi.mock('@inertiajs/vue3', () => ({
    router: {
        on: (_evento: string, fn: () => void) => {
            navegaciones.push(fn);

            return () => {};
        },
    },
}));

/*
 * jsdom recorre el historial en una tarea aparte. No se puede esperar el
 * `popstate` con un listener propio: el que se prueba corta la propagación,
 * que es justamente lo que se quiere comprobar.
 */
const esperarAlHistorial = async () => {
    await new Promise((listo) => setTimeout(listo, 30));
    await nextTick();
};

/** El `popstate` que llega después de un Atrás, como lo ve Inertia. */
const atrasYEsperar = async () => {
    const vistoPorInertia = vi.fn();
    window.addEventListener('popstate', vistoPorInertia);

    window.history.back();
    await esperarAlHistorial();

    window.removeEventListener('popstate', vistoPorInertia);

    return vistoPorInertia;
};

const cargar = async () => {
    vi.resetModules();
    navegaciones.length = 0;

    const { useCerrarConAtras } =
        await import('@/composables/useCerrarConAtras');

    return useCerrarConAtras;
};

describe('useCerrarConAtras', () => {
    it('el Atrás cierra el diálogo y no le llega a Inertia', async () => {
        const useCerrarConAtras = await cargar();
        const abierto = ref(false);
        useCerrarConAtras(abierto);

        const antes = window.history.length;
        abierto.value = true;
        await nextTick();
        expect(window.history.length).toBe(antes + 1);

        const vistoPorInertia = await atrasYEsperar();

        expect(abierto.value).toBe(false);
        expect(vistoPorInertia).not.toHaveBeenCalled();
    });

    it('cerrar con la X consume la entrada que agregó', async () => {
        const useCerrarConAtras = await cargar();
        const abierto = ref(false);
        useCerrarConAtras(abierto);

        abierto.value = true;
        await nextTick();

        const vistoPorInertia = vi.fn();
        window.addEventListener('popstate', vistoPorInertia);

        abierto.value = false;
        await esperarAlHistorial();

        window.removeEventListener('popstate', vistoPorInertia);
        expect(vistoPorInertia).not.toHaveBeenCalled();
    });

    it('si se navegó con el panel abierto, cerrarlo no deshace la navegación', async () => {
        const useCerrarConAtras = await cargar();
        const abierto = ref(false);
        useCerrarConAtras(abierto);

        abierto.value = true;
        await nextTick();

        const atras = vi.spyOn(window.history, 'back');
        window.history.pushState({}, '', '/pistas/7/transcripcion');
        navegaciones.forEach((fn) => fn());

        abierto.value = false;
        await nextTick();

        expect(atras).not.toHaveBeenCalled();
        atras.mockRestore();
    });
});
