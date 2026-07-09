package com.casadomotica.smartlife.data

/** Un dispositivo Smart Life con su estado actual (pares code → value). */
data class Dispositivo(
    val id: String,
    val nombre: String,
    val categoria: String,
    val productName: String,
    val online: Boolean,
    val estados: Map<String, Any?>,
    /** ID del hogar (home) al que pertenece; se usa para listar escenas. */
    val ownerId: String = "",
) {
    /** Primer code booleano tipo interruptor (switch_led, switch_1, switch…). */
    val codigoInterruptor: String?
        get() = estados.entries.firstOrNull { it.key.startsWith("switch") && it.value is Boolean }?.key

    val encendido: Boolean
        get() = codigoInterruptor?.let { estados[it] as? Boolean } ?: false

    /** Code de brillo y su rango según la versión del punto de datos. */
    val brillo: Brillo?
        get() {
            val code = estados.keys.firstOrNull { it.startsWith("bright_value") } ?: return null
            val rango = if (code.endsWith("_v2")) 10..1000 else 25..255
            val valor = (estados[code] as? Number)?.toInt() ?: rango.first
            return Brillo(code, valor.coerceIn(rango), rango)
        }

    /** Posición de persiana/cortina (0-100). Se escribe en percent_control. */
    val posicion: Int?
        get() = ((estados["percent_control"] ?: estados["percent_state"]) as? Number)?.toInt()

    /** Color de luces RGB (colour_data / colour_data_v2). */
    val color: ColorLuz?
        get() {
            val code = estados.keys.firstOrNull { it.startsWith("colour_data") } ?: return null
            val esV2 = code.endsWith("_v2")
            val hue = try {
                when (val crudo = estados[code]) {
                    is org.json.JSONObject -> crudo.optInt("h", 0)
                    is String -> if (crudo.isBlank()) 0 else org.json.JSONObject(crudo).optInt("h", 0)
                    else -> 0
                }
            } catch (_: Exception) {
                0
            }
            return ColorLuz(code, esV2, hue)
        }

    /** ¿La luz distingue entre modo blanco y modo color? */
    val tieneModoTrabajo: Boolean
        get() = estados.containsKey("work_mode")

    val esPersiana: Boolean
        get() = categoria in setOf("cl", "clkg", "jdcljqr") || estados.containsKey("percent_control")

    /** Emoji representativo según la categoría de producto de Tuya. */
    val emoji: String
        get() = when (categoria) {
            "dj", "dd", "xdd", "fwd", "dc" -> "💡"
            "cz", "pc" -> "🔌"
            "kg", "tdq" -> "🎛️"
            "cl", "clkg", "jdcljqr" -> "🪟"
            "wk", "wkf" -> "🌡️"
            "mcs" -> "🚪"
            "sp" -> "📷"
            "fs", "fsd" -> "🌀"
            "qn" -> "🔥"
            "sd" -> "🤖"
            else -> "📟"
        }
}

data class Brillo(val code: String, val valor: Int, val rango: IntRange)

/** Punto de datos de color: code, versión y tono (hue 0-360) actual. */
data class ColorLuz(val code: String, val esV2: Boolean, val hue: Int) {
    /** Valor máximo de saturación y brillo según la versión del punto de datos. */
    val maxSV: Int get() = if (esV2) 1000 else 255
}

/** Escena de Smart Life (tap-to-run) que puede activarse con un toque. */
data class Escena(val id: String, val nombre: String, val homeId: String)
