<?php
declare(strict_types=1);

/**
 * Cliente mínimo de Tuya Cloud OpenAPI (firma v2, HMAC-SHA256).
 *
 * Optimizaciones para hosting compartido / cuota gratuita:
 *  - Token cacheado en la tabla `ajustes` (caduca ~2 h; se renueva con 60 s
 *    de margen). Una renovación por caducidad, nunca por petición.
 *  - Lecturas de estado EXCLUSIVAMENTE por lotes con
 *    GET /v2.0/cloud/thing/batch (troceadas a 20 IDs, límite del endpoint).
 *  - cURL con timeouts cortos para no agotar max_execution_time.
 */
final class TuyaCliente
{
    private const MAX_IDS_POR_LOTE = 20;
    private const MARGEN_TOKEN_SEG = 60;

    private PDO $pdo;
    private string $baseUrl;
    private string $clientId;
    private string $secreto;
    private ?string $token = null;

    public function __construct(PDO $pdo, array $cfg)
    {
        $this->pdo      = $pdo;
        $this->baseUrl  = rtrim($cfg['TUYA_BASE_URL'], '/');
        $this->clientId = $cfg['TUYA_CLIENT_ID'];
        $this->secreto  = $cfg['TUYA_SECRET'];
    }

    // ==================== API pública ====================

    /**
     * Estados de varios dispositivos en UNA llamada por cada 20 IDs.
     * Devuelve mapa id_tuya => ['online' => bool, 'estados' => [code => valor]].
     */
    public function estadosBatch(array $idsTuya): array
    {
        $resultado = [];
        foreach (array_chunk(array_values(array_unique($idsTuya)), self::MAX_IDS_POR_LOTE) as $lote) {
            $ruta = '/v2.0/cloud/thing/batch?device_ids=' . implode(',', $lote);
            $resp = $this->peticion('GET', $ruta);
            foreach (($resp['result'] ?? []) as $disp) {
                $estados = [];
                foreach (($disp['status'] ?? []) as $s) {
                    $estados[$s['code']] = $s['value'];
                }
                $resultado[$disp['id']] = [
                    'online'  => (bool) ($disp['is_online'] ?? $disp['online'] ?? true),
                    'estados' => $estados,
                ];
            }
        }
        return $resultado;
    }

    /**
     * Envía comandos [{code, value}, ...] a un dispositivo.
     */
    public function enviarComando(string $idTuya, array $comandos): bool
    {
        $resp = $this->peticion(
            'POST',
            "/v1.0/iot-03/devices/{$idTuya}/commands",
            ['commands' => $comandos]
        );
        return (bool) ($resp['success'] ?? false);
    }

    // ==================== Token con caché en BD ====================

    private function obtenerToken(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }
        $cache = BaseDatos::ajusteLeer($this->pdo, 'tuya_token');
        if ($cache !== null) {
            $dato = json_decode($cache, true);
            if (is_array($dato) && ($dato['expira'] ?? 0) > time() + self::MARGEN_TOKEN_SEG) {
                return $this->token = $dato['token'];
            }
        }

        $resp = $this->peticion('GET', '/v1.0/token?grant_type=1', null, false);
        if (empty($resp['success'])) {
            throw new RuntimeException('Tuya: no se pudo obtener token: ' . json_encode($resp));
        }
        $token  = $resp['result']['access_token'];
        $expira = time() + (int) $resp['result']['expire_time'];
        BaseDatos::ajusteEscribir(
            $this->pdo,
            'tuya_token',
            json_encode(['token' => $token, 'expira' => $expira])
        );
        return $this->token = $token;
    }

    // ==================== Firma v2 y transporte ====================

    /**
     * stringToSign = método \n sha256(cuerpo) \n headersFirmados \n rutaConQuery
     * sign = HMAC-SHA256( clientId [+ token] + t + nonce + stringToSign, secreto )
     */
    private function firmar(string $metodo, string $ruta, string $cuerpo, ?string $token): array
    {
        $t     = (string) round(microtime(true) * 1000);
        $nonce = bin2hex(random_bytes(8));

        $stringToSign = $metodo . "\n" . hash('sha256', $cuerpo) . "\n" . '' . "\n" . $ruta;
        $base = $this->clientId . ($token ?? '') . $t . $nonce . $stringToSign;
        $sign = strtoupper(hash_hmac('sha256', $base, $this->secreto));

        $cab = [
            'client_id: '   . $this->clientId,
            'sign: '        . $sign,
            't: '           . $t,
            'nonce: '       . $nonce,
            'sign_method: HMAC-SHA256',
            'Content-Type: application/json',
        ];
        if ($token !== null) {
            $cab[] = 'access_token: ' . $token;
        }
        return $cab;
    }

    private function peticion(string $metodo, string $ruta, ?array $cuerpo = null, bool $conToken = true): array
    {
        $token   = $conToken ? $this->obtenerToken() : null;
        $json    = $cuerpo === null ? '' : json_encode($cuerpo, JSON_UNESCAPED_UNICODE);
        $cabezas = $this->firmar($metodo, $ruta, $json, $token);

        $ch = curl_init($this->baseUrl . $ruta);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $metodo,
            CURLOPT_HTTPHEADER     => $cabezas,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
        ]);
        if ($json !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        }
        $respuesta = curl_exec($ch);
        $error     = curl_error($ch);
        curl_close($ch);

        if ($respuesta === false) {
            throw new RuntimeException("Tuya: fallo de red en {$ruta}: {$error}");
        }
        $dato = json_decode($respuesta, true);
        if (!is_array($dato)) {
            throw new RuntimeException("Tuya: respuesta no válida en {$ruta}");
        }
        // Token caducado en carrera: invalidar caché y reintentar una vez.
        if (($dato['code'] ?? 0) === 1010 && $conToken) {
            BaseDatos::ajusteEscribir($this->pdo, 'tuya_token', '');
            $this->token = null;
            return $this->peticion($metodo, $ruta, $cuerpo, true);
        }
        return $dato;
    }
}
