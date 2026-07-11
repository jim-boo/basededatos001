<?php
declare(strict_types=1);

/**
 * Programador horario avanzado + drenaje de la cola de acciones diferidas.
 * Toda la evaluación de patrones (hora, días de semana, semanas del mes,
 * meses) es LOCAL: solo se contacta con Tuya con la lista final de comandos.
 */
final class Programador
{
    private PDO $pdo;
    private TuyaCliente $tuya;
    private Automatizador $auto;
    private int $toleranciaSeg;

    public function __construct(PDO $pdo, TuyaCliente $tuya, Automatizador $auto, int $toleranciaSeg = 600)
    {
        $this->pdo  = $pdo;
        $this->tuya = $tuya;
        $this->auto = $auto;
        $this->toleranciaSeg = $toleranciaSeg;
    }

    /**
     * Ejecuta los horarios que "tocan" ahora mismo.
     * Robusto frente a crones cada 1-5 min o con retraso: ventana de
     * tolerancia + ultima_ejecucion como anti-duplicado.
     */
    public function procesarHorarios(): int
    {
        $st = $this->pdo->query(
            "SELECT h.*, d.id_tuya
               FROM horarios h
               JOIN dispositivos d ON d.id = h.dispositivo_id
              WHERE h.activa = 1"
        );

        $ahora = new DateTimeImmutable('now');
        $ejecutados = 0;

        foreach ($st->fetchAll() as $h) {
            if (!$this->patronCoincide($h, $ahora)) {
                continue;
            }
            $programado = new DateTimeImmutable($ahora->format('Y-m-d') . ' ' . $h['hora']);
            $delta = $ahora->getTimestamp() - $programado->getTimestamp();
            if ($delta < 0 || $delta > $this->toleranciaSeg) {
                continue; // aún no toca, o llegó demasiado tarde
            }
            if ($h['ultima_ejecucion'] !== null
                && new DateTimeImmutable($h['ultima_ejecucion']) >= $programado) {
                continue; // ya disparado en esta ocurrencia
            }

            $comandos = json_decode($h['accion_estado'], true);
            if (is_array($comandos) && $this->tuya->enviarComando($h['id_tuya'], $comandos)) {
                $this->auto->actualizarCacheTrasComando((int) $h['dispositivo_id'], $comandos);
                $ejecutados++;
            }
            // Marcar SIEMPRE para no martillear la API con una regla rota.
            $upd = $this->pdo->prepare('UPDATE horarios SET ultima_ejecucion = NOW() WHERE id = ?');
            $upd->execute([$h['id']]);
        }
        return $ejecutados;
    }

    /**
     * Patrones de repetición: días de semana (L..D), semana ordinal del
     * mes (1..5) y mes (1..12). SET vacío o NULL = "todos".
     */
    private function patronCoincide(array $h, DateTimeImmutable $ahora): bool
    {
        // Día de la semana: date('N') → 1=lunes..7=domingo
        $dias = ['1' => 'L', '2' => 'M', '3' => 'X', '4' => 'J', '5' => 'V', '6' => 'S', '7' => 'D'];
        if (!$this->enSet($h['dias_semana'], $dias[$ahora->format('N')])) {
            return false;
        }
        // Semana ordinal del mes: día 1-7 → 1ª, 8-14 → 2ª, ...
        $semana = (string) (int) ceil((int) $ahora->format('j') / 7);
        if (!$this->enSet($h['semanas_mes'], $semana)) {
            return false;
        }
        // Mes del año (sin cero inicial)
        if (!$this->enSet($h['meses'], $ahora->format('n'))) {
            return false;
        }
        return true;
    }

    /** true si el SET es NULL/vacío (= todos) o contiene el valor. */
    private function enSet(?string $set, string $valor): bool
    {
        if ($set === null || $set === '') {
            return true;
        }
        return in_array($valor, explode(',', $set), true);
    }

    /**
     * Drena las acciones diferidas vencidas (retardos de automatizaciones).
     * Limita el lote para respetar el presupuesto de tiempo del cron.
     */
    public function procesarCola(int $maxLote = 25): int
    {
        $st = $this->pdo->prepare(
            "SELECT c.id, c.dispositivo_id, c.comandos, d.id_tuya
               FROM cola_acciones c
               JOIN dispositivos d ON d.id = c.dispositivo_id
              WHERE c.estado = 'pendiente' AND c.ejecutar_en <= NOW()
              ORDER BY c.ejecutar_en
              LIMIT " . (int) $maxLote
        );
        $st->execute();

        $ok = 0;
        $marcar = $this->pdo->prepare(
            "UPDATE cola_acciones SET estado = ?, intentos = intentos + 1 WHERE id = ?"
        );
        foreach ($st->fetchAll() as $fila) {
            $comandos = json_decode($fila['comandos'], true);
            $exito = false;
            if (is_array($comandos)) {
                try {
                    $exito = $this->tuya->enviarComando($fila['id_tuya'], $comandos);
                } catch (Throwable $e) {
                    $exito = false;
                }
            }
            if ($exito) {
                $this->auto->actualizarCacheTrasComando((int) $fila['dispositivo_id'], $comandos);
                $ok++;
            }
            $marcar->execute([$exito ? 'ejecutada' : 'error', $fila['id']]);
        }
        return $ok;
    }
}
