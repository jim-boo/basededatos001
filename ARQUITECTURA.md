# 🏗️ Arquitectura — Casa Domótica × Tuya Cloud en InfinityFree

Documento de diseño técnico. Cubre la arquitectura de backend (PHP 8.x compatible 7.4),
el modelo relacional (MySQL/MariaDB), el flujo de interfaz y la estrategia de
optimización para hosting compartido gratuito.

---

## 1. Visión general

```
┌────────────────────────── Navegador ──────────────────────────┐
│  index.html + js/app.js  (SPA ligera, sin frameworks)         │
│  · Renderizado instantáneo desde caché local (API estructura) │
│  · Filtros cruzados: Planta × Habitación × Tipología          │
└──────────────┬────────────────────────────────────────────────┘
               │ fetch JSON (mismo origen)
┌──────────────▼──────────── InfinityFree (htdocs) ─────────────┐
│  api/*.php   (endpoints REST planos, PHP estructurado)        │
│  src/        (clases: BaseDatos, TuyaCliente, Automatizador,  │
│               Programador)                                    │
│  cron/cron.php  ← invocado cada 1-5 min por cron externo      │
│──────────────┬────────────────────────────┬───────────────────│
│              ▼                            ▼                   │
│   MySQL (caché + reglas)        Tuya Cloud OpenAPI            │
│   plantas, habitaciones,        · GET /v2.0/cloud/thing/batch │
│   dispositivos, automatiza-     · POST /v1.0/iot-03/devices/  │
│   ciones, horarios, cola        ·        {id}/commands        │
│   _acciones, ajustes            · GET /v1.0/token             │
└───────────────────────────────────────────────────────────────┘
```

**Principio rector:** la base de datos MySQL es la *fuente de verdad para la UI*
(renderizado instantáneo, cero llamadas a Tuya al pintar). Tuya solo se consulta
en bloque (batch) y bajo demanda o desde el cron. Ninguna petición individual
de estado está permitida.

### Por qué PHP estructurado y no un framework

InfinityFree impone: sin Composer fiable en runtime, sin procesos residentes,
sin WebSockets/MQTT, `max_execution_time` bajo (~30 s), sin acceso SSH y cron
solo vía HTTP. Un microframework (Slim, Lumen) añade autoload/composer y peso
innecesario. Se usa **PHP plano con clases pequeñas** y un router implícito
(un fichero por endpoint), que es lo más robusto en ese entorno.

---

## 2. Organización visual y jerarquía espacial (UI/UX)

### Modelo de navegación

```
[Cabecera]  Casa Domótica            🕒 reloj   🌙 tema
[Nivel 1]   Pestañas:  🏠 Hogar | ⚡ Automatizaciones | ⏰ Horarios
[Nivel 2]   Plantas:   [Todas] [Planta Baja] [Planta 1] [Jardín]
[Nivel 3]   Tipología: [Todos] [🪟 Persianas] [💡 Luces] [🔌 Enchufes]
                       [🌡️ Clima] [📡 Sensores]
[Contenido] Secciones por HABITACIÓN → tarjetas de dispositivo
```

* **Segmentación por tipología:** chips de filtro que actúan sobre el conjunto
  visible. Cada tipo tiene su tarjeta especializada (persiana con deslizador de
  apertura y vista previa, luz con interruptor + brillo, enchufe con interruptor,
  clima con temperatura objetivo, sensor de solo lectura).
* **Zonificación:** las plantas son pestañas de segundo nivel; dentro, los
  dispositivos aparecen agrupados por habitación con su cabecera.
* **Vistas cruzadas:** los dos filtros son ortogonales y componibles:
  *"persianas de la Planta Baja"* = planta `Planta Baja` + chip `Persianas`;
  *"todo el Salón"* = planta de la habitación + sección Salón (o filtro Todas).
  El filtrado es 100 % en cliente sobre la estructura ya cargada: cambiar de
  vista **no** genera tráfico a Tuya; solo el botón/evento "actualizar estados"
  dispara una única llamada batch con los IDs visibles.

### Flujo de datos de la UI

1. `GET api/estructura.php` → árbol completo plantas→habitaciones→dispositivos
   **con el último estado cacheado** (`ultimo_estado_local`). Un solo viaje, pintado inmediato.
2. Al entrar en una vista (o pulsar ↻), `GET api/estados.php?planta_id=N` →
   el servidor hace **una** llamada batch a Tuya con todos los IDs de esa vista,
   actualiza la caché y devuelve los estados frescos.
3. Acción del usuario → `POST api/comando.php` → orden a Tuya + actualización
   optimista de la caché y de la tarjeta.

---

## 3. Motor de automatizaciones (lógica de servidor)

### Disparadores por cambio de estado

Tuya en plan gratuito no ofrece *push* hacia un hosting compartido (sin MQTT
persistente), así que los cambios se detectan por **comparación de snapshots**:

* Cada vez que el servidor obtiene estados frescos (batch desde la UI o desde
  el cron), compara el JSON nuevo con `dispositivos.ultimo_estado_local`.
* Para cada `code` cuyo valor cambió se buscan filas de `automatizaciones`
  activas cuyo `dispositivo_origen_id` + `estado_disparador` coincidan.
* Un disparador con varias acciones destino (B, C y D) se modela como
  **varias filas** que comparten origen y disparador — puro relacional, sin
  tablas extra.

### Condicionales AND/OR

Columna `condiciones` (JSON) en cada automatización:

```json
{ "logica": "AND",
  "reglas": [
    { "tipo": "dispositivo", "dispositivo_id": 7, "code": "pir", "operador": "==", "valor": "pir" },
    { "tipo": "franja_horaria", "desde": "22:00", "hasta": "07:00" }
  ] }
```

Las reglas de tipo `dispositivo` se evalúan contra la **caché local** (sin coste
de API); `franja_horaria` contra el reloj del servidor (con soporte de franjas
que cruzan medianoche). `logica` acepta `AND` | `OR`.

### Retardos (delays)

`retardo_segundos = 0` → ejecución inmediata en la misma petición.
`retardo_segundos > 0` → se inserta en **`cola_acciones`** con
`ejecutar_en = NOW() + retardo`. El cron drena la cola. Esto desacopla la espera
del ciclo de vida de la petición PHP (imposible dormir 10 min en InfinityFree).

---

## 4. Programador horario avanzado

Tabla `horarios` con patrón de repetición flexible usando tipos `SET` de MySQL:

| Campo | Semántica |
|---|---|
| `hora TIME` | Hora exacta HH:MM de disparo |
| `dias_semana SET('L','M','X','J','V','S','D')` | Vacío/NULL = todos los días |
| `semanas_mes SET('1'..'5')` | Semana ordinal del mes (1ª, 2ª… 5ª). NULL = todas |
| `meses SET('1'..'12')` | NULL = todos los meses |
| `ultima_ejecucion DATETIME` | Anti-duplicado |

**Evaluación 100 % local** (una consulta SQL + lógica PHP), sin tocar Tuya hasta
tener la lista definitiva de comandos:

```
disparar si:  ahora >= hora_programada_de_hoy
         AND  ahora - hora_programada <= tolerancia (10 min)
         AND  (ultima_ejecucion IS NULL OR ultima_ejecucion < hora_programada_de_hoy)
         AND  día/semana/mes coinciden con los SET
```

La ventana de tolerancia hace el sistema robusto ante crones que se ejecutan
cada 5 min o que sufren retrasos: un horario de las 08:00 con cron a las 08:03
se dispara igualmente, pero solo una vez.

---

## 5. Estrategia de optimización para Tuya + InfinityFree

| Restricción del entorno | Decisión de diseño |
|---|---|
| Sin WebSocket/MQTT persistente | Arquitectura *pull* híbrida: caché MySQL + batch bajo demanda + cron |
| `max_execution_time` ≈ 30 s | Cron con presupuesto de tiempo autolimitado (20 s) y troceo de trabajo |
| Cuota de API Tuya gratuita | 1) **Prohibidas** las lecturas individuales: solo `GET /v2.0/cloud/thing/batch` (troceado a 20 IDs/llamada, límite del endpoint). 2) *Throttle* de frescura: si la caché tiene < N segundos, se sirve sin llamar a Tuya. 3) El cron solo refresca dispositivos que son **origen o condición** de automatizaciones activas, no todo el parque. |
| Cron solo vía HTTP, sin CLI | `cron/cron.php` protegido por clave secreta (`?clave=…`), invocable por el cron de InfinityFree o cron-job.org cada 1-5 min |
| Solapamiento de crones | `GET_LOCK()` de MySQL: si hay otro cron vivo, el nuevo sale inmediatamente |
| Token de Tuya (caduca ~2 h) | Cacheado en tabla `ajustes` con margen de seguridad de 60 s; una renovación por caducidad, jamás por petición |
| Sin variables de entorno reales | `config.php` lee `getenv()` con *fallback* a `config.local.php` (excluido de git) |

### Ciclo del cron (cada 1-5 min)

```
1. Validar clave secreta         (0 coste)
2. GET_LOCK('cron_domotica')     (si ocupado → salir)
3. Drenar cola_acciones vencidas → POST commands a Tuya (agrupadas por dispositivo)
4. Evaluar horarios              → encolar/ejecutar comandos resultantes
5. Refrescar (batch) SOLO los dispositivos origen/condición de automatizaciones
   → detectar cambios → disparar motor de triggers
6. RELEASE_LOCK + informe JSON
```

---

## 6. Modelo de datos (resumen)

```
plantas 1───N habitaciones 1───N dispositivos
                                   │ 1                │ 1
                                   │                  │
              automatizaciones N───┤ (origen)         │
              automatizaciones N───┘ (destino)        │
              horarios N──────────────────────────────┤
              cola_acciones N─────────────────────────┘
ajustes (clave/valor: token Tuya, cerrojos, marcas de tiempo)
```

Script completo con llaves foráneas, índices y datos semilla en
[`sql/esquema.sql`](sql/esquema.sql).

Notas de diseño:

* `dispositivos.id` es un entero autoincremental **interno** y `id_tuya` es
  `UNIQUE`: las FK locales no dependen de identificadores externos.
* `ultimo_estado_local` y `dps_mapping` son `TEXT` con JSON (compatible con
  MariaDB antiguas de hosting compartido; MySQL ≥ 5.7 puede migrarlo a `JSON`).
* `dps_mapping` traduce funciones de la UI a *codes* de Tuya por dispositivo,
  p. ej. `{"interruptor":"switch_led","brillo":"bright_value","brillo_max":1000}` —
  así la misma tarjeta de "luz" sirve para bombillas de distintos fabricantes.
* `cola_acciones` tiene índice compuesto `(estado, ejecutar_en)`: la consulta
  del cron es un *range scan* barato.

---

## 7. Estructura de archivos

```
htdocs/                      ← subir el contenido del repo aquí
├── index.html               Interfaz (SPA ligera)
├── css/estilos.css          Estilos, tema claro/oscuro
├── js/app.js                Lógica de UI, filtros cruzados, fetch API
├── api/
│   ├── _comun.php           Bootstrap: config, PDO, helpers JSON
│   ├── estructura.php       GET  árbol plantas/habitaciones/dispositivos (solo MySQL)
│   ├── estados.php          GET  refresco batch de estados (Tuya, con throttle)
│   ├── comando.php          POST envío de comandos a un dispositivo
│   ├── automatizaciones.php GET/POST/DELETE reglas de automatización
│   └── horarios.php         GET/POST/DELETE programaciones horarias
├── src/
│   ├── BaseDatos.php        Singleton PDO (utf8mb4, excepciones, prepared)
│   ├── TuyaCliente.php      Firma HMAC-SHA256 v2, token cacheado, batch, commands
│   ├── Automatizador.php    Motor de triggers + condiciones AND/OR + encolado
│   └── Programador.php      Evaluación de horarios + drenaje de cola_acciones
├── cron/cron.php            Punto de entrada del cron (clave + GET_LOCK)
├── config/config.php        getenv() con fallback a config.local.php
├── config/config.local.ejemplo.php
└── sql/esquema.sql          DDL completo + semilla de demostración
```

## 8. Seguridad mínima viable en hosting gratuito

* Credenciales Tuya y BD fuera del repositorio (`config.local.php` en `.gitignore`).
* Todas las consultas con *prepared statements* (PDO, emulación desactivada).
* Cron protegido por clave secreta de alta entropía comparada con `hash_equals()`.
* Los endpoints devuelven JSON con `Content-Type` correcto y validan método HTTP.
* Salida de la UI escapada (`escapar()`) para impedir XSS desde nombres de dispositivo.
