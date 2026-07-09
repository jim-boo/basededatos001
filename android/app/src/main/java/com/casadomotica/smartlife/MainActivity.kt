package com.casadomotica.smartlife

import android.os.Build
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.dynamicDarkColorScheme
import androidx.compose.material3.dynamicLightColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.*
import androidx.compose.ui.platform.LocalContext
import androidx.lifecycle.viewmodel.compose.viewModel
import com.casadomotica.smartlife.data.AppConfig
import com.casadomotica.smartlife.ui.PantallaAjustes
import com.casadomotica.smartlife.ui.PantallaDispositivos

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContent { TemaCasa { App() } }
    }
}

@Composable
private fun TemaCasa(contenido: @Composable () -> Unit) {
    val oscuro = isSystemInDarkTheme()
    val contexto = LocalContext.current
    val esquema = when {
        Build.VERSION.SDK_INT >= Build.VERSION_CODES.S ->
            if (oscuro) dynamicDarkColorScheme(contexto) else dynamicLightColorScheme(contexto)
        oscuro -> darkColorScheme()
        else -> lightColorScheme()
    }
    MaterialTheme(colorScheme = esquema) {
        Surface(color = MaterialTheme.colorScheme.background, content = contenido)
    }
}

@Composable
private fun App() {
    val contexto = LocalContext.current
    val vm: DispositivosViewModel = viewModel()
    var mostrarAjustes by remember { mutableStateOf(!AppConfig.configurada(contexto)) }

    if (mostrarAjustes) {
        PantallaAjustes(alGuardar = {
            mostrarAjustes = false
            vm.cargar()
        })
    } else {
        PantallaDispositivos(vm = vm, alAbrirAjustes = { mostrarAjustes = true })
    }
}
