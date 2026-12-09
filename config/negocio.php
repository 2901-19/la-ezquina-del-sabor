<?php

return [
    /*
     * Tasa BCV de reserva. Se usa SOLO cuando no hay valor configurado en la
     * tabla `configuracion` (clave `tasa_bcv`). Es el único fallback del
     * sistema: controllers, seeders y JS deben leer la tasa desde
     * Configuracion/TasaBcvService, nunca hardcodearla.
     */
    'tasa_bcv_fallback' => (float) env('TASA_BCV_FALLBACK', 818.00),

    /*
     * Endpoint opcional para actualizar la tasa manualmente/scheduled.
     * No se consulta en el ciclo de peticiones (el sistema debe operar en LAN).
     */
    'tasa_bcv_api' => env('TASA_BCV_API', 'https://api.dolserasa.com/v1/dollar/latest'),
];
