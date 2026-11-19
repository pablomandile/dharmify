import { describe, expect, it } from 'vitest';
import { normalizar, partir, terminoValido } from '@/lib/buscarEnTexto';

/**
 * Buscar en las transcripciones.
 *
 * Lo que se cuida: que "compasion" encuentre "Compasión", y que el resaltado
 * caiga sobre el texto original, con su tilde y su mayúscula.
 */
describe('normalizar', () => {
    it('saca tildes y mayúsculas sin cambiar el largo', () => {
        const original = 'Compasión, Ñandú y PARAMITÁ';

        expect(normalizar(original)).toBe('compasion, nandu y paramita');
        expect(normalizar(original)).toHaveLength(original.length);
    });
});

describe('partir', () => {
    it('encuentra sin tilde lo que está escrito con tilde, y devuelve el original', () => {
        const { trozos, siguiente } = partir(
            'La compasión es Compasión.',
            terminoValido('COMPASION'),
        );

        expect(trozos).toEqual([
            { texto: 'La ', n: null },
            { texto: 'compasión', n: 0 },
            { texto: ' es ', n: null },
            { texto: 'Compasión', n: 1 },
            { texto: '.', n: null },
        ]);
        expect(siguiente).toBe(2);
    });

    it('sigue la numeración de un pedazo al siguiente', () => {
        const { trozos } = partir('vacuidad', 'vacuidad', 5);

        expect(trozos).toEqual([{ texto: 'vacuidad', n: 5 }]);
    });

    it('con una sola letra no busca: pintaría todo el texto', () => {
        expect(terminoValido('a')).toBe('');
        expect(partir('abracadabra', terminoValido('a')).siguiente).toBe(0);
    });
});
