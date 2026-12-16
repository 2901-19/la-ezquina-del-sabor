import ReceiptPrinterEncoder from '@point-of-sale/receipt-printer-encoder';
import WebBluetoothReceiptPrinter from '@point-of-sale/webbluetooth-receipt-printer';
import WebSerialReceiptPrinter from '@point-of-sale/webserial-receipt-printer';

/**
 * Impresión directa en impresoras térmicas ESC/POS.
 *
 * - Bluetooth BLE (Web Bluetooth): impresoras que exponen servicio BLE.
 * - Puerto serie (Web Serial): impresoras Bluetooth Classic emparejadas por
 *   el sistema operativo (COM virtual / rfcomm) o conectadas por USB.
 *
 * La impresora MPT-II (58 mm, CP850) usa Bluetooth Classic: se empareja con
 * PIN 0000 y el sistema crea un puerto serie virtual. Por eso el transporte
 * principal para ese equipo es Web Serial.
 */
const CLAVE_BLE = 'la-esquina-impresora-bt';
const CLAVE_SERIAL = 'la-esquina-impresora-serial';
const LENGUAJES = ['esc-pos', 'star-line', 'star-prnt'];

let bleDriver = null;
let serialDriver = null;
let dispositivoBle = leerJson(CLAVE_BLE);
let dispositivoSerial = leerJson(CLAVE_SERIAL);
let conectado = false;
let transporte = null;

function leerJson(clave) {
    try {
        return JSON.parse(localStorage.getItem(clave) || 'null');
    } catch (error) {
        return null;
    }
}

function guardarJson(clave, valor) {
    if (valor) {
        localStorage.setItem(clave, JSON.stringify(valor));
    } else {
        localStorage.removeItem(clave);
    }
}

function disponibleBluetooth() {
    return typeof navigator !== 'undefined'
        && 'bluetooth' in navigator
        && window.isSecureContext === true;
}

function disponibleSerial() {
    return typeof navigator !== 'undefined'
        && 'serial' in navigator
        && window.isSecureContext === true;
}

function disponible() {
    return disponibleBluetooth() || disponibleSerial();
}

function estado() {
    return {
        disponible: disponible(),
        disponibleBluetooth: disponibleBluetooth(),
        disponibleSerial: disponibleSerial(),
        conectado: conectado,
        transporte: transporte,
        nombre: transporte === 'serial'
            ? 'Puerto serie (Bluetooth / USB)'
            : (dispositivoBle?.name || null),
        id: dispositivoBle?.id || null,
    };
}

function notificar() {
    window.dispatchEvent(new CustomEvent('impresora:estado', { detail: estado() }));
}

function esperarConexion(ms) {
    if (conectado) {
        return Promise.resolve();
    }

    return new Promise(function (resolve, reject) {
        const limite = setTimeout(function () {
            window.removeEventListener('impresora:estado', alCambiar);
            reject(new Error('No se pudo conectar con la impresora.'));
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

/**
 * El driver toca navigator.bluetooth en el constructor; se instancia solo al
 * usarlo para no romper navegadores sin Web Bluetooth.
 */
function obtenerBle() {
    if (bleDriver) {
        return bleDriver;
    }

    if (!disponibleBluetooth()) {
        throw new Error('Web Bluetooth no está disponible. Usa Chrome o Edge en localhost o HTTPS.');
    }

    bleDriver = new WebBluetoothReceiptPrinter();

    bleDriver.addEventListener('connected', function (nuevo) {
        dispositivoBle = nuevo;
        guardarJson(CLAVE_BLE, nuevo);
        conectado = true;
        transporte = 'ble';
        notificar();
    });

    bleDriver.addEventListener('disconnected', function () {
        conectado = false;
        transporte = null;
        notificar();
    });

    return bleDriver;
}

function obtenerSerial() {
    if (serialDriver) {
        return serialDriver;
    }

    if (!disponibleSerial()) {
        throw new Error('Web Serial no está disponible. Usa Chrome o Edge en un equipo de escritorio con localhost o HTTPS.');
    }

    // MPT-II y la mayoría de impresoras Bluetooth Classic usan 9600 8N1 sobre
    // el puerto serie virtual.
    serialDriver = new WebSerialReceiptPrinter({ baudRate: 9600 });

    serialDriver.addEventListener('connected', function (nuevo) {
        dispositivoSerial = nuevo || { serial: true };
        guardarJson(CLAVE_SERIAL, dispositivoSerial);
        conectado = true;
        transporte = 'serial';
        notificar();
    });

    serialDriver.addEventListener('disconnected', function () {
        conectado = false;
        transporte = null;
        notificar();
    });

    return serialDriver;
}

async function conectarBluetooth() {
    const driver = obtenerBle();
    await driver.connect();
    await esperarConexion(15000);
}

async function conectarSerial() {
    const driver = obtenerSerial();
    await driver.connect();
    await esperarConexion(10000);
}

/** Compatibilidad: el botón antiguo conectaba por BLE. */
async function conectar() {
    return conectarBluetooth();
}

async function reconectar() {
    try {
        if (dispositivoSerial && disponibleSerial()) {
            const driver = obtenerSerial();
            await driver.reconnect(dispositivoSerial);
            await esperarConexion(5000);

            if (conectado) {
                return true;
            }
        }

        if (dispositivoBle?.id && disponibleBluetooth()) {
            const driver = obtenerBle();
            await driver.reconnect(dispositivoBle);
            await esperarConexion(6000);

            if (conectado) {
                return true;
            }
        }
    } catch (error) {
        // Sin conexión: se intenta al pulsar un botón.
    }

    return false;
}

function crearEncoder() {
    if (transporte === 'serial') {
        return new ReceiptPrinterEncoder({
            language: 'esc-pos',
            printerModel: 'mpt-ii',
            columns: 32,
            codepageMapping: 'mpt',
            codepageCandidates: ['cp850'],
        });
    }

    if (!dispositivoBle?.language) {
        throw new Error('No hay una impresora Bluetooth conectada.');
    }

    if (!LENGUAJES.includes(dispositivoBle.language)) {
        throw new Error('La impresora no usa un lenguaje compatible (' + dispositivoBle.language + ').');
    }

    return new ReceiptPrinterEncoder({
        language: dispositivoBle.language,
        codepageMapping: dispositivoBle.codepageMapping,
        columns: dispositivoBle.columns,
    });
}

async function imprimirTexto(texto) {
    if (!conectado) {
        throw new Error('No hay una impresora conectada.');
    }

    const encoder = crearEncoder();

    if (transporte === 'serial') {
        encoder.codepage('cp850');
    }

    const data = encoder
        .initialize()
        .text(texto)
        .newline()
        .encode();

    const driver = transporte === 'serial' ? obtenerSerial() : obtenerBle();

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

/**
 * Para el botón "Bluetooth" del ticket: si no hay conexión, pide el
 * dispositivo/puerto en ese momento (gesto del usuario) y luego imprime.
 */
async function imprimirUrlConectar(url) {
    if (!conectado) {
        const reconectado = await reconectar();

        if (!reconectado) {
            if (dispositivoSerial && disponibleSerial()) {
                await conectarSerial();
            } else if (dispositivoBle?.id && disponibleBluetooth()) {
                await conectarBluetooth();
            } else if (disponibleSerial()) {
                await conectarSerial();
            } else if (disponibleBluetooth()) {
                await conectarBluetooth();
            } else {
                throw new Error('Este navegador no soporta impresión directa. Usa Chrome o Edge en localhost o HTTPS.');
            }
        }
    }

    await imprimirUrl(url);
}

function desconectar() {
    try {
        if (transporte === 'serial') {
            serialDriver?.disconnect();
        } else {
            bleDriver?.disconnect();
        }
    } catch (error) {
        // Sin conexión activa: se limpia el estado igualmente.
    }

    conectado = false;
    transporte = null;
    notificar();
}

window.ImpresoraBT = {
    disponible,
    disponibleBluetooth,
    disponibleSerial,
    estado,
    conectar,
    conectarBluetooth,
    conectarSerial,
    reconectar,
    imprimirTexto,
    imprimirUrl,
    imprimirUrlConectar,
    autoImprimirUrl,
    desconectar,
};

window.addEventListener('load', function () {
    notificar();

    if (disponible()) {
        reconectar();
    }
});
