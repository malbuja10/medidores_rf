<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

/**
 * a) Actualización de medidores (tabla medidor_rf):
 *    listado, búsqueda, alta, edición, cambio de estado y eliminación.
 */

function leer_coordenada(string $texto, float $min, float $max, string $nombre, array &$errores): ?string
{
    $texto = str_replace(',', '.', trim($texto));
    if ($texto === '') {
        return null;
    }
    if (!is_numeric($texto) || (float) $texto < $min || (float) $texto > $max) {
        $errores[] = "La $nombre debe ser un número entre $min y $max.";
        return null;
    }
    return $texto;
}

// ---------------------------------------------------------------------
// Acciones POST
// ---------------------------------------------------------------------
$errores = [];
$form = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $accion = (string) ($_POST['accion'] ?? '');

    if ($accion === 'guardar') {
        $original = trim((string) ($_POST['original'] ?? ''));
        $form = [
            'numero'   => trim((string) ($_POST['numero'] ?? '')),
            'marca'    => trim((string) ($_POST['marca'] ?? '')),
            'latitud'  => (string) ($_POST['latitud'] ?? ''),
            'longitud' => (string) ($_POST['longitud'] ?? ''),
            'estado'   => (string) ($_POST['estado'] ?? 'activo'),
            'original' => $original,
        ];

        if ($form['numero'] === '' || mb_strlen($form['numero']) > 30) {
            $errores[] = 'El número es obligatorio (máximo 30 caracteres).';
        }
        if ($form['marca'] === '' || mb_strlen($form['marca']) > 60) {
            $errores[] = 'La marca es obligatoria (máximo 60 caracteres).';
        }
        if (!in_array($form['estado'], ['activo', 'inactivo'], true)) {
            $errores[] = 'El estado debe ser activo o inactivo.';
        }
        $lat = leer_coordenada($form['latitud'], -90, 90, 'latitud', $errores);
        $lon = leer_coordenada($form['longitud'], -180, 180, 'longitud', $errores);
        if (($lat === null) !== ($lon === null) && !$errores) {
            $errores[] = 'Ingrese latitud y longitud juntas, o deje ambas vacías.';
        }

        if (!$errores) {
            $datos = [
                'numero'   => $form['numero'],
                'marca'    => $form['marca'],
                'latitud'  => $lat,
                'longitud' => $lon,
                'estado'   => $form['estado'],
            ];
            try {
                if ($original === '') {
                    db()->prepare(
                        'INSERT INTO medidor_rf (numero, marca, latitud, longitud, estado)
                         VALUES (:numero, :marca, :latitud, :longitud, :estado)'
                    )->execute($datos);
                    flash('ok', "Medidor {$form['numero']} creado.");
                } else {
                    $st = db()->prepare(
                        'UPDATE medidor_rf
                            SET numero = :numero, marca = :marca, latitud = :latitud,
                                longitud = :longitud, estado = :estado
                          WHERE numero = :original'
                    );
                    $st->execute($datos + ['original' => $original]);
                    if ($st->rowCount() === 0) {
                        throw new RuntimeException('no_existe');
                    }
                    flash('ok', "Medidor {$form['numero']} actualizado.");
                }
                redirigir('medidores.php?' . http_build_query(['q' => $_GET['q'] ?? '', 'p' => $_GET['p'] ?? 1]));
            } catch (PDOException $e) {
                if ($e->getCode() === '23505') {
                    $errores[] = "Ya existe un medidor con el número {$form['numero']}.";
                } else {
                    throw $e;
                }
            } catch (RuntimeException) {
                $errores[] = "El medidor $original ya no existe.";
            }
        }
    } elseif ($accion === 'estado') {
        $numero = (string) ($_POST['numero'] ?? '');
        $st = db()->prepare(
            "UPDATE medidor_rf
                SET estado = CASE estado WHEN 'activo' THEN 'inactivo' ELSE 'activo' END
              WHERE numero = ?
          RETURNING estado"
        );
        $st->execute([$numero]);
        $nuevo = $st->fetchColumn();
        if ($nuevo !== false) {
            flash('ok', "Medidor $numero ahora está $nuevo.");
        }
        redirigir('medidores.php?' . http_build_query(['q' => $_GET['q'] ?? '', 'p' => $_GET['p'] ?? 1]));
    } elseif ($accion === 'eliminar') {
        $numero = (string) ($_POST['numero'] ?? '');
        try {
            $st = db()->prepare('DELETE FROM medidor_rf WHERE numero = ?');
            $st->execute([$numero]);
            flash('ok', $st->rowCount() ? "Medidor $numero eliminado." : "El medidor $numero no existe.");
        } catch (PDOException $e) {
            if ($e->getCode() !== '23503') {
                throw $e;
            }
            flash('error', "El medidor $numero tiene lecturas registradas y no puede eliminarse. Márquelo como inactivo.");
        }
        redirigir('medidores.php?' . http_build_query(['q' => $_GET['q'] ?? '', 'p' => $_GET['p'] ?? 1]));
    }
}

// ---------------------------------------------------------------------
// Formulario (nuevo / editar)
// ---------------------------------------------------------------------
if ($form === null && isset($_GET['nuevo'])) {
    $form = ['numero' => '', 'marca' => '', 'latitud' => '', 'longitud' => '', 'estado' => 'activo', 'original' => ''];
}
if ($form === null && isset($_GET['editar'])) {
    $st = db()->prepare('SELECT numero, marca, latitud, longitud, estado FROM medidor_rf WHERE numero = ?');
    $st->execute([(string) $_GET['editar']]);
    $fila = $st->fetch();
    if ($fila) {
        $form = $fila + ['original' => $fila['numero']];
    } else {
        flash('error', 'El medidor no existe.');
        redirigir('medidores.php');
    }
}

// ---------------------------------------------------------------------
// Listado
// ---------------------------------------------------------------------
$q = trim((string) ($_GET['q'] ?? ''));
$porPagina = (int) config('filas_por_pagina', 50);
$pagina = pagina_actual();

$where = '';
$params = [];
if ($q !== '') {
    $where = 'WHERE numero ILIKE :q OR marca ILIKE :q OR estado = :e';
    $params = ['q' => '%' . addcslashes($q, '%_\\') . '%', 'e' => mb_strtolower($q)];
}
$st = db()->prepare("SELECT count(*) FROM medidor_rf $where");
$st->execute($params);
$total = (int) $st->fetchColumn();

$st = db()->prepare(
    "SELECT numero, marca, latitud, longitud, estado
       FROM medidor_rf $where
      ORDER BY numero
      LIMIT :lim OFFSET :off"
);
foreach ($params as $k => $v) {
    $st->bindValue($k, $v);
}
$st->bindValue('lim', $porPagina, PDO::PARAM_INT);
$st->bindValue('off', ($pagina - 1) * $porPagina, PDO::PARAM_INT);
$st->execute();
$medidores = $st->fetchAll();

$qsLista = http_build_query(['q' => $q, 'p' => $pagina]);

encabezado('Medidores', 'medidores');
?>

<?php if ($form !== null): ?>
<section class="panel">
    <h2><?= $form['original'] === '' ? 'Nuevo medidor' : 'Editar medidor ' . h($form['original']) ?></h2>
    <?php foreach ($errores as $err): ?>
        <div class="alerta alerta-error"><?= h($err) ?></div>
    <?php endforeach; ?>
    <form method="post" action="medidores.php?<?= h($qsLista) ?>" class="formulario">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="original" value="<?= h($form['original']) ?>">
        <label>Número
            <input name="numero" value="<?= h($form['numero']) ?>" maxlength="30" required autofocus>
        </label>
        <label>Marca
            <input name="marca" value="<?= h($form['marca']) ?>" maxlength="60" required list="marcas">
        </label>
        <label>Latitud
            <input name="latitud" value="<?= h($form['latitud']) ?>" inputmode="decimal" placeholder="-0.1807000">
        </label>
        <label>Longitud
            <input name="longitud" value="<?= h($form['longitud']) ?>" inputmode="decimal" placeholder="-78.4678000">
        </label>
        <label>Estado
            <select name="estado">
                <option value="activo"<?= $form['estado'] === 'activo' ? ' selected' : '' ?>>Activo</option>
                <option value="inactivo"<?= $form['estado'] === 'inactivo' ? ' selected' : '' ?>>Inactivo</option>
            </select>
        </label>
        <div class="acciones">
            <button type="submit" class="btn btn-primario">Guardar</button>
            <a class="btn" href="medidores.php?<?= h($qsLista) ?>">Cancelar</a>
        </div>
    </form>
    <datalist id="marcas">
        <?php foreach (db()->query('SELECT DISTINCT marca FROM medidor_rf ORDER BY marca') as $m): ?>
            <option value="<?= h($m['marca']) ?>">
        <?php endforeach; ?>
    </datalist>
</section>
<?php endif; ?>

<section class="herramientas">
    <form method="get" class="buscar">
        <input type="search" name="q" value="<?= h($q) ?>" placeholder="Buscar por número, marca o estado">
        <button class="btn" type="submit">Buscar</button>
        <?php if ($q !== ''): ?><a class="btn" href="medidores.php">Limpiar</a><?php endif; ?>
    </form>
    <a class="btn btn-primario" href="medidores.php?<?= h(http_build_query(['nuevo' => 1, 'q' => $q, 'p' => $pagina])) ?>">+ Nuevo medidor</a>
</section>

<div class="tabla-contenedor">
<table class="tabla">
    <thead>
        <tr>
            <th>Número</th><th>Marca</th><th class="num">Latitud</th><th class="num">Longitud</th>
            <th>Estado</th><th class="acciones">Acciones</th>
        </tr>
    </thead>
    <tbody>
    <?php if (!$medidores): ?>
        <tr><td colspan="6" class="vacio">No hay medidores<?= $q !== '' ? ' que coincidan con la búsqueda' : '' ?>.</td></tr>
    <?php endif; ?>
    <?php foreach ($medidores as $m): ?>
        <tr>
            <td><a href="consumos.php?numero=<?= urlencode($m['numero']) ?>"><?= h($m['numero']) ?></a></td>
            <td><?= h($m['marca']) ?></td>
            <td class="num"><?= h($m['latitud'] ?? '—') ?></td>
            <td class="num"><?= h($m['longitud'] ?? '—') ?></td>
            <td><span class="estado estado-<?= h($m['estado']) ?>"><?= h($m['estado']) ?></span></td>
            <td class="acciones">
                <a class="btn btn-chico" href="medidores.php?<?= h(http_build_query(['editar' => $m['numero'], 'q' => $q, 'p' => $pagina])) ?>">Editar</a>
                <form method="post" action="medidores.php?<?= h($qsLista) ?>">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="accion" value="estado">
                    <input type="hidden" name="numero" value="<?= h($m['numero']) ?>">
                    <button class="btn btn-chico" type="submit"><?= $m['estado'] === 'activo' ? 'Inactivar' : 'Activar' ?></button>
                </form>
                <form method="post" action="medidores.php?<?= h($qsLista) ?>"
                      onsubmit="return confirm('¿Eliminar el medidor <?= h(addslashes($m['numero'])) ?>?');">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="numero" value="<?= h($m['numero']) ?>">
                    <button class="btn btn-chico btn-peligro" type="submit">Eliminar</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?= paginacion($total, $porPagina, $pagina) ?>
<?php pie(); ?>
