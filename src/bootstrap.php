<?php
declare(strict_types=1);

/**
 * Arranque común: configuración, sesión, conexión a la base de datos
 * y funciones auxiliares. Todas las páginas lo incluyen primero.
 */

$archivoConfig = __DIR__ . '/../config/config.php';
if (!is_file($archivoConfig)) {
    http_response_code(500);
    exit('Falta config/config.php. Copie config/config.example.php y ajústelo.');
}
$GLOBALS['config'] = require $archivoConfig;

function config(string $clave, mixed $defecto = null): mixed
{
    $valor = $GLOBALS['config'];
    foreach (explode('.', $clave) as $parte) {
        if (!is_array($valor) || !array_key_exists($parte, $valor)) {
            return $defecto;
        }
        $valor = $valor[$parte];
    }
    return $valor;
}

date_default_timezone_set((string) config('zona_horaria', 'UTC'));

if (config('debug', false)) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

set_exception_handler(function (Throwable $e): void {
    error_log('[medidores_rf] ' . $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (config('debug', false)) {
        echo '<pre>' . h((string) $e) . '</pre>';
    } else {
        echo 'Ocurrió un error interno. Revise el log de Apache.';
    }
});

// ---------------------------------------------------------------------
// Sesión (para mensajes y token CSRF)
// ---------------------------------------------------------------------
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_name('medidores_rf');
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'use_strict_mode' => true,
    ]);
}

// ---------------------------------------------------------------------
// Base de datos
// ---------------------------------------------------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s',
            config('db.host'),
            (int) config('db.port', 5432),
            config('db.dbname')
        );
        $pdo = new PDO($dsn, (string) config('db.user'), (string) config('db.password'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->prepare('SELECT set_config(\'TimeZone\', ?, false)')
            ->execute([(string) config('zona_horaria', 'UTC')]);
    }
    return $pdo;
}

// ---------------------------------------------------------------------
// Utilidades
// ---------------------------------------------------------------------
function h(mixed $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_verificar(): void
{
    $enviado = (string) ($_POST['csrf'] ?? '');
    if ($enviado === '' || !hash_equals(csrf_token(), $enviado)) {
        http_response_code(400);
        exit('Solicitud inválida (token CSRF). Recargue la página e intente de nuevo.');
    }
}

function flash(string $tipo, string $mensaje): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

function redirigir(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function formato_kwh(mixed $valor): string
{
    return $valor === null ? '—' : number_format((float) $valor, 3, ',', '.');
}

function formato_fecha(mixed $valor): string
{
    return $valor === null ? '—' : date('d/m/Y H:i', strtotime((string) $valor));
}

/** Página actual (>= 1) a partir de ?p= */
function pagina_actual(): int
{
    return max(1, (int) ($_GET['p'] ?? 1));
}

/** Enlaces de paginación conservando los demás parámetros GET. */
function paginacion(int $total, int $porPagina, int $pagina): string
{
    $paginas = (int) ceil($total / $porPagina);
    if ($paginas <= 1) {
        return '';
    }
    $enlace = function (int $p, string $texto, bool $activo = false) {
        $q = array_merge($_GET, ['p' => $p]);
        $clase = $activo ? ' class="activo"' : '';
        return '<a' . $clase . ' href="?' . h(http_build_query($q)) . '">' . h($texto) . '</a>';
    };
    $html = '<nav class="paginacion">';
    if ($pagina > 1) {
        $html .= $enlace($pagina - 1, '« Anterior');
    }
    $desde = max(1, $pagina - 3);
    $hasta = min($paginas, $pagina + 3);
    for ($p = $desde; $p <= $hasta; $p++) {
        $html .= $enlace($p, (string) $p, $p === $pagina);
    }
    if ($pagina < $paginas) {
        $html .= $enlace($pagina + 1, 'Siguiente »');
    }
    return $html . '<span class="total">' . $total . ' registros</span></nav>';
}

// ---------------------------------------------------------------------
// Plantilla
// ---------------------------------------------------------------------
function encabezado(string $titulo, string $activo, array $extraHead = []): void
{
    $menu = [
        'inicio'    => ['index.php', 'Inicio'],
        'medidores' => ['medidores.php', 'Medidores'],
        'consumos'  => ['consumos.php', 'Últimos consumos'],
        'mapa'      => ['mapa.php', 'Mapa'],
    ];
    $mensajes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($titulo) ?> · Medidores RF</title>
    <link rel="stylesheet" href="assets/css/app.css">
    <?php foreach ($extraHead as $linea) { echo $linea, "\n"; } ?>
</head>
<body>
<header class="barra">
    <a class="marca" href="index.php">⚡ Medidores RF</a>
    <nav>
        <?php foreach ($menu as $clave => [$url, $texto]): ?>
            <a href="<?= h($url) ?>"<?= $clave === $activo ? ' class="activo"' : '' ?>><?= h($texto) ?></a>
        <?php endforeach; ?>
    </nav>
</header>
<main>
    <h1><?= h($titulo) ?></h1>
    <?php foreach ($mensajes as $m): ?>
        <div class="alerta alerta-<?= h($m['tipo']) ?>"><?= h($m['mensaje']) ?></div>
    <?php endforeach; ?>
    <?php
}

function pie(array $scripts = []): void
{
    ?>
</main>
<?php foreach ($scripts as $s): ?>
<script src="<?= h($s) ?>"></script>
<?php endforeach; ?>
</body>
</html>
    <?php
}
