import ReceiptPrinterEncoder from '@point-of-sale/receipt-printer-encoder';
import WebBluetoothReceiptPrinter from '@point-of-sale/webbluetooth-receipt-printer';

/**
 * Impresión directa por Bluetooth Low Energy (ESC/POS) usando Web Bluetooth.
 * El navegador exige un gesto del usuario para elegir la impresora la primera
 * vez y un contexto seguro (localhost o HTTPS).
 */
const CLAVE = 'la-esquina-impresora-bt';
const LENGUAJES = ['esc-pos', 'star-line', 'star-prnt'];

let printer = null;
let dispositivo = leerDispositivo();
let conectado = false;

function leerDispositivo() {
    try {
        return JSON.parse(localStorage.getItem(CLAVE) || 'null');
    } catch (error) {
        return null;
    }
}

function guardarDispositivo(nuevo) {
    dispositivo = nuevo;

    if (nuevo) {
        localStorage.setItem(CLAVE, JSON.stringify(nuevo));
    } else {
        localStorage.removeItem(CLAVE);
    }
}

function disponible() {
    return typeof navigator !== 'undefined'
        && 'bluetooth' in navigator
        && window.isSecureContext === true;
}

function estado() {
    return {
        disponible: disponible(),
        conectado: conectado,
        nombre: dispositivo?.name || null,
        id: dispositivo?.id || null,
        lenguaje: dispositivo?.language || null,
    };
}

function notificar() {
    window.dispatchEvent(new CustomEvent('impresora:estado', { detail: estado() }));
}

/**
 * El driver de Web Bluetooth accede a navigator.bluetooth en el constructor,
 * que no existe en navegadores sin soporte. Se crea solo cuando se necesita.
 */
function obtenerPrinter() {
    if (printer) {
        return printer;
    }

    if (!disponible()) {
        throw new Error('Web Bluetooth no está disponible. Usa Chrome o Edge en localhost o HTTPS.');
    }

    printer = new WebBluetoothReceiptPrinter();

    printer.addEventListener('connected', function (nuevo) {
        guardarDispositivo(nuevo);
        conectado = true;
        notificar();
    });

    printer.addEventListener('disconnected', function () {
        conectado = false;
        notificar();
    });

    return printer;
}

function esperarConexion(ms) {
    if (conectado) {
        return Promise.resolve();
    }

    return new Promise(function (resolve, reject) {
        const limite = setTimeout(function () {
            window.removeEventListener('impresora:estado', alCambiar);
            reject(new Error('No se pudo conectar con la impresora Bluetooth.'));
        }, ms || 10000);

        function alCambiar() {
            if (!conectado) {
                return;
            }

            clearTimeout(limite);
            window.removeEventListener('impresora:estado', alCambiar);
            resolve();
        }

        window.addEventListener('impresora:estado', alCambiar);
    });
}

async function conectar() {
    if (!disponible()) {
        throw new Error('Web Bluetooth no está disponible. Usa Chrome o Edge en localhost o HTTPS.');
    }

    const driver = obtenerPrinter();
    await driver.connect();
    await esperarConexion(15000);
}

async function reconectar() {
    if (!dispositivo?.id) {
        return false;
    }

    try {
        const driver = obtenerPrinter();
        await driver.reconnect(dispositivo);
        await esperarConexion(6000);

        return conectado;
    } catch (error) {
        return false;
    }
}

async function imprimirTexto(texto) {
    if (!dispositivo?.language) {
        throw new Error('No hay una impresora Bluetooth conectada.');
    }

    if (!LENGUAJES.includes(dispositivo.language)) {
        throw new Error('La impresora no usa un lenguaje compatible (' + dispositivo.language + ').');
    }

    const encoder = new ReceiptPrinterEncoder({
        language: dispositivo.language,
        codepageMapping: dispositivo.codepageMapping,
        columns: dispositivo.columns,
    });

    const data = encoder
        .initialize()
        .text(texto)
        .newline()
        .cut()
        .encode();

    const driver = obtenerPrinter();
    await driver.print(data);
}

async function imprimirUrl(url) {
    const respuesta = await fetch(url, {
        credentials: 'same-origin',
        headers: { Accept: 'text/plain' },
    });

    if (!respuesta.ok) {
        throw new Error('No se pudo obtener el ticket para imprimir.');
    }

    await imprimirTexto(await respuesta.text());
}

async function autoImprimirUrl(url) {
    try {
        if (!conectado && !(await reconectar())) {
            return false;
        }

        await imprimirUrl(url);

        return true;
    } catch (error) {
        return false;
    }
}

function desconectar() {
    try {
        printer?.disconnect();
    } catch (error) {
        // Sin conexión activa: se limpia el estado igualmente.
    }

    conectado = false;
    notificar();
}

window.ImpresoraBT = {
    disponible,
    estado,
    conectar,
    reconectar,
    imprimirTexto,
    imprimirUrl,
    autoImprimirUrl,
    desconectar,
};

window.addEventListener('load', function () {
    notificar();

    if (dispositivo?.id && disponible()) {
        reconectar();
    }
});
