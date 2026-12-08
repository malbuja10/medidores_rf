<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

/**
 * c) Mapa de medidores: verde = con lectura del último día,
 *    rojo = sin lectura; gris = inactivo (opcional).
 */

$horas = (int) config('ventana_horas', 24);
$centro = [
    'lat'  => (float) config('mapa.lat', 0),
    'lon'  => (float) config('mapa.lon', 0),
    'zoom' => (int) config('mapa.zoom', 13),
];

encabezado('Mapa de medidores', 'mapa', [
    '<link rel="stylesheet" href="assets/vendor/leaflet/leaflet.css">',
]);
?>
<section class="herramientas mapa-herramientas">
    <div class="leyenda">
        <span><span class="punto punto-ok"></span> Con lectura en las últimas <?= $horas ?> h (<b id="cnt-ok">0</b>)</span>
        <span><span class="punto punto-mal"></span> Sin lectura en las últimas <?= $horas ?> h (<b id="cnt-mal">0</b>)</span>
        <label class="check"><input type="checkbox" id="ver-inactivos">
            <span><span class="punto punto-inactivo"></span> Mostrar inactivos (<b id="cnt-inactivo">0</b>)</span></label>
    </div>
    <div class="buscar">
        <input type="search" id="buscar-medidor" placeholder="Buscar número…" list="lista-medidores">
        <datalist id="lista-medidores"></datalist>
        <button class="btn" type="button" id="btn-buscar">Ir</button>
        <button class="btn" type="button" id="btn-actualizar" title="Actualizar datos">⟳</button>
    </div>
</section>
<div id="mapa" data-centro='<?= h(json_encode($centro)) ?>'></div>
<p class="nota" id="estado-mapa">Cargando…</p>
<?php pie(['assets/vendor/leaflet/leaflet.js', 'assets/js/mapa.js']); ?>
