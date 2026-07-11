<?php
declare(strict_types=1);

/**
 * cron/cron.php — Punto de entrada del cron (cada 1-5 minutos).
 *
 * Invocación (cron de InfinityFree o cron-job.org):
 *   https://tu-dominio.epizy.com/cron/cron.php?clave=TU_CRON_CLAVE
 *
 * Diseñado para hosting compartido:
 *   - Presupuesto de tiempo autolimitado (CRON_PRESUPUESTO_SEG, < max_execution_time).
 *   - GET_LOCK de MySQL: si otro cron sigue vivo, este sale al instante.
 *   - Mínimas llamadas a Tuya: solo comandos vencidos y UN batch con los
 *     dispositivos que son origen o condición de automatizaciones activas.
 *
 * Ciclo:
 *   1. Drenar cola_acciones (retardos vencidos).
 *   2. Evaluar el programador horario (100 % local) y ejecutar lo que toque.
 *   3. Refrescar en batch los dispositivos "vigilados" → disparar triggers.
 */

$CFG = require __DIR__ . '/../config/config.php';
date_default_timezone_set($CFG['ZONA_HORARIA']);

require_once __DIR__ . '/../src/BaseDatos.php';
require_once __DIR__ . '/../src/TuyaCliente.php';
require_once __DIR__ . '/../src/Automatizador.php';
require_once __DIR__ . '/../src/Programador.php';

header('Content-Type: application/json; charset=utf-8');

// ---- 1. Autenticación por clave secreta ----
$clave = (string) ($_GET['clave'] ?? '');
if (!hash_equals($CFG['CRON_CLAVE'], $clave)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Clave incorrecta']);
    exit;
}

$inicio = microtime(true);
$presupuesto = max(5, $CFG['CRON_PRESUPUESTO_SEG']);
$quedaTiempo = static fn (): bool => (microtime(true) - $GLOBALS['inicio']) < $GLOBALS['presupuesto'];

$pdo = BaseDatos::pdo($CFG);

// ---- 2. Cerrojo anti-solapamiento ----
$cerrojo = $pdo->query("SELECT GET_LOCK('cron_domotica', 0)")->fetchColumn();
if ((int) $cerrojo !== 1) {
    echo json_encode(['ok' => true, 'saltado' => 'otro cron en ejecución']);
    exit;
}

$informe = ['ok' => true, 'cola' => 0, 'horarios' => 0, 'triggers' => 0];

try {
    $tuya = new TuyaCliente($pdo, $CFG);
    $auto = new Automatizador($pdo, $tuya);
    $prog = new Programador($pdo, $tuya, $auto, $CFG['HORARIO_TOLERANCIA_SEG']);

    // ---- 3. Retardos vencidos ----
    if ($quedaTiempo()) {
        $informe['cola'] = $prog->procesarCola();
    }

    // ---- 4. Programador horario (evaluación local) ----
    if ($quedaTiempo()) {
        $informe['horarios'] = $prog->procesarHorarios();
    }

    // ---- 5. Sondeo de disparadores: SOLO dispositivos vigilados ----
    // (origen de automatización activa o referenciado en sus condiciones)
    if ($quedaTiempo()) {
        $vigilados = $pdo->query(
            'SELECT DISTINCT d.id_tuya
               FROM automatizaciones a
               JOIN dispositivos d ON d.id = a.dispositivo_origen_id
              WHERE a.activa = 1'
        )->fetchAll(PDO::FETCH_COLUMN);

        // Dispositivos citados en condiciones {"tipo":"dispositivo","dispositivo_id":N}
        $condiciones = $pdo->query(
            "SELECT condiciones FROM automatizaciones WHERE activa = 1 AND condiciones IS NOT NULL"
        )->fetchAll(PDO::FETCH_COLUMN);
        $idsCondicion = [];
        foreach ($condiciones as $json) {
            foreach ((json_decode((string) $json, true)['reglas'] ?? []) as $r) {
                if (($r['tipo'] ?? '') === 'dispositivo' && !empty($r['dispositivo_id'])) {
                    $idsCondicion[] = (int) $r['dispositivo_id'];
                }
            }
        }
        if ($idsCondicion) {
            $marcas = str_repeat('?,', count($idsCondicion) - 1) . '?';
            $st = $pdo->prepare("SELECT id_tuya FROM dispositivos WHERE id IN ($marcas)");
            $st->execute(array_values(array_unique($idsCondicion)));
            $vigilados = array_merge($vigilados, $st->fetchAll(PDO::FETCH_COLUMN));
        }

        $vigilados = array_values(array_unique($vigilados));
        if ($vigilados && $CFG['TUYA_CLIENT_ID'] !== '') {
            $frescos = $tuya->estadosBatch($vigilados);
            $informe['triggers'] = $auto->aplicarEstadosYDisparar($frescos);
        }
    }

    $informe['duracion_ms'] = (int) round((microtime(true) - $inicio) * 1000);
} catch (Throwable $e) {
    $informe['ok'] = false;
    $informe['error'] = $e->getMessage();
} finally {
    $pdo->query("SELECT RELEASE_LOCK('cron_domotica')");
}

echo json_encode($informe, JSON_UNESCAPED_UNICODE);
