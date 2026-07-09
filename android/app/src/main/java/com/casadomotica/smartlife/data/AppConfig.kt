package com.casadomotica.smartlife.data

import android.content.Context
import org.json.JSONObject

/**
 * Configuración de conexión con la nube de Tuya/Smart Life.
 * Se guarda en SharedPreferences y puede exportarse/importarse como JSON
 * para compartirla entre varios teléfonos.
 */
object AppConfig {

    private const val PREFS = "config-smartlife"

    /** Centros de datos de Tuya. Debe coincidir con la región del proyecto en iot.tuya.com. */
    val ENDPOINTS = listOf(
        "Europa Central (recomendado en España)" to "https://openapi.tuyaeu.com",
        "Europa Occidental" to "https://openapi-weaz.tuyaeu.com",
        "América Oeste" to "https://openapi.tuyaus.com",
        "América Este" to "https://openapi-ueaz.tuyaus.com",
        "China" to "https://openapi.tuyacn.com",
        "India" to "https://openapi.tuyain.com",
    )

    data class Credenciales(val accessId: String, val accessSecret: String, val endpoint: String)

    private fun prefs(ctx: Context) = ctx.getSharedPreferences(PREFS, Context.MODE_PRIVATE)

    fun leer(ctx: Context): Credenciales? {
        val p = prefs(ctx)
        val id = p.getString("accessId", null) ?: return null
        val secret = p.getString("accessSecret", null) ?: return null
        val endpoint = p.getString("endpoint", null) ?: return null
        if (id.isBlank() || secret.isBlank()) return null
        return Credenciales(id, secret, endpoint)
    }

    fun guardar(ctx: Context, cred: Credenciales) {
        prefs(ctx).edit()
            .putString("accessId", cred.accessId.trim())
            .putString("accessSecret", cred.accessSecret.trim())
            .putString("endpoint", cred.endpoint.trim())
            .apply()
    }

    fun configurada(ctx: Context): Boolean = leer(ctx) != null

    // ---------- Compartir configuración entre dispositivos ----------

    /** Exporta la configuración como JSON. ¡Contiene secretos: compartir solo en privado! */
    fun exportarJson(ctx: Context): String? {
        val c = leer(ctx) ?: return null
        return JSONObject()
            .put("app", "casa-domotica-smartlife")
            .put("version", 1)
            .put("accessId", c.accessId)
            .put("accessSecret", c.accessSecret)
            .put("endpoint", c.endpoint)
            .toString(2)
    }

    /** Importa un JSON exportado desde otro teléfono. Devuelve error legible o null si todo va bien. */
    fun importarJson(ctx: Context, texto: String): String? {
        return try {
            val json = JSONObject(texto.trim())
            val id = json.optString("accessId")
            val secret = json.optString("accessSecret")
            val endpoint = json.optString("endpoint")
            if (id.isBlank() || secret.isBlank() || endpoint.isBlank()) {
                "El JSON no contiene accessId, accessSecret y endpoint"
            } else {
                guardar(ctx, Credenciales(id, secret, endpoint))
                null
            }
        } catch (e: Exception) {
            "JSON no válido: ${e.message}"
        }
    }
}
