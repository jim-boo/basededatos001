package com.casadomotica.smartlife

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.casadomotica.smartlife.data.AppConfig
import com.casadomotica.smartlife.data.Dispositivo
import com.casadomotica.smartlife.data.Escena
import com.casadomotica.smartlife.tuya.TuyaClient
import org.json.JSONObject
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

class DispositivosViewModel(app: Application) : AndroidViewModel(app) {

    data class UiState(
        val cargando: Boolean = false,
        val dispositivos: List<Dispositivo> = emptyList(),
        val escenas: List<Escena> = emptyList(),
        /** Nombres personalizados (dispositivoId → nombre) definidos en esta app. */
        val nombres: Map<String, String> = emptyMap(),
        val error: String? = null,
    )

    private val _estado = MutableStateFlow(UiState())
    val estado: StateFlow<UiState> = _estado.asStateFlow()

    private var cliente: TuyaClient? = null
    private var credencialesActuales: AppConfig.Credenciales? = null

    private fun clienteActual(): TuyaClient? {
        val cred = AppConfig.leer(getApplication()) ?: return null
        if (cliente == null || cred != credencialesActuales) {
            cliente = TuyaClient(cred.accessId, cred.accessSecret, cred.endpoint)
            credencialesActuales = cred
        }
        return cliente
    }

    /** Descarga la lista de dispositivos desde la nube de Smart Life. */
    fun cargar() {
        val c = clienteActual() ?: run {
            _estado.update { it.copy(error = "Configura primero tus credenciales de Tuya") }
            return
        }
        _estado.update { it.copy(cargando = true, error = null) }
        viewModelScope.launch {
            try {
                val (lista, escenas) = withContext(Dispatchers.IO) {
                    val dispositivos = c.listarDispositivos()
                    // Escenas de todos los hogares detectados. Si el proyecto no
                    // tiene la API de escenas autorizada, simplemente no se muestran.
                    val escenas = dispositivos.map { it.ownerId }
                        .filter { it.isNotBlank() }
                        .distinct()
                        .flatMap { homeId ->
                            try {
                                c.listarEscenas(homeId)
                            } catch (_: Exception) {
                                emptyList()
                            }
                        }
                    dispositivos to escenas
                }
                _estado.update {
                    it.copy(
                        cargando = false,
                        dispositivos = lista,
                        escenas = escenas,
                        nombres = AppConfig.leerNombres(getApplication()),
                        error = null,
                    )
                }
            } catch (e: Exception) {
                _estado.update { it.copy(cargando = false, error = e.message ?: "Error de conexión") }
            }
        }
    }

    /**
     * Envía un comando con actualización optimista de la interfaz:
     * el cambio se refleja al instante y, si la nube lo rechaza, se
     * recarga el estado real y se muestra el error.
     */
    fun enviar(dispositivo: Dispositivo, code: String, valor: Any) {
        val c = clienteActual() ?: return
        _estado.update { st ->
            st.copy(dispositivos = st.dispositivos.map { d ->
                if (d.id == dispositivo.id) d.copy(estados = d.estados + (code to valor)) else d
            })
        }
        viewModelScope.launch {
            try {
                withContext(Dispatchers.IO) { c.enviarComando(dispositivo.id, code, valor) }
            } catch (e: Exception) {
                _estado.update { it.copy(error = e.message ?: "No se pudo enviar el comando") }
                cargar()
            }
        }
    }

    /** Cambia el color de una luz RGB al tono [hue] (0-360) a plena saturación. */
    fun enviarColor(dispositivo: Dispositivo, hue: Int) {
        val color = dispositivo.color ?: return
        val c = clienteActual() ?: return
        val valor = JSONObject().put("h", hue).put("s", color.maxSV).put("v", color.maxSV)

        _estado.update { st ->
            st.copy(dispositivos = st.dispositivos.map { d ->
                if (d.id != dispositivo.id) d
                else d.copy(
                    estados = d.estados + (color.code to valor) +
                        (if (d.tieneModoTrabajo) mapOf("work_mode" to "colour") else emptyMap()),
                )
            })
        }
        viewModelScope.launch {
            try {
                withContext(Dispatchers.IO) {
                    if (dispositivo.tieneModoTrabajo && dispositivo.estados["work_mode"] != "colour") {
                        c.enviarComando(dispositivo.id, "work_mode", "colour")
                    }
                    c.enviarComando(dispositivo.id, color.code, valor)
                }
            } catch (e: Exception) {
                _estado.update { it.copy(error = e.message ?: "No se pudo cambiar el color") }
                cargar()
            }
        }
    }

    /** Activa una escena tap-to-run de Smart Life. */
    fun activarEscena(escena: Escena) {
        val c = clienteActual() ?: return
        viewModelScope.launch {
            try {
                withContext(Dispatchers.IO) { c.activarEscena(escena) }
            } catch (e: Exception) {
                _estado.update { it.copy(error = e.message ?: "No se pudo activar la escena") }
            }
        }
    }

    /** Guarda un nombre personalizado (vacío = volver al nombre original). */
    fun renombrar(dispositivoId: String, nombre: String) {
        AppConfig.guardarNombre(getApplication(), dispositivoId, nombre)
        _estado.update { it.copy(nombres = AppConfig.leerNombres(getApplication())) }
    }
}
