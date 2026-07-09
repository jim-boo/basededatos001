package com.casadomotica.smartlife.ui

import android.content.Intent
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.casadomotica.smartlife.DispositivosViewModel
import com.casadomotica.smartlife.data.AppConfig
import com.casadomotica.smartlife.data.Dispositivo

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PantallaDispositivos(
    vm: DispositivosViewModel,
    alAbrirAjustes: () -> Unit,
) {
    val contexto = LocalContext.current
    val estado by vm.estado.collectAsStateWithLifecycle()

    LaunchedEffect(Unit) { vm.cargar() }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text("🏠 Casa Domótica") },
                actions = {
                    IconButton(onClick = { vm.cargar() }) { Text("🔄", fontSize = 20.sp) }
                    IconButton(onClick = {
                        AppConfig.exportarJson(contexto)?.let { json ->
                            val intento = Intent(Intent.ACTION_SEND).apply {
                                type = "text/plain"
                                putExtra(Intent.EXTRA_SUBJECT, "Configuración Casa Domótica")
                                putExtra(Intent.EXTRA_TEXT, json)
                            }
                            contexto.startActivity(
                                Intent.createChooser(intento, "Compartir configuración (contiene claves privadas)"),
                            )
                        }
                    }) { Text("📤", fontSize = 20.sp) }
                    IconButton(onClick = alAbrirAjustes) { Text("⚙️", fontSize = 20.sp) }
                },
            )
        },
    ) { relleno ->
        Column(Modifier.padding(relleno).fillMaxSize()) {

            estado.error?.let { error ->
                Card(
                    colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.errorContainer),
                    modifier = Modifier.fillMaxWidth().padding(16.dp),
                ) {
                    Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Text("⚠️ $error", color = MaterialTheme.colorScheme.onErrorContainer)
                        TextButton(onClick = { vm.cargar() }) { Text("Reintentar") }
                    }
                }
            }

            if (estado.cargando) {
                Box(Modifier.fillMaxWidth().padding(24.dp), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator()
                }
            }

            if (!estado.cargando && estado.error == null && estado.dispositivos.isEmpty()) {
                Box(Modifier.fillMaxSize().padding(32.dp), contentAlignment = Alignment.Center) {
                    Text(
                        "🔍 No se han encontrado dispositivos.\n\nComprueba que tu cuenta de Smart Life " +
                            "está vinculada al proyecto en iot.tuya.com.",
                        style = MaterialTheme.typography.bodyMedium,
                    )
                }
            }

            LazyColumn(
                contentPadding = PaddingValues(16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                items(estado.dispositivos, key = { it.id }) { dispositivo ->
                    TarjetaDispositivo(dispositivo, vm)
                }
            }
        }
    }
}

@Composable
private fun TarjetaDispositivo(d: Dispositivo, vm: DispositivosViewModel) {
    Card(modifier = Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {

            // Cabecera: emoji, nombre, estado online e interruptor
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(d.emoji, fontSize = 30.sp)
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text(d.nombre, fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleMedium)
                    Text(
                        buildString {
                            append(d.productName.ifBlank { d.categoria })
                            append(if (d.online) "  ·  🟢 en línea" else "  ·  ⚪ sin conexión")
                        },
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                    )
                }
                d.codigoInterruptor?.let { code ->
                    Switch(
                        checked = d.encendido,
                        enabled = d.online,
                        onCheckedChange = { vm.enviar(d, code, it) },
                    )
                }
            }

            // Brillo (luces regulables)
            d.brillo?.let { b ->
                var arrastre by remember(b.valor) { mutableFloatStateOf(b.valor.toFloat()) }
                Column {
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                        Text("Brillo", style = MaterialTheme.typography.bodySmall)
                        val pct = ((arrastre - b.rango.first) * 100 /
                            (b.rango.last - b.rango.first)).toInt()
                        Text("$pct%", style = MaterialTheme.typography.bodySmall)
                    }
                    Slider(
                        value = arrastre,
                        onValueChange = { arrastre = it },
                        onValueChangeFinished = { vm.enviar(d, b.code, arrastre.toInt()) },
                        valueRange = b.rango.first.toFloat()..b.rango.last.toFloat(),
                        enabled = d.online && d.encendido,
                    )
                }
            }

            // Persianas y cortinas
            if (d.esPersiana) {
                var arrastre by remember(d.posicion) { mutableFloatStateOf((d.posicion ?: 0).toFloat()) }
                Column {
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                        Text("Apertura", style = MaterialTheme.typography.bodySmall)
                        Text("${arrastre.toInt()}%", style = MaterialTheme.typography.bodySmall)
                    }
                    Slider(
                        value = arrastre,
                        onValueChange = { arrastre = it },
                        onValueChangeFinished = { vm.enviar(d, "percent_control", arrastre.toInt()) },
                        valueRange = 0f..100f,
                        enabled = d.online,
                    )
                    if (d.estados.containsKey("control")) {
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedButton(
                                onClick = { vm.enviar(d, "control", "open") },
                                enabled = d.online, modifier = Modifier.weight(1f),
                            ) { Text("⬆️ Abrir") }
                            OutlinedButton(
                                onClick = { vm.enviar(d, "control", "stop") },
                                enabled = d.online, modifier = Modifier.weight(1f),
                            ) { Text("⏸ Parar") }
                            OutlinedButton(
                                onClick = { vm.enviar(d, "control", "close") },
                                enabled = d.online, modifier = Modifier.weight(1f),
                            ) { Text("⬇️ Cerrar") }
                        }
                    }
                }
            }
        }
    }
}
