<?php

return [
    /*
     * Tasa BCV de reserva. Se usa SOLO cuando no hay valor configurado en la
     * tabla `configuracion` (clave `tasa_bcv`). Es el único fallback del
     * sistema: controllers, seeders y JS deben leer la tasa desde
     * Configuracion/TasaBcvService, nunca hardcodearla.
     */
    'tasa_bcv_fallback' => (float) env('TASA_BCV_FALLBACK', 818.00),

];
