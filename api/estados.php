<?php
/**
 * GET api/estados.php[?planta_id=N | ?habitacion_id=N]
 *
 * Refresco de estados del ámbito solicitado con UNA llamada batch a Tuya
 * (GET /v2.0/cloud/thing/batch, troceada a 20 IDs). Prohibidas las
 * peticiones individuales.
 *
 * Anti-cuota: si TODOS los dispositivos del ámbito se actualizaron hace
 * menos de ESTADOS_TTL_SEG, se sirve la caché sin llamar a Tuya.
 *
 * Además, los cambios detectados alimentan el motor de automatizaciones.
 */
require __DIR__ . '/_comun.php';
exigir_metodo('GET');

$condicion = '1=1';
$parametros = [];
if (isset($_GET['habitacion_id'])) {
    $condicion = 'habitacion_id = ?';
    $parametros[] = (int) $_GET['habitacion_id'];
} elseif (isset($_GET['planta_id'])) {
    $condicion = 'habitacion_id IN (SELECT id FROM habitaciones WHERE planta_id = ?)';
    $parametros[] = (int) $_GET['planta_id'];
}

$st = $pdo->prepare(
    "SELECT id, id_tuya, actualizado_en FROM dispositivos WHERE $condicion"
);
$st->execute($parametros);
$filas = $st->fetchAll();
if (!$filas) {
    json_ok(['dispositivos' => [], 'origen' => 'vacio']);
}

// ---- Throttle de frescura: ¿la caché es lo bastante reciente? ----
$limite = time() - $CFG['ESTADOS_TTL_SEG'];
$necesitaRefresco = false;
foreach ($filas as $f) {
    if ($f['actualizado_en'] === null || strtotime($f['actualizado_en']) < $limite) {
        $necesitaRefresco = true;
        break;
    }
}

$origen = 'cache';
if ($necesitaRefresco && $CFG['TUYA_CLIENT_ID'] !== '') {
    try {
        $tuya = new TuyaCliente($pdo, $CFG);
        $auto = new Automatizador($pdo, $tuya);
        $frescos = $tuya->estadosBatch(array_column($filas, 'id_tuya'));
        $auto->aplicarEstadosYDisparar($frescos);
        $origen = 'tuya';
    } catch (Throwable $e) {
        $origen = 'cache-error-tuya'; // degradación elegante: servir caché
    }
}

// ---- Devolver estados (ya frescos o cacheados) ----
$st = $pdo->prepare(
    "SELECT id, id_tuya, ultimo_estado_local, online, actualizado_en
       FROM dispositivos WHERE $condicion"
);
$st->execute($parametros);
$salida = [];
foreach ($st->fetchAll() as $d) {
    $salida[] = [
        'id'             => (int) $d['id'],
        'estado'         => json_decode($d['ultimo_estado_local'] ?? '{}', true) ?: [],
        'online'         => (bool) $d['online'],
        'actualizado_en' => $d['actualizado_en'],
    ];
}
json_ok(['dispositivos' => $salida, 'origen' => $origen]);
