# 🏠 Casa Domótica

Este repositorio contiene **dos aplicaciones**:

1. 🌐 **App web** (este directorio) — simulador visual de luces y persianas, sin instalación.
2. 📱 **App Android para Smart Life** (carpeta [`android/`](android/README.md)) — se conecta a tu cuenta
   real de Smart Life/Tuya, descubre tus dispositivos y los controla. Instalable en varios teléfonos
   con configuración compartible. **[Ver guía completa →](android/README.md)**

---

## 🌐 App web

Aplicación **gráfica** para controlar tus dispositivos del hogar desde un solo panel:

- 💡 **Luces** — encender/apagar y regular el brillo de cada estancia.
- 🪟 **Persianas** — subir, bajar o dejar a media altura, con vista previa visual.

No necesita instalación ni servidor: es una app web autónoma en HTML, CSS y JavaScript.
El estado se guarda en tu navegador (`localStorage`), de modo que se conserva entre sesiones.

## 🚀 Cómo usarla

Abre `index.html` en cualquier navegador moderno. Doble clic sobre el archivo es suficiente.

O bien, si prefieres servirlo localmente:

```bash
# Con Python
python3 -m http.server 8000
# luego abre http://localhost:8000
```

## ✨ Funciones

| Panel      | Acciones |
|------------|----------|
| Luces      | Interruptor on/off, deslizador de brillo, encender/apagar todas, añadir y eliminar |
| Persianas  | Deslizador de apertura, botones Abrir/50%/Cerrar, vista previa, abrir/cerrar todas |

Además:

- 🌙 **Tema claro/oscuro** conmutable (se recuerda tu elección).
- 🕒 **Reloj** en cabecera.
- 📱 **Diseño adaptable** a móvil, tablet y escritorio.

## 📁 Estructura

```
basededatos001/
├── index.html          # Estructura de la interfaz (app web)
├── css/
│   └── estilos.css     # Estilos y temas
├── js/
│   ├── almacen.js      # Capa de datos (persistencia en localStorage)
│   └── app.js          # Lógica de la interfaz y acciones
└── android/            # App Android nativa para Smart Life (ver android/README.md)
```

## 🔌 Conexión con dispositivos reales

Ahora mismo la app **simula** los dispositivos. Para controlar hardware real
(bombillas inteligentes, motores de persiana, etc.) basta con sustituir las
llamadas a `Almacen.actualizar(...)` en `js/app.js` por peticiones a tu API
domótica (Home Assistant, MQTT, Philips Hue, Shelly, Tuya…). La capa de datos
y la interfaz ya están separadas para facilitar esa integración.
