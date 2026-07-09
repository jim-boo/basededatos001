package com.casadomotica.smartlife.ui

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import com.casadomotica.smartlife.data.AppConfig

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PantallaAjustes(alGuardar: () -> Unit) {
    val contexto = LocalContext.current
    val guardada = remember { AppConfig.leer(contexto) }

    var accessId by remember { mutableStateOf(guardada?.accessId.orEmpty()) }
    var accessSecret by remember { mutableStateOf(guardada?.accessSecret.orEmpty()) }
    var endpoint by remember { mutableStateOf(guardada?.endpoint ?: AppConfig.ENDPOINTS.first().second) }
    var desplegableAbierto by remember { mutableStateOf(false) }
    var mostrarImportar by remember { mutableStateOf(false) }
    var textoImportar by remember { mutableStateOf("") }
    var mensaje by remember { mutableStateOf<String?>(null) }

    Scaffold(
        topBar = { TopAppBar(title = { Text("⚙️ Conexión con Smart Life") }) },
    ) { relleno ->
        Column(
            modifier = Modifier
                .padding(relleno)
                .padding(20.dp)
                .fillMaxSize()
                .verticalScroll(rememberScrollState()),
            verticalArrangement = Arrangement.spacedBy(14.dp),
        ) {
            Text(
                "Introduce las credenciales de tu proyecto de iot.tuya.com " +
                    "(con tu cuenta de Smart Life vinculada) o importa la " +
                    "configuración desde otro teléfono.",
                style = MaterialTheme.typography.bodyMedium,
            )

            OutlinedTextField(
                value = accessId,
                onValueChange = { accessId = it },
                label = { Text("Access ID / Client ID") },
                singleLine = true,
                modifier = Modifier.fillMaxWidth(),
            )

            OutlinedTextField(
                value = accessSecret,
                onValueChange = { accessSecret = it },
                label = { Text("Access Secret") },
                singleLine = true,
                visualTransformation = PasswordVisualTransformation(),
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password),
                modifier = Modifier.fillMaxWidth(),
            )

            ExposedDropdownMenuBox(
                expanded = desplegableAbierto,
                onExpandedChange = { desplegableAbierto = it },
            ) {
                OutlinedTextField(
                    value = AppConfig.ENDPOINTS.firstOrNull { it.second == endpoint }?.first ?: endpoint,
                    onValueChange = {},
                    readOnly = true,
                    label = { Text("Centro de datos") },
                    trailingIcon = { ExposedDropdownMenuDefaults.TrailingIcon(desplegableAbierto) },
                    modifier = Modifier
                        .fillMaxWidth()
                        .menuAnchor(MenuAnchorType.PrimaryNotEditable),
                )
                ExposedDropdownMenu(
                    expanded = desplegableAbierto,
                    onDismissRequest = { desplegableAbierto = false },
                ) {
                    AppConfig.ENDPOINTS.forEach { (etiqueta, url) ->
                        DropdownMenuItem(
                            text = { Text(etiqueta) },
                            onClick = {
                                endpoint = url
                                desplegableAbierto = false
                            },
                        )
                    }
                }
            }

            mensaje?.let {
                Text(it, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall)
            }

            Button(
                onClick = {
                    if (accessId.isBlank() || accessSecret.isBlank()) {
                        mensaje = "Rellena el Access ID y el Access Secret"
                    } else {
                        AppConfig.guardar(
                            contexto,
                            AppConfig.Credenciales(accessId, accessSecret, endpoint),
                        )
                        alGuardar()
                    }
                },
                modifier = Modifier.fillMaxWidth(),
            ) { Text("Guardar y conectar") }

            OutlinedButton(
                onClick = { mostrarImportar = true },
                modifier = Modifier.fillMaxWidth(),
            ) { Text("📥 Importar configuración de otro teléfono") }

            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(
                    "La configuración se comparte desde la pantalla de dispositivos " +
                        "con el botón 📤 y se pega aquí en el otro teléfono.",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        }
    }

    if (mostrarImportar) {
        AlertDialog(
            onDismissRequest = { mostrarImportar = false },
            title = { Text("Importar configuración") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text("Pega aquí el JSON compartido desde el otro teléfono:")
                    OutlinedTextField(
                        value = textoImportar,
                        onValueChange = { textoImportar = it },
                        minLines = 4,
                        modifier = Modifier.fillMaxWidth(),
                    )
                }
            },
            confirmButton = {
                TextButton(onClick = {
                    val error = AppConfig.importarJson(contexto, textoImportar)
                    if (error == null) {
                        mostrarImportar = false
                        alGuardar()
                    } else {
                        mensaje = error
                        mostrarImportar = false
                    }
                }) { Text("Importar") }
            },
            dismissButton = {
                TextButton(onClick = { mostrarImportar = false }) { Text("Cancelar") }
            },
        )
    }
}
