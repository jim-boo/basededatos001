package com.casadomotica.smartlife

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.casadomotica.smartlife.data.AppConfig
import com.casadomotica.smartlife.data.Dispositivo
import com.casadomotica.smartlife.tuya.TuyaClient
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
                val lista = withContext(Dispatchers.IO) { c.listarDispositivos() }
                _estado.update { it.copy(cargando = false, dispositivos = lista, error = null) }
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
}
