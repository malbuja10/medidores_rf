<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

/**
 * Datos del mapa en JSON: medidores con coordenadas y su última lectura.
 * reciente = true si la última lectura está dentro de la ventana configurada.
 */

$horas = (int) config('ventana_horas', 24);
$st = db()->prepare(
    "SELECT numero, marca, estado,
            latitud::float8  AS lat,
            longitud::float8 AS lon,
            ultima_fecha_hora,
            ultimo_kw_hora::float8 AS kwh,
            COALESCE(ultima_fecha_hora >= LOCALTIMESTAMP - make_interval(hours => :h), false) AS reciente
       FROM v_ultima_lectura_rf
      WHERE latitud IS NOT NULL AND longitud IS NOT NULL
      ORDER BY numero"
);
$st->execute(['h' => $horas]);

$medidores = [];
foreach ($st as $f) {
    $medidores[] = [
        'numero'   => $f['numero'],
        'marca'    => $f['marca'],
        'estado'   => $f['estado'],
        'lat'      => (float) $f['lat'],
        'lon'      => (float) $f['lon'],
        'fecha'    => $f['ultima_fecha_hora'] === null ? null : formato_fecha($f['ultima_fecha_hora']),
        'kwh'      => $f['kwh'] === null ? null : (float) $f['kwh'],
        'reciente' => (bool) $f['reciente'],
    ];
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode([
    'generado'      => date('d/m/Y H:i:s'),
    'ventana_horas' => $horas,
    'medidores'     => $medidores,
], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
