<?php
/**
 * api/horarios.php — CRUD del programador horario.
 *   GET          → listado con nombre del dispositivo
 *   POST         → alta { dispositivo_id, hora:"HH:MM", dias_semana?:["L","V"],
 *                         semanas_mes?:["1","3"], meses?:["6","7"], accion_estado }
 *                  (listas vacías o ausentes = "todos")
 *   DELETE ?id=N → baja
 */
require __DIR__ . '/_comun.php';
exigir_metodo('GET', 'POST', 'DELETE');

$metodo = $_SERVER['REQUEST_METHOD'];

if ($metodo === 'GET') {
    $filas = $pdo->query(
        'SELECT h.*, d.nombre AS dispositivo_nombre
           FROM horarios h
           JOIN dispositivos d ON d.id = h.dispositivo_id
          ORDER BY h.hora'
    )->fetchAll();
    json_ok(['horarios' => $filas]);
}

if ($metodo === 'POST') {
    $c = cuerpo_json();
    $dispositivo = (int) ($c['dispositivo_id'] ?? 0);
    $hora = (string) ($c['hora'] ?? '');
    $accion = $c['accion_estado'] ?? null;

    if ($dispositivo <= 0 || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $hora) || !is_array($accion)) {
        json_error('Faltan campos: dispositivo_id, hora (HH:MM), accion_estado');
    }

    $set = static function ($lista, array $validos): ?string {
        if (!is_array($lista) || !$lista) {
            return null; // NULL = todos
        }
        $filtrado = array_values(array_intersect(array_map('strval', $lista), $validos));
        return $filtrado ? implode(',', $filtrado) : null;
    };

    $st = $pdo->prepare(
        'INSERT INTO horarios (dispositivo_id, hora, dias_semana, semanas_mes, meses, accion_estado)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $st->execute([
        $dispositivo,
        strlen($hora) === 5 ? $hora . ':00' : $hora,
        $set($c['dias_semana'] ?? null, ['L', 'M', 'X', 'J', 'V', 'S', 'D']),
        $set($c['semanas_mes'] ?? null, ['1', '2', '3', '4', '5']),
        $set($c['meses'] ?? null, ['1','2','3','4','5','6','7','8','9','10','11','12']),
        json_encode($accion, JSON_UNESCAPED_UNICODE),
    ]);
    json_ok(['id' => (int) $pdo->lastInsertId()], 201);
}

// DELETE
$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    json_error('Falta id');
}
$st = $pdo->prepare('DELETE FROM horarios WHERE id = ?');
$st->execute([$id]);
json_ok(['borrados' => $st->rowCount()]);
