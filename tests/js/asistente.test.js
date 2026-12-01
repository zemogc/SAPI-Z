import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';
import axios from 'axios';
import { asistentePropiedad } from '../../resources/js/asistente.js';

const postOriginal = axios.post;

afterEach(() => {
    axios.post = postOriginal;
});

function panel() {
    const componente = asistentePropiedad({ urlDescribir: '/asistente/describir', urlEstimar: '/asistente/estimar' });
    componente.datos = () => ({ tipo: 'apartamento', tamano: '85' });
    return componente;
}

test('una estimación que falla no deja visible la anterior', async () => {
    const componente = panel();

    axios.post = async () => ({ data: { sugerido: 450000000, minimo: 400000000, maximo: 500000000, explicacion: 'Mediana de Cali.' } });
    await componente.estimar();
    assert.equal(componente.estimacion.sugerido, 450000000);

    // El usuario borra el área y vuelve a estimar: el servidor responde 422.
    axios.post = async () => {
        throw { response: { status: 422, data: { errors: { tamano: ['El campo área es obligatorio.'] } } } };
    };
    await componente.estimar();

    assert.equal(componente.error, 'El campo área es obligatorio.');
    assert.equal(componente.estimacion, null);
    assert.equal(componente.cargando, null);
});

test('una estimación correcta reemplaza la anterior', async () => {
    const componente = panel();

    axios.post = async () => ({ data: { sugerido: 450000000 } });
    await componente.estimar();
    axios.post = async () => ({ data: { sugerido: 520000000 } });
    await componente.estimar();

    assert.equal(componente.estimacion.sugerido, 520000000);
    assert.equal(componente.error, '');
});
