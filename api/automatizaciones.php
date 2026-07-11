<?php
/**
 * api/automatizaciones.php — CRUD de reglas de automatización.
 *   GET               → listado con nombres de origen/destino
 *   POST              → alta { nombre, dispositivo_origen_id, estado_disparador,
 *                              condiciones?, dispositivo_destino_id, accion,
 *                              retardo_segundos? }
 *   DELETE ?id=N      → baja
 */
require __DIR__ . '/_comun.php';
exigir_metodo('GET', 'POST', 'DELETE');

$metodo = $_SERVER['REQUEST_METHOD'];

if ($metodo === 'GET') {
    $filas = $pdo->query(
        'SELECT a.*, o.nombre AS origen_nombre, d.nombre AS destino_nombre
           FROM automatizaciones a
           JOIN dispositivos o ON o.id = a.dispositivo_origen_id
           JOIN dispositivos d ON d.id = a.dispositivo_destino_id
          ORDER BY a.id DESC'
    )->fetchAll();
    json_ok(['automatizaciones' => $filas]);
}

if ($metodo === 'POST') {
    $c = cuerpo_json();
    $origen  = (int) ($c['dispositivo_origen_id'] ?? 0);
    $destino = (int) ($c['dispositivo_destino_id'] ?? 0);
    $retardo = max(0, (int) ($c['retardo_segundos'] ?? 0));

    $disparador = $c['estado_disparador'] ?? null;
    $accion     = $c['accion'] ?? null;
    if ($origen <= 0 || $destino <= 0 || !is_array($disparador) || !is_array($accion)) {
        json_error('Faltan campos: dispositivo_origen_id, estado_disparador, dispositivo_destino_id, accion');
    }
    $condiciones = isset($c['condiciones']) && is_array($c['condiciones'])
        ? json_encode($c['condiciones'], JSON_UNESCAPED_UNICODE)
        : null;

    $st = $pdo->prepare(
        'INSERT INTO automatizaciones
           (nombre, dispositivo_origen_id, estado_disparador, condiciones,
            dispositivo_destino_id, accion, retardo_segundos)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $st->execute([
        trim((string) ($c['nombre'] ?? '')),
        $origen,
        json_encode($disparador, JSON_UNESCAPED_UNICODE),
        $condiciones,
        $destino,
        json_encode($accion, JSON_UNESCAPED_UNICODE),
        $retardo,
    ]);
    json_ok(['id' => (int) $pdo->lastInsertId()], 201);
}

// DELETE
$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    json_error('Falta id');
}
$st = $pdo->prepare('DELETE FROM automatizaciones WHERE id = ?');
$st->execute([$id]);
json_ok(['borradas' => $st->rowCount()]);
