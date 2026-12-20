import { router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import { toast } from 'vue-sonner';

type Tanda = {
    con_imagen?: number;
    dibujadas?: number;
    faltan: number;
    ocupado?: boolean;
    error?: string;
};

const esperar = (ms: number) =>
    new Promise((resolver) => setTimeout(resolver, ms));

/**
 * Pide tandas de carátulas hasta que no falte ninguna.
 *
 * Cada tanda trabaja unos 20 segundos en el servidor y contesta cuántas
 * faltan: así ningún pedido se acerca al límite de tiempo del hosting, y no
 * hace falta ni cola ni cron. Si se sale de la pantalla, se corta; lo hecho
 * queda hecho y la próxima vez sigue desde ahí.
 */
export function useCompletarPortadas(pendientesIniciales: () => number) {
    const trabajando = ref(false);
    const conImagen = ref(0);
    const dibujadas = ref(0);
    const faltan = ref(pendientesIniciales());
    const error = ref<string | null>(null);

    let detenido = false;

    const hechas = computed(() => conImagen.value + dibujadas.value);
    const total = computed(() => hechas.value + faltan.value);

    const tanda = async (): Promise<{
        status: number;
        datos: Tanda | null;
    }> => {
        const res = await fetch('/biblioteca/portadas', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN':
                    document.querySelector<HTMLMetaElement>(
                        'meta[name="csrf-token"]',
                    )?.content ?? '',
                Accept: 'application/json',
            },
        });

        return {
            status: res.status,
            datos: (await res.json().catch(() => null)) as Tanda | null,
        };
    };

    const iniciar = async () => {
        if (trabajando.value) {
            return;
        }

        trabajando.value = true;
        detenido = false;
        error.value = null;
        conImagen.value = 0;
        dibujadas.value = 0;
        faltan.value = pendientesIniciales();

        try {
            while (!detenido) {
                const { status, datos } = await tanda();

                if (status === 429) {
                    await esperar(10000);

                    continue;
                }

                if (status !== 200 || !datos) {
                    error.value =
                        datos?.error ??
                        `El servidor no pudo seguir (error ${status}).`;

                    break;
                }

                faltan.value = datos.faltan;

                if (datos.ocupado) {
                    // Otra pestaña está con una tanda: se espera su turno.
                    await esperar(5000);

                    continue;
                }

                const esta = (datos.con_imagen ?? 0) + (datos.dibujadas ?? 0);
                conImagen.value += datos.con_imagen ?? 0;
                dibujadas.value += datos.dibujadas ?? 0;

                if (datos.faltan === 0) {
                    toast.success(
                        `Listo: ${conImagen.value} carátulas encontradas y ${dibujadas.value} dibujadas.`,
                    );

                    break;
                }

                if (esta === 0) {
                    // No debería pasar: cada tanda resuelve al menos una.
                    error.value =
                        'Una tanda no avanzó. Probá de nuevo en un rato.';

                    break;
                }
            }
        } catch {
            error.value =
                'Se cortó la conexión. Lo hecho quedó guardado: podés seguir cuando vuelva.';
        } finally {
            trabajando.value = false;

            // Si se salió de la pantalla, no hay nada que refrescar.
            if (!detenido) {
                router.reload({ only: ['portadasPendientes'] });
            }
        }
    };

    const detener = () => {
        detenido = true;
    };

    onBeforeUnmount(detener);

    return {
        trabajando,
        conImagen,
        dibujadas,
        faltan,
        hechas,
        total,
        error,
        iniciar,
        detener,
    };
}
