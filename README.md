# 🏠 Casa Domótica × Tuya Cloud

Este repositorio contiene **dos aplicaciones**:

1. 🌐 **App web PHP + MySQL** (este directorio) — control del hogar conectado a la
   **API de Tuya Cloud**, diseñada para hosting compartido gratuito (**InfinityFree**):
   PHP 7.4/8.x estructurado + MySQL + frontend ligero sin frameworks.
2. 📱 **App Android para Smart Life** (carpeta [`android/`](android/README.md)) — se conecta a tu cuenta
   real de Smart Life/Tuya, descubre tus dispositivos y los controla. Instalable en varios teléfonos
   con configuración compartible. **[Ver guía completa →](android/README.md)**

---

## 🌐 App web

- 💡 **Luces** · 🪟 **Persianas** · 🔌 **Enchufes** · 🌡️ **Climatización** · 📡 **Sensores**
- 🗺️ **Zonificación** por plantas y habitaciones con **vistas cruzadas**
  (ej. *"persianas de la Planta Baja"*).
- ⚡ **Automatizaciones**: disparadores por cambio de estado, condiciones
  AND/OR y retardos configurables.
- ⏰ **Programador horario**: hora exacta, días de semana, semanas del mes y meses.
- 🚦 **Optimización de cuota**: caché de estados en MySQL, lecturas SOLO en
  bloque (`GET /v2.0/cloud/thing/batch`) y cron ligero.

El diseño completo (decisiones, diagramas, flujo de UI) está en
[**ARQUITECTURA.md**](ARQUITECTURA.md).

## 📁 Estructura

```
├── index.html / css/ / js/   Frontend (SPA ligera)
├── api/                      Endpoints REST (estructura, estados, comando,
│                             automatizaciones, horarios)
├── src/                      BaseDatos (PDO), TuyaCliente (firma v2 + batch),
│                             Automatizador (triggers AND/OR), Programador (horarios+cola)
├── cron/cron.php             Tarea programada (cada 1-5 min)
├── config/                   config.php (getenv → config.local.php)
├── sql/esquema.sql           DDL MySQL con FKs + datos semilla
└── android/                  App Android nativa para Smart Life (ver android/README.md)
```

## 🚀 Despliegue en InfinityFree

### Opción A — Instalador automático (recomendado)

1. Crea una base de datos MySQL en el panel de InfinityFree (**MySQL Databases**).
2. Sube **solo** el archivo [`instalar.php`](instalar.php) a `htdocs/` con el
   administrador de archivos del panel.
3. Ábrelo en el navegador (`https://TU-DOMINIO/instalar.php`), rellena el
   formulario y pulsa *Instalar*: descarga la app desde GitHub, crea las
   tablas, escribe la configuración y te da la URL del cron lista para copiar.
4. Programa el cron cada 1-5 min con esa URL y borra `instalar.php` (el propio
   instalador tiene un botón para autodestruirse).

### Opción B — Manual

1. **Base de datos:** crea una BD MySQL en el panel y ejecuta `sql/esquema.sql`
   desde phpMyAdmin (incluye datos de ejemplo que puedes borrar).
2. **Credenciales:** copia `config/config.local.ejemplo.php` como
   `config/config.local.php` y rellena BD + Tuya (Access ID/Secret de
   [iot.tuya.com](https://iot.tuya.com), endpoint de tu región, p. ej.
   `https://openapi.tuyaeu.com`). Este archivo está en `.gitignore`.
3. **Subida:** sube todo el contenido del repo (salvo `android/`) a `htdocs/` por FTP.
4. **Cron:** programa (cron de InfinityFree o [cron-job.org](https://cron-job.org))
   una llamada cada 1-5 minutos a:
   `https://TU-DOMINIO/cron/cron.php?clave=TU_CRON_CLAVE`
5. **Dispositivos:** da de alta tus dispositivos en la tabla `dispositivos` con
   su `id_tuya` y un `dps_mapping` acorde a sus *codes* (los ves en
   iot.tuya.com → Cloud → API Explorer → Query Things Data Model), p. ej.:
   ```json
   {"interruptor":"switch_led","brillo":"bright_value","brillo_max":1000}
   ```

## 🧪 Desarrollo local

```bash
php -S localhost:8000            # sirve frontend + API
# Con MySQL local: crea la BD con sql/esquema.sql y apunta config.local.php.
# Sin MySQL: config.local.php admite 'DB_DSN' => 'sqlite:/ruta/prueba.db'
```

## 🔒 Seguridad

Credenciales fuera del repo, PDO con *prepared statements*, cron protegido por
clave secreta (`hash_equals`), salida escapada en el frontend.
