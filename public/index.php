<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$horas = (int) config('ventana_horas', 24);

$st = db()->prepare(
    "SELECT count(*)                                              AS total,
            count(*) FILTER (WHERE estado = 'activo')             AS activos,
            count(*) FILTER (WHERE estado = 'inactivo')           AS inactivos,
            count(*) FILTER (WHERE estado = 'activo'
                AND ultima_fecha_hora >= LOCALTIMESTAMP - make_interval(hours => :h1)) AS con_lectura,
            count(*) FILTER (WHERE estado = 'activo'
                AND (ultima_fecha_hora IS NULL
                     OR ultima_fecha_hora < LOCALTIMESTAMP - make_interval(hours => :h2))) AS sin_lectura,
            max(ultima_fecha_hora)                                AS ultima
     FROM v_ultima_lectura_rf"
);
$st->execute(['h1' => $horas, 'h2' => $horas]);
$r = $st->fetch();

encabezado('Panel de monitoreo', 'inicio');
?>
<section class="tarjetas">
    <a class="tarjeta" href="medidores.php">
        <span class="valor"><?= (int) $r['total'] ?></span>
        <span class="etiqueta">Medidores registrados</span>
        <span class="detalle"><?= (int) $r['activos'] ?> activos · <?= (int) $r['inactivos'] ?> inactivos</span>
    </a>
    <a class="tarjeta ok" href="mapa.php">
        <span class="valor"><?= (int) $r['con_lectura'] ?></span>
        <span class="etiqueta">Activos con lectura</span>
        <span class="detalle">en las últimas <?= $horas ?> horas</span>
    </a>
    <a class="tarjeta mal" href="consumos.php?filtro=sin_lectura">
        <span class="valor"><?= (int) $r['sin_lectura'] ?></span>
        <span class="etiqueta">Activos sin lectura</span>
        <span class="detalle">en las últimas <?= $horas ?> horas</span>
    </a>
    <a class="tarjeta" href="consumos.php">
        <span class="valor small"><?= h(formato_fecha($r['ultima'])) ?></span>
        <span class="etiqueta">Lectura más reciente</span>
        <span class="detalle">de todos los medidores</span>
    </a>
</section>
<?php pie(); ?>
