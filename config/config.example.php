<?php
/**
 * Configuración del panel de medidores RF.
 *
 * Copie este archivo como config/config.php y ajuste los valores:
 *   cp config/config.example.php config/config.php
 *
 * config/config.php NO se sube al repositorio (está en .gitignore).
 */
return [
    'db' => [
        'host'     => 'localhost',
        'port'     => 5432,
        'dbname'   => 'medidores_rf',
        'user'     => 'medidores_rf',
        'password' => 'CAMBIAR_ESTA_CLAVE',
    ],

    // Zona horaria de las lecturas (fecha_hora se guarda sin zona horaria).
    'zona_horaria' => 'America/Guayaquil',

    // Un medidor "tiene lectura del último día" si su última lectura
    // ocurrió dentro de esta cantidad de horas.
    'ventana_horas' => 24,

    // Centro y zoom del mapa cuando no hay medidores con coordenadas.
    'mapa' => [
        'lat'  => -0.1807,
        'lon'  => -78.4678,
        'zoom' => 13,
    ],

    // Filas por página en los listados.
    'filas_por_pagina' => 50,

    // Mostrar errores detallados (solo en desarrollo).
    'debug' => false,
];
