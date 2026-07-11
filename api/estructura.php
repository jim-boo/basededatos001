<?php
/**
 * GET api/estructura.php
 * Árbol completo plantas → habitaciones → dispositivos con el último estado
 * CACHEADO. No toca Tuya: renderizado instantáneo de la UI.
 */
require __DIR__ . '/_comun.php';
exigir_metodo('GET');

$plantas = $pdo->query('SELECT id, nombre, orden FROM plantas ORDER BY orden, nombre')->fetchAll();
$habitaciones = $pdo->query(
    'SELECT h.id, h.planta_id, h.nombre, h.orden
       FROM habitaciones h
       JOIN plantas p ON p.id = h.planta_id
      ORDER BY p.orden, h.orden, h.nombre'
)->fetchAll();
$dispositivos = $pdo->query(
    'SELECT id, id_tuya, habitacion_id, nombre, tipo, icono,
            ultimo_estado_local, dps_mapping, online, actualizado_en
       FROM dispositivos ORDER BY nombre'
)->fetchAll();

foreach ($dispositivos as &$d) {
    $d['estado']  = json_decode($d['ultimo_estado_local'] ?? '{}', true) ?: [];
    $d['mapping'] = json_decode($d['dps_mapping'] ?? '{}', true) ?: [];
    unset($d['ultimo_estado_local'], $d['dps_mapping']);
    $d['id'] = (int) $d['id'];
    $d['habitacion_id'] = (int) $d['habitacion_id'];
    $d['online'] = (bool) $d['online'];
}
unset($d);

json_ok([
    'plantas'       => $plantas,
    'habitaciones'  => $habitaciones,
    'dispositivos'  => $dispositivos,
]);
