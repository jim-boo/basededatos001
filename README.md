# 🏠 Casa Domótica

Aplicación **gráfica** para controlar tus dispositivos del hogar desde un solo panel:

- 💡 **Luces** — encender/apagar y regular el brillo de cada estancia.
- 🪟 **Persianas** — subir, bajar o dejar a media altura, con vista previa visual.
- 💊 **Pastillas** — recordatorio de medicación con horas y registro de la toma diaria.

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
| Pastillas  | Marcar como tomada, ver próxima toma resaltada, añadir con horas personalizadas |

Además:

- 🌙 **Tema claro/oscuro** conmutable (se recuerda tu elección).
- 🕒 **Reloj** en cabecera; la próxima toma de pastillas se resalta automáticamente.
- 📱 **Diseño adaptable** a móvil, tablet y escritorio.

## 📁 Estructura

```
basededatos001/
├── index.html          # Estructura de la interfaz
├── css/
│   └── estilos.css     # Estilos y temas
└── js/
    ├── almacen.js      # Capa de datos (persistencia en localStorage)
    └── app.js          # Lógica de la interfaz y acciones
```

## 🔌 Conexión con dispositivos reales

Ahora mismo la app **simula** los dispositivos. Para controlar hardware real
(bombillas inteligentes, motores de persiana, etc.) basta con sustituir las
llamadas a `Almacen.actualizar(...)` en `js/app.js` por peticiones a tu API
domótica (Home Assistant, MQTT, Philips Hue, Shelly, Tuya…). La capa de datos
y la interfaz ya están separadas para facilitar esa integración.
