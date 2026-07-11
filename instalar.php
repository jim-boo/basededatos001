<?php
declare(strict_types=1);

/**
 * instalar.php — Instalador de un solo archivo para InfinityFree.
 *
 * Uso: sube SOLO este archivo a htdocs/ con el administrador de archivos
 * del panel (o FTP), ábrelo en el navegador y rellena el formulario.
 *
 * Hace todo lo demás por ti:
 *   1. Comprueba requisitos (curl, zip, pdo_mysql).
 *   2. Valida la conexión a tu base de datos MySQL.
 *   3. Descarga el código de GitHub (rama configurada) y lo extrae aquí.
 *   4. Escribe config/config.local.php con tus credenciales.
 *   5. Crea las tablas ejecutando sql/esquema.sql (semilla opcional).
 *   6. Te da la URL del cron lista para copiar y se autodestruye.
 *
 * Seguridad: solo funciona si config/config.local.php NO existe todavía
 * (primera instalación). Bórralo del servidor cuando termine.
 */

const REPO = 'jim-boo/basededatos001';
const RAMA = 'claude/pill-blind-control-app-gd5oe0';
// Carpetas/archivos del repo que se despliegan en el hosting (el resto, como
// android/ o .github/, no pinta nada en htdocs).
const DESPLEGAR = ['api', 'src', 'config', 'cron', 'css', 'js', 'sql', 'index.html', 'README.md', 'ARQUITECTURA.md'];

error_reporting(E_ALL);
ini_set('display_errors', '0');
set_time_limit(120);

$yaInstalado = is_file(__DIR__ . '/config/config.local.php');

// ---------- Autodestrucción tras instalar ----------
if (($_POST['accion'] ?? '') === 'borrar_instalador') {
    @unlink(__FILE__);
    header('Location: index.html');
    exit;
}

// ---------- Lógica de instalación ----------
$resultado = null;
if (($_POST['accion'] ?? '') === 'instalar' && !$yaInstalado) {
    $resultado = instalar($_POST);
}

function instalar(array $p): array
{
    $pasos = [];
    $error = null;

    try {
        // 1. Requisitos
        foreach (['curl', 'zip', 'pdo_mysql'] as $ext) {
            if (!extension_loaded($ext)) {
                throw new RuntimeException("Falta la extensión PHP «{$ext}» en este hosting.");
            }
        }
        $pasos[] = 'Requisitos PHP correctos (curl, zip, pdo_mysql)';

        // 2. Validar credenciales de BD ANTES de tocar nada
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', trim($p['db_host']), trim($p['db_name']));
        $pdo = new PDO($dsn, trim($p['db_user']), $p['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 8,
        ]);
        $pasos[] = 'Conexión a MySQL verificada';

        // 3. Descargar el código desde GitHub
        $zipTmp = tempnam(sys_get_temp_dir(), 'casa') . '.zip';
        $url = 'https://codeload.github.com/' . REPO . '/zip/refs/heads/' . RAMA;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_USERAGENT => 'instalador-casa-domotica',
        ]);
        $zipDatos = curl_exec($ch);
        $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($zipDatos === false || $codigo !== 200) {
            throw new RuntimeException("No se pudo descargar el código de GitHub (HTTP {$codigo}). ¿El hosting permite conexiones salientes?");
        }
        file_put_contents($zipTmp, $zipDatos);
        $pasos[] = 'Código descargado de GitHub (' . round(strlen($zipDatos) / 1024) . ' KB)';

        // 4. Extraer y copiar solo lo necesario
        $zip = new ZipArchive();
        if ($zip->open($zipTmp) !== true) {
            throw new RuntimeException('El ZIP descargado no se pudo abrir.');
        }
        $tmpDir = sys_get_temp_dir() . '/casa_' . bin2hex(random_bytes(4));
        mkdir($tmpDir, 0755, true);
        $zip->extractTo($tmpDir);
        $zip->close();
        @unlink($zipTmp);

        $raices = glob($tmpDir . '/*', GLOB_ONLYDIR);
        if (!$raices) {
            throw new RuntimeException('El ZIP no contiene la estructura esperada.');
        }
        $origen = $raices[0];
        $copiados = 0;
        foreach (DESPLEGAR as $elemento) {
            $desde = $origen . '/' . $elemento;
            $hasta = __DIR__ . '/' . $elemento;
            if (is_dir($desde)) {
                $copiados += copiarDir($desde, $hasta);
            } elseif (is_file($desde)) {
                copy($desde, $hasta);
                $copiados++;
            }
        }
        borrarDir($tmpDir);
        $pasos[] = "Aplicación desplegada ({$copiados} archivos)";

        // 5. Escribir config.local.php
        $claveCron = trim($p['cron_clave']) !== '' ? trim($p['cron_clave']) : bin2hex(random_bytes(16));
        $config = [
            'DB_HOST' => trim($p['db_host']),
            'DB_NAME' => trim($p['db_name']),
            'DB_USER' => trim($p['db_user']),
            'DB_PASS' => $p['db_pass'],
            'TUYA_BASE_URL' => $p['tuya_region'],
            'TUYA_CLIENT_ID' => trim($p['tuya_id']),
            'TUYA_SECRET' => trim($p['tuya_secret']),
            'CRON_CLAVE' => $claveCron,
        ];
        if (!is_dir(__DIR__ . '/config')) {
            mkdir(__DIR__ . '/config', 0755, true);
        }
        file_put_contents(
            __DIR__ . '/config/config.local.php',
            "<?php\n// Generado por instalar.php el " . date('Y-m-d H:i') . "\nreturn " . var_export($config, true) . ";\n"
        );
        $pasos[] = 'config/config.local.php escrito';

        // 6. Crear tablas (semilla opcional)
        $sql = file_get_contents(__DIR__ . '/sql/esquema.sql');
        if ($sql === false) {
            throw new RuntimeException('No se encontró sql/esquema.sql tras el despliegue.');
        }
        $conSemilla = !empty($p['semilla']);
        // Si ya hay datos, jamás re-sembrar aunque esté marcado.
        try {
            $hayDatos = (int) $pdo->query('SELECT COUNT(*) FROM plantas')->fetchColumn() > 0;
        } catch (PDOException $e) {
            $hayDatos = false; // la tabla aún no existe
        }
        $creadas = 0;
        $insertadas = 0;
        foreach (dividirSql($sql) as $sentencia) {
            $esInsert = stripos(ltrim($sentencia), 'INSERT') === 0;
            if ($esInsert && (!$conSemilla || $hayDatos)) {
                continue;
            }
            $pdo->exec($sentencia);
            $esInsert ? $insertadas++ : $creadas++;
        }
        $pasos[] = "Esquema aplicado ({$creadas} sentencias DDL" . ($insertadas ? ", {$insertadas} inserciones de ejemplo" : '') . ')';

        return ['ok' => true, 'pasos' => $pasos, 'cron_clave' => $claveCron];
    } catch (Throwable $e) {
        return ['ok' => false, 'pasos' => $pasos, 'error' => $e->getMessage()];
    }
}

/** Divide un .sql en sentencias, ignorando comentarios de línea. */
function dividirSql(string $sql): array
{
    $lineas = array_filter(
        explode("\n", $sql),
        static fn ($l) => !preg_match('/^\s*--/', $l)
    );
    $sentencias = array_map('trim', explode(';', implode("\n", $lineas)));
    return array_values(array_filter($sentencias, static fn ($s) => $s !== ''));
}

function copiarDir(string $desde, string $hasta): int
{
    $n = 0;
    if (!is_dir($hasta)) {
        mkdir($hasta, 0755, true);
    }
    foreach (scandir($desde) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $o = "$desde/$item";
        $d = "$hasta/$item";
        if (is_dir($o)) {
            $n += copiarDir($o, $d);
        } else {
            copy($o, $d);
            $n++;
        }
    }
    return $n;
}

function borrarDir(string $dir): void
{
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        is_dir("$dir/$item") ? borrarDir("$dir/$item") : @unlink("$dir/$item");
    }
    @rmdir($dir);
}

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

$urlBase = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'tu-dominio')
    . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalador · Casa Domótica</title>
<style>
  body{font-family:system-ui,sans-serif;background:#f1f5f9;color:#0f172a;margin:0;padding:24px;display:flex;justify-content:center}
  .caja{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:28px;max-width:560px;width:100%;box-shadow:0 1px 3px rgba(0,0,0,.1)}
  h1{font-size:1.3rem;margin:0 0 4px}
  p.sub{color:#64748b;margin:0 0 20px;font-size:.9rem}
  label{display:block;font-size:.82rem;font-weight:600;color:#64748b;margin:14px 0 4px}
  input,select{width:100%;padding:10px 12px;border:1px solid #e2e8f0;border-radius:10px;font-size:.95rem;box-sizing:border-box}
  button{margin-top:22px;width:100%;padding:12px;border:0;border-radius:10px;background:#2563eb;color:#fff;font-size:1rem;font-weight:600;cursor:pointer}
  button.rojo{background:#dc2626}
  .paso{padding:8px 12px;border-left:3px solid #16a34a;background:#f0fdf4;margin:6px 0;font-size:.9rem}
  .error{padding:12px;border-left:3px solid #dc2626;background:#fef2f2;margin:12px 0;font-size:.9rem}
  .cron{background:#f8fafc;border:1px dashed #cbd5e1;padding:10px;border-radius:8px;font-family:monospace;font-size:.8rem;word-break:break-all;margin:8px 0}
  .check{display:flex;gap:8px;align-items:center;margin-top:14px;font-size:.9rem}
  .check input{width:auto}
  h2{font-size:1.05rem;margin:20px 0 8px}
</style>
</head>
<body>
<div class="caja">
<?php if ($yaInstalado && !$resultado): ?>
  <h1>✅ Ya instalado</h1>
  <p class="sub">Existe <code>config/config.local.php</code>, así que la aplicación ya está configurada.
  Por seguridad este instalador no vuelve a ejecutarse.</p>
  <p><a href="index.html">→ Abrir Casa Domótica</a></p>
  <form method="post"><input type="hidden" name="accion" value="borrar_instalador">
    <button class="rojo">🗑️ Borrar instalar.php del servidor (recomendado)</button></form>

<?php elseif ($resultado && $resultado['ok']): ?>
  <h1>🎉 Instalación completada</h1>
  <?php foreach ($resultado['pasos'] as $paso): ?><div class="paso">✓ <?= h($paso) ?></div><?php endforeach; ?>
  <h2>Último paso manual: el cron</h2>
  <p class="sub">Crea un cron (panel de InfinityFree o <a href="https://cron-job.org" target="_blank">cron-job.org</a>)
  cada 1-5 minutos apuntando a:</p>
  <div class="cron"><?= h($urlBase) ?>/cron/cron.php?clave=<?= h($resultado['cron_clave']) ?></div>
  <p><a href="index.html">→ Abrir Casa Domótica</a></p>
  <form method="post"><input type="hidden" name="accion" value="borrar_instalador">
    <button class="rojo">🗑️ Borrar instalar.php y terminar</button></form>

<?php else: ?>
  <h1>🏠 Instalador de Casa Domótica</h1>
  <p class="sub">Rellena los datos y el instalador descargará la aplicación desde GitHub
  (<code><?= h(REPO) ?></code>), creará las tablas y dejará todo funcionando.</p>

  <?php if ($resultado && !$resultado['ok']): ?>
    <?php foreach ($resultado['pasos'] as $paso): ?><div class="paso">✓ <?= h($paso) ?></div><?php endforeach; ?>
    <div class="error">❌ <?= h($resultado['error']) ?></div>
  <?php endif; ?>

  <form method="post">
    <input type="hidden" name="accion" value="instalar">
    <h2>MySQL (panel de InfinityFree → MySQL Databases)</h2>
    <label>Servidor (MySQL Host Name)</label>
    <input name="db_host" required placeholder="sql123.infinityfree.com" value="<?= h($_POST['db_host'] ?? '') ?>">
    <label>Base de datos</label>
    <input name="db_name" required placeholder="if0_12345678_domotica" value="<?= h($_POST['db_name'] ?? '') ?>">
    <label>Usuario</label>
    <input name="db_user" required placeholder="if0_12345678" value="<?= h($_POST['db_user'] ?? '') ?>">
    <label>Contraseña</label>
    <input name="db_pass" type="password" required>

    <h2>Tuya Cloud (iot.tuya.com → tu proyecto → Overview)</h2>
    <label>Región del proyecto</label>
    <select name="tuya_region">
      <option value="https://openapi.tuyaeu.com">Europa (tuyaeu)</option>
      <option value="https://openapi.tuyaus.com">América (tuyaus)</option>
      <option value="https://openapi.tuyain.com">India (tuyain)</option>
      <option value="https://openapi.tuyacn.com">China (tuyacn)</option>
    </select>
    <label>Access ID / Client ID</label>
    <input name="tuya_id" required value="<?= h($_POST['tuya_id'] ?? '') ?>">
    <label>Access Secret / Client Secret</label>
    <input name="tuya_secret" type="password" required>

    <h2>Cron</h2>
    <label>Clave secreta del cron (déjala vacía para generarla)</label>
    <input name="cron_clave" placeholder="(automática)">

    <div class="check">
      <input type="checkbox" name="semilla" id="semilla" value="1">
      <label for="semilla" style="margin:0">Incluir datos de ejemplo (plantas, habitaciones y dispositivos demo)</label>
    </div>

    <button>🚀 Instalar</button>
  </form>
<?php endif; ?>
</div>
</body>
</html>
