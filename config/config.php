<?php
/**
 * Configuración central. Prioridad:
 *   1. Variables de entorno estándar (getenv) — hostings que las soporten.
 *   2. config.local.php (NO versionado) — vía obligatoria en InfinityFree,
 *      que no permite definir variables de entorno propias.
 */

declare(strict_types=1);

/** Lee de entorno con fallback al fichero local y a un valor por defecto. */
function cfg(string $clave, ?string $porDefecto = null): ?string
{
    static $local = null;
    if ($local === null) {
        $ruta = __DIR__ . '/config.local.php';
        $local = is_file($ruta) ? require $ruta : [];
    }
    $env = getenv($clave);
    if ($env !== false && $env !== '') {
        return $env;
    }
    return $local[$clave] ?? $porDefecto;
}

return [
    // --- Base de datos (InfinityFree: sqlXXX.epizy.com / usuario epiz_...) ---
    // DB_DSN (opcional) tiene prioridad: permite SQLite/PostgreSQL en pruebas.
    'DB_DSN'  => cfg('DB_DSN'),
    'DB_HOST' => cfg('DB_HOST', 'localhost'),
    'DB_NAME' => cfg('DB_NAME', 'casa_domotica'),
    'DB_USER' => cfg('DB_USER', 'root'),
    'DB_PASS' => cfg('DB_PASS', ''),

    // --- Tuya Cloud (proyecto en iot.tuya.com) ---
    // Endpoint según región del proyecto:
    //   EU: https://openapi.tuyaeu.com   US: https://openapi.tuyaus.com
    //   CN: https://openapi.tuyacn.com   IN: https://openapi.tuyain.com
    'TUYA_BASE_URL'  => cfg('TUYA_BASE_URL', 'https://openapi.tuyaeu.com'),
    'TUYA_CLIENT_ID' => cfg('TUYA_CLIENT_ID', ''),
    'TUYA_SECRET'    => cfg('TUYA_SECRET', ''),

    // --- Cron y rendimiento ---
    'CRON_CLAVE'          => cfg('CRON_CLAVE', 'cambia-esta-clave-secreta'),
    'CRON_PRESUPUESTO_SEG'=> (int) cfg('CRON_PRESUPUESTO_SEG', '20'),
    // Frescura mínima de la caché antes de volver a llamar a Tuya (anti-cuota)
    'ESTADOS_TTL_SEG'     => (int) cfg('ESTADOS_TTL_SEG', '10'),
    // Tolerancia del programador horario (crones tardíos)
    'HORARIO_TOLERANCIA_SEG' => (int) cfg('HORARIO_TOLERANCIA_SEG', '600'),
    'ZONA_HORARIA'        => cfg('ZONA_HORARIA', 'Europe/Madrid'),
];
