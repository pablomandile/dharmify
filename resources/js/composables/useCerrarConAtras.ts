import { router } from '@inertiajs/vue3';
import type { Ref } from 'vue';
import { watch } from 'vue';

/**
 * Que el Atrás del celular cierre el diálogo o el panel abierto, y no la app.
 *
 * Instalada como app, la pantalla no tiene barra de direcciones y el Atrás de
 * Android es la forma natural de "salir" de una carátula ampliada. Sin esto,
 * ese Atrás va a la pantalla anterior —o sale de la app si no había ninguna—
 * con el diálogo todavía abierto encima.
 *
 * Cómo: al abrir se agrega una entrada al historial, copia de la actual (misma
 * URL, mismo estado de Inertia). El Atrás consume esa entrada y acá se cierra
 * el overlay. Al cerrar con la X se hace el `history.back()` que la consume.
 */
type Abierto = { cerrar: () => void; url: string };

const pila: Abierto[] = [];

/** Los `popstate` que dispara nuestro propio `history.back()` al cerrar. */
let propios = 0;

let instalado = false;

/*
 * Qué entradas del historial son copias puestas por un overlay.
 *
 * La marca `overlay` en el estado no alcanza sola: cuando Inertia guarda la
 * posición del scroll reescribe el estado entero y la borra. Donde existe la
 * Navigation API (Chrome, también el de Android) la clave de la entrada
 * sobrevive a eso, y es la que se usa.
 */
type ConNavegacion = { navigation?: { currentEntry?: { key: string } | null } };

const copias = new Set<string>();

const claveActual = () =>
    (window as unknown as ConNavegacion).navigation?.currentEntry?.key;

const esCopia = () => {
    const clave = claveActual();

    return (
        Boolean(window.history.state?.overlay) ||
        (clave !== undefined && copias.has(clave))
    );
};

const recordarCopia = () => {
    const clave = claveActual();

    if (clave !== undefined) {
        copias.add(clave);
    }
};

/*
 * Con `capture: true`: sobre `window`, los listeners de captura corren antes
 * que los demás, y entre los demás está el de Inertia. Si Inertia ve el
 * `popstate`, vuelve a montar la página —se pierde el scroll y se dispara
 * `navigate`, que cierra el panel de transcripción—. Cortándolo acá, el Atrás
 * sólo cierra el overlay.
 */
const alVolver = (evento: PopStateEvent) => {
    if (propios > 0) {
        propios--;
        evento.stopImmediatePropagation();

        return;
    }

    const ultimo = pila.pop();

    if (!ultimo) {
        return;
    }

    evento.stopImmediatePropagation();
    ultimo.cerrar();
};

const instalar = () => {
    if (instalado || typeof window === 'undefined') {
        return;
    }

    instalado = true;
    window.addEventListener('popstate', alVolver, { capture: true });

    /*
     * Navegar a otra pantalla con algo abierto (el botón "Pantalla completa"
     * del panel, un link del menú) deja la entrada atrás en el historial. Esa
     * entrada ya no es nuestra: es una copia válida de la pantalla anterior y
     * el Atrás la tiene que tratar como tal. Si al cerrar se hiciera el
     * `history.back()`, se desharía la navegación recién hecha.
     */
    router.on('navigate', () => {
        for (let i = pila.length - 1; i >= 0; i--) {
            if (pila[i].url !== window.location.href) {
                pila.splice(i, 1);
            }
        }
    });
};

export function useCerrarConAtras(abierto: Ref<boolean>) {
    instalar();

    const entrada: Abierto = {
        cerrar: () => (abierto.value = false),
        url: '',
    };

    watch(abierto, (ahora) => {
        const i = pila.indexOf(entrada);

        if (ahora && i === -1) {
            entrada.url = window.location.href;
            pila.push(entrada);

            /*
             * Si la entrada actual ya es una copia que dejó un overlay anterior
             * —se volvió de la pantalla completa y el panel se reabre—, se
             * reutiliza en vez de apilar otra: si no, hacen falta dos Atrás
             * para salir de la pantalla.
             */
            const estado = { ...(window.history.state ?? {}), overlay: true };

            if (esCopia()) {
                window.history.replaceState(estado, '');
            } else {
                window.history.pushState(estado, '');
            }

            recordarCopia();

            return;
        }

        // Se cerró con la X, Esc o tocando afuera: consumir nuestra entrada.
        if (!ahora && i !== -1) {
            pila.splice(i, 1);
            propios++;
            window.history.back();
        }
    });
}
