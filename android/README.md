# 📱 Casa Domótica — App Android para Smart Life

App Android **nativa** (Kotlin + Jetpack Compose) que se conecta a tu cuenta de
**Smart Life / Tuya**, descubre automáticamente tus dispositivos reales y te
permite controlarlos de forma visual: luces (con brillo), enchufes, persianas
y cortinas (con porcentaje de apertura y botones Abrir/Parar/Cerrar).

- 🔍 **Descubrimiento automático**: lista todos los dispositivos de tu cuenta Smart Life.
- 💡 **Control visual**: interruptores, deslizadores de brillo y de apertura, igual que la app web de este repositorio.
- 🎨 **Color en luces RGB**: deslizador de tono y muestras rápidas de 8 colores, con vuelta a luz blanca.
- ✨ **Escenas** (tap-to-run): las escenas de tu hogar en Smart Life aparecen arriba y se activan con un toque.
- ✏️ **Nombres personalizados**: toca el nombre de cualquier tarjeta para renombrarla; los nombres viajan con la configuración compartida.
- 📤 **Configuración compartible**: exporta la configuración (credenciales + nombres) con un toque y impórtala en otro teléfono — misma casa en todos los dispositivos.
- 🌙 Tema claro/oscuro automático (colores dinámicos Material You en Android 12+).
- 📶 Estado en línea/sin conexión de cada dispositivo en tiempo real.

---

## 1️⃣ Obtener las credenciales de Tuya (una sola vez)

Smart Life es la app de consumo de **Tuya**. Para que una app propia hable con
sus servidores hace falta un proyecto (gratuito) en su plataforma de desarrolladores:

1. Entra en **https://iot.tuya.com** y crea una cuenta (vale cualquier correo).
2. Ve a **Cloud → Development → Create Cloud Project**:
   - *Industry*: Smart Home.
   - *Development Method*: Smart Home.
   - *Data Center*: elige el de tu app Smart Life. En España normalmente es **Central Europe Data Center**.
3. En la pantalla de autorización de APIs deja marcadas al menos:
   **IoT Core** y **Authorization Token Management** (versión de prueba gratuita).
   Para las **escenas**, suscríbete también a **Smart Home Scene Linkage**
   (si no está autorizada, la app funciona igual pero sin la fila de escenas).
4. Dentro del proyecto, pestaña **Devices → Link Tuya App Account → Add App Account**:
   - Aparece un código QR.
   - En tu móvil, abre **Smart Life → Yo → ⛶ (escanear, arriba a la derecha)** y escanéalo.
   - Confirma. Tus dispositivos aparecerán en la pestaña *Devices* del proyecto.
5. En la pestaña **Overview** del proyecto copia el **Access ID/Client ID** y el
   **Access Secret/Client Secret**. Son los dos datos que pide la app.

> ⚠️ Si al conectar la app ves un error de permisos (código 28841105 o similar),
> entra en *Service API* del proyecto y suscríbete a **IoT Core**.

## 2️⃣ Compilar la app

Necesitas [Android Studio](https://developer.android.com/studio) (gratuito):

1. **File → Open** y selecciona la carpeta `android/` de este repositorio.
2. Espera a que termine la sincronización de Gradle (descarga las dependencias automáticamente).
3. Conecta tu móvil por USB (con *depuración USB* activada) y pulsa **▶ Run**.
   - O genera el APK con **Build → Build App Bundles / APKs → Build APK(s)** y
     encuentra el archivo en `android/app/build/outputs/apk/debug/app-debug.apk`.

También puedes compilar por terminal si tienes el SDK de Android:

```bash
cd android
./gradlew assembleDebug
```

## 3️⃣ Instalar en varios dispositivos

El mismo APK sirve para todos tus teléfonos/tablets:

1. Pásales el archivo `app-debug.apk` (por ejemplo con WhatsApp, Telegram, correo o un USB).
2. Ábrelo en cada dispositivo y acepta *instalar de orígenes desconocidos* si lo pide.

## 4️⃣ Compartir la configuración entre dispositivos

Para no volver a teclear las credenciales en cada teléfono:

1. En el teléfono ya configurado, pulsa **📤** en la barra superior.
2. Envía el texto JSON por el medio que prefieras (mejor uno privado: las claves dan control de tu casa).
3. En el otro teléfono: **⚙️ → 📥 Importar configuración de otro teléfono**, pega el JSON e importa.

> 🔒 **Seguridad**: el JSON exportado contiene tu Access ID y Access Secret.
> Compártelo solo con personas de confianza y por canales privados.

## 🗂️ Estructura del código

```
android/
├── build.gradle.kts / settings.gradle.kts     # Configuración Gradle
└── app/src/main/
    ├── AndroidManifest.xml
    └── java/com/casadomotica/smartlife/
        ├── MainActivity.kt                    # Arranque, tema y navegación
        ├── DispositivosViewModel.kt           # Estado de la UI + comandos optimistas
        ├── tuya/TuyaClient.kt                 # API de la nube Tuya (firma HMAC-SHA256)
        ├── data/AppConfig.kt                  # Credenciales + exportar/importar config
        ├── data/Modelos.kt                    # Modelo Dispositivo + interpretación de estados
        └── ui/
            ├── PantallaDispositivos.kt        # Lista de tarjetas con controles
            └── PantallaAjustes.kt             # Credenciales, centro de datos e importación
```

## 🧭 Cómo funciona por dentro

1. La app pide un **token** a la nube de Tuya firmando la petición con tu Access Secret.
2. Descarga los dispositivos de la cuenta Smart Life vinculada
   (`/v1.0/iot-01/associated-users/devices`), con su estado actual.
3. Cada control de la interfaz envía **comandos estándar de Tuya**
   (`switch_led`, `bright_value_v2`, `colour_data_v2`, `percent_control`,
   `control`, `work_mode`…) a `/v1.0/devices/{id}/commands`.
4. Las **escenas** se obtienen de `/v1.0/homes/{home_id}/scenes` (los hogares
   se deducen del `owner_id` de los dispositivos) y se lanzan con
   `/v1.0/homes/{home_id}/scenes/{scene_id}/trigger`.
5. La interfaz se actualiza de forma *optimista*: el cambio se ve al instante
   y, si la nube lo rechaza, se recarga el estado real y se muestra el error.

## 🚧 Ideas para ampliar

- Actualización de estado en tiempo real vía Pulsar/MQTT de Tuya.
- Agrupación por salas/hogares.
- Temperatura de color de las luces blancas (`temp_value_v2`).
