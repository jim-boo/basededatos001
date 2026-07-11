<?php
declare(strict_types=1);

/**
 * Bootstrap común de la API: configuración, conexión PDO y helpers JSON.
 * Cada endpoint hace `require __DIR__ . '/_comun.php';` y trabaja.
 */

$CFG = require __DIR__ . '/../config/config.php';
date_default_timezone_set($CFG['ZONA_HORARIA']);

require_once __DIR__ . '/../src/BaseDatos.php';
require_once __DIR__ . '/../src/TuyaCliente.php';
require_once __DIR__ . '/../src/Automatizador.php';
require_once __DIR__ . '/../src/Programador.php';

header('Content-Type: application/json; charset=utf-8');

function json_ok(array $dato = [], int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode(['ok' => true] + $dato, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_error(string $mensaje, int $codigo = 400): void
{
    http_response_code($codigo);
    echo json_encode(['ok' => false, 'error' => $mensaje], JSON_UNESCAPED_UNICODE);
    exit;
}

/** Cuerpo JSON de la petición como array (o error 400). */
function cuerpo_json(): array
{
    $crudo = file_get_contents('php://input');
    $dato = json_decode($crudo ?: '', true);
    if (!is_array($dato)) {
        json_error('Cuerpo JSON inválido');
    }
    return $dato;
}

function exigir_metodo(string ...$permitidos): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', $permitidos, true)) {
        json_error('Método no permitido', 405);
    }
}

try {
    $pdo = BaseDatos::pdo($CFG);
} catch (PDOException $e) {
    json_error('Sin conexión a la base de datos', 500);
}
