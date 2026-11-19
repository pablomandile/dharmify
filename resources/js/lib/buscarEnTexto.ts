/**
 * Buscar una palabra en un texto sin que importen mayúsculas ni tildes.
 *
 * Quien busca "compasion" en el celular no le pone la tilde, y el texto dice
 * "compasión". Las dos tienen que coincidir, y el resaltado tiene que caer
 * sobre el texto original, con su tilde.
 *
 * Por eso se normaliza carácter por carácter y no el texto entero: así cada
 * posición del normalizado es la misma posición en el original, y se puede
 * cortar el original donde cayó la coincidencia. Normalizar todo de una (NFD y
 * borrar las marcas) acorta el texto y corre todas las posiciones.
 */
export const normalizar = (texto: string): string => {
    let salida = '';

    for (let i = 0; i < texto.length; i++) {
        const original = texto[i];
        const base = original
            .normalize('NFD')
            .replace(/[̀-ͯ]/g, '')
            .toLowerCase();

        // Lo que no queda en un solo carácter (raro: ligaduras, la İ turca)
        // se deja como estaba, para no romper la correspondencia.
        salida += base.length === 1 ? base : original;
    }

    return salida;
};

/** Desde cuántos caracteres se busca: con uno solo se pinta todo el texto. */
export const MINIMO = 2;

export const terminoValido = (termino: string | null | undefined): string => {
    const limpio = normalizar((termino ?? '').trim());

    return limpio.length >= MINIMO ? limpio : '';
};

export type Trozo = {
    texto: string;
    /** El número de coincidencia, contando desde 0; null si no coincide. */
    n: number | null;
};

/**
 * Parte un texto en trozos que coinciden y trozos que no.
 *
 * `desde` es el número que lleva la primera coincidencia de este texto: una
 * transcripción se dibuja en cientos de pedazos y la numeración tiene que
 * seguir de uno al otro para poder saltar "a la 7 de 12".
 *
 * @param termino ya normalizado (ver `terminoValido`)
 */
export const partir = (
    texto: string,
    termino: string,
    desde = 0,
): { trozos: Trozo[]; siguiente: number } => {
    if (!termino) {
        return { trozos: [{ texto, n: null }], siguiente: desde };
    }

    const normal = normalizar(texto);
    const trozos: Trozo[] = [];
    let n = desde;
    let cursor = 0;
    let donde = normal.indexOf(termino);

    while (donde !== -1) {
        if (donde > cursor) {
            trozos.push({ texto: texto.slice(cursor, donde), n: null });
        }

        trozos.push({
            texto: texto.slice(donde, donde + termino.length),
            n: n++,
        });
        cursor = donde + termino.length;
        donde = normal.indexOf(termino, cursor);
    }

    if (cursor < texto.length) {
        trozos.push({ texto: texto.slice(cursor), n: null });
    }

    return { trozos, siguiente: n };
};
