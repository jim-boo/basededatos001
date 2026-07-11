<?php
declare(strict_types=1);

/**
 * Motor de automatizaciones por cambio de estado (triggers).
 *
 * Flujo: cada vez que el sistema obtiene estados frescos de Tuya (batch de la
 * UI o cron), se comparan con la caché `ultimo_estado_local`. Los codes que
 * cambian se pasan a procesarCambios(), que:
 *   1. Busca automatizaciones activas cuyo origen+disparador coincidan.
 *   2. Evalúa las condiciones AND/OR contra la caché local (coste API cero).
 *   3. Ejecuta la acción al instante (retardo 0) o la encola en cola_acciones.
 */
final class Automatizador
{
    private PDO $pdo;
    private TuyaCliente $tuya;

    public function __construct(PDO $pdo, TuyaCliente $tuya)
    {
        $this->pdo  = $pdo;
        $this->tuya = $tuya;
    }

    /**
     * Actualiza la caché de estados y dispara las automatizaciones oportunas.
     *
     * @param array $frescos  id_tuya => ['online'=>bool,'estados'=>[code=>valor]]
     * @return int  número de automatizaciones disparadas
     */
    public function aplicarEstadosYDisparar(array $frescos): int
    {
        if (!$frescos) {
            return 0;
        }
        $marcas = str_repeat('?,', count($frescos) - 1) . '?';
        $st = $this->pdo->prepare(
            "SELECT id, id_tuya, ultimo_estado_local FROM dispositivos WHERE id_tuya IN ($marcas)"
        );
        $st->execute(array_keys($frescos));

        $cambios = []; // dispositivo_id => [code => valorNuevo]
        $upd = $this->pdo->prepare(
            'UPDATE dispositivos SET ultimo_estado_local = ?, online = ?, actualizado_en = NOW() WHERE id = ?'
        );
        foreach ($st->fetchAll() as $fila) {
            $nuevo    = $frescos[$fila['id_tuya']];
            $anterior = json_decode($fila['ultimo_estado_local'] ?? '{}', true) ?: [];
            foreach ($nuevo['estados'] as $code => $valor) {
                if (!array_key_exists($code, $anterior) || $anterior[$code] !== $valor) {
                    $cambios[(int) $fila['id']][$code] = $valor;
                }
            }
            // Fusionar (el batch puede no devolver todos los codes).
            $fusionado = array_merge($anterior, $nuevo['estados']);
            $upd->execute([json_encode($fusionado, JSON_UNESCAPED_UNICODE), (int) $nuevo['online'], $fila['id']]);
        }
        return $this->procesarCambios($cambios);
    }

    /**
     * @param array $cambios  dispositivo_id => [code => valorNuevo]
     */
    public function procesarCambios(array $cambios): int
    {
        if (!$cambios) {
            return 0;
        }
        $marcas = str_repeat('?,', count($cambios) - 1) . '?';
        $st = $this->pdo->prepare(
            "SELECT a.*, d.id_tuya AS destino_tuya
               FROM automatizaciones a
               JOIN dispositivos d ON d.id = a.dispositivo_destino_id
              WHERE a.activa = 1 AND a.dispositivo_origen_id IN ($marcas)"
        );
        $st->execute(array_keys($cambios));

        $disparadas = 0;
        foreach ($st->fetchAll() as $regla) {
            $disparador = json_decode($regla['estado_disparador'], true);
            if (!is_array($disparador)) {
                continue;
            }
            $code  = $disparador['code'] ?? null;
            $valor = $disparador['valor'] ?? null;
            $delOrigen = $cambios[(int) $regla['dispositivo_origen_id']] ?? [];

            if (!array_key_exists($code, $delOrigen) || !$this->compara($delOrigen[$code], '==', $valor)) {
                continue;
            }
            if (!$this->condicionesSeCumplen($regla['condiciones'])) {
                continue;
            }

            $comandos = json_decode($regla['accion'], true);
            if (!is_array($comandos)) {
                continue;
            }
            $retardo = (int) $regla['retardo_segundos'];
            if ($retardo > 0) {
                $this->encolar((int) $regla['dispositivo_destino_id'], $comandos, $retardo, 'automatizacion:' . $regla['id']);
            } else {
                $this->tuya->enviarComando($regla['destino_tuya'], $comandos);
                $this->actualizarCacheTrasComando((int) $regla['dispositivo_destino_id'], $comandos);
            }
            $disparadas++;
        }
        return $disparadas;
    }

    // ==================== Condiciones AND / OR ====================

    /**
     * condiciones JSON: {"logica":"AND|OR","reglas":[...]}
     *  - {"tipo":"dispositivo","dispositivo_id":N,"code":"...","operador":"==|!=|>|<|>=|<=","valor":X}
     *    → se evalúa contra la caché local, sin llamadas a Tuya.
     *  - {"tipo":"franja_horaria","desde":"22:00","hasta":"07:00"}
     *    → hora del servidor; soporta franjas que cruzan medianoche.
     */
    public function condicionesSeCumplen(?string $json): bool
    {
        if ($json === null || trim($json) === '') {
            return true;
        }
        $cond = json_decode($json, true);
        if (!is_array($cond) || empty($cond['reglas'])) {
            return true;
        }
        $esAnd = strtoupper($cond['logica'] ?? 'AND') !== 'OR';

        foreach ($cond['reglas'] as $regla) {
            $ok = $this->evaluarRegla($regla);
            if ($esAnd && !$ok) {
                return false;
            }
            if (!$esAnd && $ok) {
                return true;
            }
        }
        return $esAnd;
    }

    private function evaluarRegla(array $r): bool
    {
        if (($r['tipo'] ?? '') === 'franja_horaria') {
            $ahora = date('H:i');
            $desde = $r['desde'] ?? '00:00';
            $hasta = $r['hasta'] ?? '23:59';
            return $desde <= $hasta
                ? ($ahora >= $desde && $ahora <= $hasta)
                : ($ahora >= $desde || $ahora <= $hasta); // cruza medianoche
        }
        if (($r['tipo'] ?? '') === 'dispositivo') {
            $st = $this->pdo->prepare('SELECT ultimo_estado_local FROM dispositivos WHERE id = ?');
            $st->execute([(int) ($r['dispositivo_id'] ?? 0)]);
            $estado = json_decode((string) $st->fetchColumn(), true) ?: [];
            if (!array_key_exists($r['code'] ?? '', $estado)) {
                return false;
            }
            return $this->compara($estado[$r['code']], $r['operador'] ?? '==', $r['valor'] ?? null);
        }
        return false;
    }

    private function compara($a, string $op, $b): bool
    {
        switch ($op) {
            case '!=': return $a != $b;
            case '>':  return $a >  $b;
            case '<':  return $a <  $b;
            case '>=': return $a >= $b;
            case '<=': return $a <= $b;
            default:   return $a == $b; // '==' laxo: Tuya mezcla "true"/true/1
        }
    }

    // ==================== Utilidades ====================

    public function encolar(int $dispositivoId, array $comandos, int $retardoSeg, string $origen): void
    {
        $st = $this->pdo->prepare(
            'INSERT INTO cola_acciones (dispositivo_id, comandos, ejecutar_en, origen)
             VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND), ?)'
        );
        $st->execute([$dispositivoId, json_encode($comandos, JSON_UNESCAPED_UNICODE), $retardoSeg, $origen]);
    }

    /** Refleja en la caché el efecto esperado de unos comandos ya enviados. */
    public function actualizarCacheTrasComando(int $dispositivoId, array $comandos): void
    {
        $st = $this->pdo->prepare('SELECT ultimo_estado_local FROM dispositivos WHERE id = ?');
        $st->execute([$dispositivoId]);
        $estado = json_decode((string) $st->fetchColumn(), true) ?: [];
        foreach ($comandos as $c) {
            if (isset($c['code'])) {
                $estado[$c['code']] = $c['value'] ?? null;
            }
        }
        $upd = $this->pdo->prepare(
            'UPDATE dispositivos SET ultimo_estado_local = ?, actualizado_en = NOW() WHERE id = ?'
        );
        $upd->execute([json_encode($estado, JSON_UNESCAPED_UNICODE), $dispositivoId]);
    }
}
