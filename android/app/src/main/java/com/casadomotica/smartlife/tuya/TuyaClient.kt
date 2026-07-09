package com.casadomotica.smartlife.tuya

import com.casadomotica.smartlife.data.Dispositivo
import com.casadomotica.smartlife.data.Escena
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONObject
import java.security.MessageDigest
import java.util.concurrent.TimeUnit
import javax.crypto.Mac
import javax.crypto.spec.SecretKeySpec

class TuyaException(mensaje: String) : Exception(mensaje)

/**
 * Cliente de la API en la nube de Tuya (la nube que usa la app Smart Life).
 *
 * Implementa el proceso de firma HMAC-SHA256 que exige Tuya:
 *   stringToSign = método + "\n" + SHA256(cuerpo) + "\n" + cabecerasFirmadas + "\n" + rutaConQuery
 *   firma(token)   = HMAC(accessId + t + stringToSign, secret)
 *   firma(negocio) = HMAC(accessId + accessToken + t + stringToSign, secret)
 */
class TuyaClient(
    private val accessId: String,
    private val accessSecret: String,
    private val endpoint: String, // p. ej. https://openapi.tuyaeu.com
) {

    private val http = OkHttpClient.Builder()
        .connectTimeout(15, TimeUnit.SECONDS)
        .readTimeout(20, TimeUnit.SECONDS)
        .build()

    private var token: String? = null
    private var tokenCaducidadMs: Long = 0

    // ---------- Criptografía ----------

    private fun sha256Hex(datos: ByteArray): String =
        MessageDigest.getInstance("SHA-256").digest(datos)
            .joinToString("") { "%02x".format(it) }

    private fun hmacHex(mensaje: String): String {
        val mac = Mac.getInstance("HmacSHA256")
        mac.init(SecretKeySpec(accessSecret.toByteArray(Charsets.UTF_8), "HmacSHA256"))
        return mac.doFinal(mensaje.toByteArray(Charsets.UTF_8))
            .joinToString("") { "%02x".format(it) }
            .uppercase()
    }

    // ---------- Núcleo HTTP ----------

    /**
     * Ejecuta una petición firmada. [ruta] debe incluir la query con los
     * parámetros ordenados alfabéticamente (requisito de la firma de Tuya).
     */
    private fun ejecutar(
        metodo: String,
        ruta: String,
        cuerpo: String? = null,
        conToken: Boolean = true,
    ): JSONObject {
        if (conToken) renovarTokenSiHaceFalta()
        // OkHttp exige cuerpo (aunque sea vacío) en las peticiones POST.
        val cuerpoEfectivo = cuerpo ?: if (metodo == "POST") "" else null
        val t = System.currentTimeMillis().toString()
        val hashCuerpo = sha256Hex((cuerpoEfectivo ?: "").toByteArray(Charsets.UTF_8))
        val stringToSign = "$metodo\n$hashCuerpo\n\n$ruta"
        val tokenActual = if (conToken) token.orEmpty() else ""
        val firma = hmacHex(accessId + tokenActual + t + stringToSign)

        val peticion = Request.Builder()
            .url(endpoint + ruta)
            .method(metodo, cuerpoEfectivo?.toRequestBody("application/json".toMediaType()))
            .header("client_id", accessId)
            .header("sign", firma)
            .header("t", t)
            .header("sign_method", "HMAC-SHA256")
            .apply { if (conToken) header("access_token", tokenActual) }
            .build()

        val respuesta = http.newCall(peticion).execute().use { r ->
            r.body?.string() ?: throw TuyaException("Respuesta vacía del servidor")
        }
        val json = JSONObject(respuesta)
        if (!json.optBoolean("success", false)) {
            val codigo = json.optInt("code")
            val msg = json.optString("msg", "error desconocido")
            throw TuyaException("Tuya $codigo: $msg")
        }
        return json
    }

    @Synchronized
    private fun renovarTokenSiHaceFalta() {
        if (token != null && System.currentTimeMillis() < tokenCaducidadMs - 60_000) return
        val json = ejecutar("GET", "/v1.0/token?grant_type=1", conToken = false)
        val res = json.getJSONObject("result")
        token = res.getString("access_token")
        tokenCaducidadMs = System.currentTimeMillis() + res.getLong("expire_time") * 1000
    }

    // ---------- API pública ----------

    /** Comprueba credenciales pidiendo un token. Lanza TuyaException si fallan. */
    fun probarConexion() {
        token = null
        renovarTokenSiHaceFalta()
    }

    /**
     * Lista todos los dispositivos de las cuentas de app (Smart Life)
     * vinculadas al proyecto en iot.tuya.com, con paginación.
     */
    fun listarDispositivos(): List<Dispositivo> {
        val dispositivos = mutableListOf<Dispositivo>()
        var lastRowKey: String? = null
        do {
            // Parámetros en orden alfabético para que la firma sea válida.
            val query = buildString {
                append("?")
                if (lastRowKey != null) append("last_row_key=$lastRowKey&")
                append("size=50")
            }
            val json = ejecutar("GET", "/v1.0/iot-01/associated-users/devices$query")
            val res = json.getJSONObject("result")
            val lista = res.getJSONArray("devices")
            for (i in 0 until lista.length()) {
                dispositivos += parsearDispositivo(lista.getJSONObject(i))
            }
            lastRowKey = if (res.optBoolean("has_more", false))
                res.optString("last_row_key").takeIf { it.isNotEmpty() } else null
        } while (lastRowKey != null)
        return dispositivos
    }

    /** Envía un comando a un dispositivo, p. ej. ("switch_led", true). */
    fun enviarComando(dispositivoId: String, code: String, valor: Any) {
        val cuerpo = JSONObject()
            .put("commands", org.json.JSONArray().put(JSONObject().put("code", code).put("value", valor)))
            .toString()
        ejecutar("POST", "/v1.0/devices/$dispositivoId/commands", cuerpo)
    }

    /** Lista las escenas (tap-to-run) de un hogar de Smart Life. */
    fun listarEscenas(homeId: String): List<Escena> {
        val json = ejecutar("GET", "/v1.0/homes/$homeId/scenes")
        val arr = json.optJSONArray("result") ?: return emptyList()
        val escenas = mutableListOf<Escena>()
        for (i in 0 until arr.length()) {
            val obj = arr.getJSONObject(i)
            escenas += Escena(
                id = obj.optString("scene_id"),
                nombre = obj.optString("name", "Escena"),
                homeId = homeId,
            )
        }
        return escenas.filter { it.id.isNotBlank() }
    }

    /** Activa una escena con un toque. */
    fun activarEscena(escena: Escena) {
        ejecutar("POST", "/v1.0/homes/${escena.homeId}/scenes/${escena.id}/trigger")
    }

    // ---------- Parseo ----------

    private fun parsearDispositivo(obj: JSONObject): Dispositivo {
        val estados = mutableMapOf<String, Any?>()
        obj.optJSONArray("status")?.let { arr ->
            for (i in 0 until arr.length()) {
                val e = arr.getJSONObject(i)
                estados[e.getString("code")] = e.opt("value")
            }
        }
        return Dispositivo(
            id = obj.getString("id"),
            nombre = obj.optString("name", "Dispositivo"),
            categoria = obj.optString("category", ""),
            productName = obj.optString("product_name", ""),
            online = obj.optBoolean("online", false),
            estados = estados,
            ownerId = obj.optString("owner_id", ""),
        )
    }
}
