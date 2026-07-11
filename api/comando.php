<?php
/**
 * POST api/comando.php
 * Cuerpo: { "dispositivo_id": 3, "comandos": [{"code":"switch_1","value":true}] }
 *
 * Envía la orden a Tuya, refleja el efecto en la caché local (actualización
 * optimista) y pasa el cambio por el motor de automatizaciones, de modo que
 * una acción manual también puede disparar triggers.
 */
require __DIR__ . '/_comun.php';
exigir_metodo('POST');

$cuerpo = cuerpo_json();
$dispositivoId = (int) ($cuerpo['dispositivo_id'] ?? 0);
$comandos = $cuerpo['comandos'] ?? null;

if ($dispositivoId <= 0 || !is_array($comandos) || !$comandos) {
    json_error('Faltan dispositivo_id o comandos');
}
foreach ($comandos as $c) {
    if (!isset($c['code']) || !array_key_exists('value', $c)) {
        json_error('Cada comando necesita code y value');
    }
}

$st = $pdo->prepare('SELECT id, id_tuya FROM dispositivos WHERE id = ?');
$st->execute([$dispositivoId]);
$disp = $st->fetch();
if (!$disp) {
    json_error('Dispositivo no encontrado', 404);
}

if ($CFG['TUYA_CLIENT_ID'] === '') {
    json_error('Tuya no configurado (TUYA_CLIENT_ID vacío)', 503);
}

try {
    $tuya = new TuyaCliente($pdo, $CFG);
    $auto = new Automatizador($pdo, $tuya);

    if (!$tuya->enviarComando($disp['id_tuya'], $comandos)) {
        json_error('Tuya rechazó el comando', 502);
    }
    $auto->actualizarCacheTrasComando($dispositivoId, $comandos);

    // Un cambio manual también puede ser disparador de automatizaciones.
    $cambios = [];
    foreach ($comandos as $c) {
        $cambios[$dispositivoId][$c['code']] = $c['value'];
    }
    $disparadas = $auto->procesarCambios($cambios);

    json_ok(['disparadas' => $disparadas]);
} catch (Throwable $e) {
    json_error('Error comunicando con Tuya: ' . $e->getMessage(), 502);
}
