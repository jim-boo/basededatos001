<?php
declare(strict_types=1);

/**
 * Singleton de conexión PDO. Prepared statements reales (sin emulación),
 * utf8mb4 y excepciones: lo mínimo imprescindible y nada más.
 */
final class BaseDatos
{
    private static ?PDO $pdo = null;

    private function __construct() {}

    public static function pdo(array $cfg): PDO
    {
        if (self::$pdo === null) {
            // DB_DSN permite otros motores (pruebas con SQLite, PostgreSQL…);
            // por defecto, MySQL con los parámetros estándar del hosting.
            $dsn = $cfg['DB_DSN'] ?? sprintf(
                'mysql:host=%s;dbname=%s;charset=utf8mb4',
                $cfg['DB_HOST'],
                $cfg['DB_NAME']
            );
            self::$pdo = new PDO($dsn, $cfg['DB_USER'], $cfg['DB_PASS'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                // InfinityFree corta conexiones lentas: timeout corto.
                PDO::ATTR_TIMEOUT            => 5,
            ]);
        }
        return self::$pdo;
    }

    // ---------- Ajustes clave/valor (token Tuya, marcas de tiempo…) ----------

    public static function ajusteLeer(PDO $pdo, string $clave): ?string
    {
        $st = $pdo->prepare('SELECT valor FROM ajustes WHERE clave = ?');
        $st->execute([$clave]);
        $v = $st->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    public static function ajusteEscribir(PDO $pdo, string $clave, string $valor): void
    {
        $st = $pdo->prepare(
            'INSERT INTO ajustes (clave, valor) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor)'
        );
        $st->execute([$clave, $valor]);
    }
}
