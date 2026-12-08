<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

/**
 * b) Últimos valores de consumo (kWh) de consumo_medidor_rf.
 *    - Sin ?numero: la última lectura de cada medidor.
 *    - Con ?numero: historial de lecturas de ese medidor.
 */

$horas = (int) config('ventana_horas', 24);
$porPagina = (int) config('filas_por_pagina', 50);
$pagina = pagina_actual();
$numero = trim((string) ($_GET['numero'] ?? ''));

// =====================================================================
// Historial de un medidor
// =====================================================================
if ($numero !== '') {
    $st = db()->prepare('SELECT numero, marca, estado FROM medidor_rf WHERE numero = ?');
    $st->execute([$numero]);
    $medidor = $st->fetch();
    if (!$medidor) {
        flash('error', "El medidor $numero no existe.");
        redirigir('consumos.php');
    }

    $desde = (string) ($_GET['desde'] ?? '');
    $hasta = (string) ($_GET['hasta'] ?? '');
    $cond = ['numero = :numero'];
    $params = ['numero' => $numero];
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
        $cond[] = 'fecha_hora >= CAST(:desde AS date)';
        $params['desde'] = $desde;
    } else {
        $desde = '';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
        $cond[] = 'fecha_hora < CAST(:hasta AS date) + 1';
        $params['hasta'] = $hasta;
    } else {
        $hasta = '';
    }
    $where = 'WHERE ' . implode(' AND ', $cond);

    $st = db()->prepare("SELECT count(*) FROM consumo_medidor_rf $where");
    $st->execute($params);
    $total = (int) $st->fetchColumn();

    $st = db()->prepare(
        "SELECT fecha_hora, kw_hora
           FROM consumo_medidor_rf $where
          ORDER BY fecha_hora DESC
          LIMIT :lim OFFSET :off"
    );
    foreach ($params as $k => $v) {
        $st->bindValue($k, $v);
    }
    $st->bindValue('lim', $porPagina, PDO::PARAM_INT);
    $st->bindValue('off', ($pagina - 1) * $porPagina, PDO::PARAM_INT);
    $st->execute();
    $lecturas = $st->fetchAll();

    encabezado('Lecturas del medidor ' . $medidor['numero'], 'consumos');
    ?>
    <p class="subtitulo">
        Marca: <strong><?= h($medidor['marca']) ?></strong> ·
        Estado: <span class="estado estado-<?= h($medidor['estado']) ?>"><?= h($medidor['estado']) ?></span> ·
        <a href="consumos.php">← Volver a últimos consumos</a>
    </p>
    <section class="herramientas">
        <form method="get" class="buscar">
            <input type="hidden" name="numero" value="<?= h($numero) ?>">
            <label>Desde <input type="date" name="desde" value="<?= h($desde) ?>"></label>
            <label>Hasta <input type="date" name="hasta" value="<?= h($hasta) ?>"></label>
            <button class="btn" type="submit">Filtrar</button>
            <?php if ($desde !== '' || $hasta !== ''): ?>
                <a class="btn" href="consumos.php?numero=<?= urlencode($numero) ?>">Limpiar</a>
            <?php endif; ?>
        </form>
    </section>
    <div class="tabla-contenedor">
    <table class="tabla">
        <thead><tr><th>Fecha y hora</th><th class="num">kWh</th></tr></thead>
        <tbody>
        <?php if (!$lecturas): ?>
            <tr><td colspan="2" class="vacio">Sin lecturas en el rango seleccionado.</td></tr>
        <?php endif; ?>
        <?php foreach ($lecturas as $l): ?>
            <tr><td><?= h(formato_fecha($l['fecha_hora'])) ?></td><td class="num"><?= h(formato_kwh($l['kw_hora'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?= paginacion($total, $porPagina, $pagina) ?>
    <?php
    pie();
    exit;
}

// =====================================================================
// Última lectura de cada medidor
// =====================================================================
$q = trim((string) ($_GET['q'] ?? ''));
$filtro = (string) ($_GET['filtro'] ?? 'todos');
$inactivos = isset($_GET['inactivos']);

$cond = [];
$params = [];
if (!$inactivos) {
    $cond[] = "estado = 'activo'";
}
if ($q !== '') {
    $cond[] = '(numero ILIKE :q OR marca ILIKE :q)';
    $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
}
if ($filtro === 'con_lectura') {
    $cond[] = 'ultima_fecha_hora >= LOCALTIMESTAMP - make_interval(hours => :h)';
    $params['h'] = $horas;
} elseif ($filtro === 'sin_lectura') {
    $cond[] = '(ultima_fecha_hora IS NULL OR ultima_fecha_hora < LOCALTIMESTAMP - make_interval(hours => :h))';
    $params['h'] = $horas;
} else {
    $filtro = 'todos';
}
$where = $cond ? 'WHERE ' . implode(' AND ', $cond) : '';

$st = db()->prepare("SELECT count(*) FROM v_ultima_lectura_rf $where");
$st->execute($params);
$total = (int) $st->fetchColumn();

$st = db()->prepare(
    "SELECT numero, marca, estado, ultima_fecha_hora, ultimo_kw_hora,
            ultima_fecha_hora >= LOCALTIMESTAMP - make_interval(hours => :hv) AS reciente
       FROM v_ultima_lectura_rf $where
      ORDER BY ultima_fecha_hora DESC NULLS LAST, numero
      LIMIT :lim OFFSET :off"
);
foreach ($params as $k => $v) {
    $st->bindValue($k, $v);
}
$st->bindValue('hv', $horas, PDO::PARAM_INT);
$st->bindValue('lim', $porPagina, PDO::PARAM_INT);
$st->bindValue('off', ($pagina - 1) * $porPagina, PDO::PARAM_INT);
$st->execute();
$filas = $st->fetchAll();

encabezado('Últimos consumos', 'consumos');
?>
<section class="herramientas">
    <form method="get" class="buscar">
        <input type="search" name="q" value="<?= h($q) ?>" placeholder="Número o marca">
        <select name="filtro">
            <option value="todos"<?= $filtro === 'todos' ? ' selected' : '' ?>>Todos</option>
            <option value="con_lectura"<?= $filtro === 'con_lectura' ? ' selected' : '' ?>>Con lectura (últimas <?= $horas ?> h)</option>
            <option value="sin_lectura"<?= $filtro === 'sin_lectura' ? ' selected' : '' ?>>Sin lectura (últimas <?= $horas ?> h)</option>
        </select>
        <label class="check"><input type="checkbox" name="inactivos" value="1"<?= $inactivos ? ' checked' : '' ?>> Incluir inactivos</label>
        <button class="btn" type="submit">Filtrar</button>
    </form>
</section>
<div class="tabla-contenedor">
<table class="tabla">
    <thead>
        <tr><th>Número</th><th>Marca</th><th>Estado</th><th>Última lectura</th><th class="num">kWh</th><th></th></tr>
    </thead>
    <tbody>
    <?php if (!$filas): ?>
        <tr><td colspan="6" class="vacio">No hay medidores para los filtros seleccionados.</td></tr>
    <?php endif; ?>
    <?php foreach ($filas as $f): ?>
        <tr>
            <td><?= h($f['numero']) ?></td>
            <td><?= h($f['marca']) ?></td>
            <td><span class="estado estado-<?= h($f['estado']) ?>"><?= h($f['estado']) ?></span></td>
            <td>
                <span class="punto <?= $f['reciente'] ? 'punto-ok' : 'punto-mal' ?>"></span>
                <?= h(formato_fecha($f['ultima_fecha_hora'])) ?>
            </td>
            <td class="num"><?= h(formato_kwh($f['ultimo_kw_hora'])) ?></td>
            <td><a class="btn btn-chico" href="consumos.php?numero=<?= urlencode($f['numero']) ?>">Historial</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?= paginacion($total, $porPagina, $pagina) ?>
<?php pie(); ?>
