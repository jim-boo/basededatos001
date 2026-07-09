package com.casadomotica.smartlife.data

/** Un dispositivo Smart Life con su estado actual (pares code → value). */
data class Dispositivo(
    val id: String,
    val nombre: String,
    val categoria: String,
    val productName: String,
    val online: Boolean,
    val estados: Map<String, Any?>,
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
