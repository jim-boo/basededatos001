<?php
/**
 * Copia este archivo como config.local.php y rellena tus credenciales.
 * config.local.php está en .gitignore: NUNCA subas credenciales al repo.
 *
 * En InfinityFree encontrarás los datos de MySQL en el panel
 * (Account → MySQL Databases) y los de Tuya en iot.tuya.com
 * (Cloud → tu proyecto → Overview: Access ID / Access Secret).
 */
return [
    'DB_HOST' => 'sqlXXX.epizy.com',
    'DB_NAME' => 'epiz_12345678_domotica',
    'DB_USER' => 'epiz_12345678',
    'DB_PASS' => 'tu-contraseña',

    'TUYA_BASE_URL'  => 'https://openapi.tuyaeu.com',
    'TUYA_CLIENT_ID' => 'tu-access-id',
    'TUYA_SECRET'    => 'tu-access-secret',

    'CRON_CLAVE' => 'genera-una-clave-larga-y-aleatoria',
];
