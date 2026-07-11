/**
 * app.js — Interfaz de Casa Domótica × Tuya Cloud.
 *
 * Principios:
 *  - La estructura (plantas/habitaciones/dispositivos) y el último estado
 *    conocido llegan de api/estructura.php (solo MySQL): pintado instantáneo.
 *  - Los filtros Planta × Tipología se aplican 100 % en cliente: cambiar de
 *    vista no genera tráfico hacia Tuya.
 *  - Refrescar estados = UNA llamada a api/estados.php, que hace batch a Tuya.
 *  - Cada acción de usuario = POST api/comando.php con actualización optimista.
 */
(() => {
  "use strict";

  const $ = (sel, ctx = document) => ctx.querySelector(sel);
  const $$ = (sel, ctx = document) => [...ctx.querySelectorAll(sel)];

  const API = "api/";

  // ==================== Estado global de la UI ====================
  const estado = {
    plantas: [],
    habitaciones: [],
    dispositivos: [],
    filtroPlanta: "todas",   // "todas" | id numérico
    filtroTipo: "todos",     // "todos" | persiana|luz|enchufe|clima|sensor
  };

  const TIPOS = [
    { clave: "todos",    etq: "Todos",       icono: "🏠" },
    { clave: "persiana", etq: "Persianas",   icono: "🪟" },
    { clave: "luz",      etq: "Luces",       icono: "💡" },
    { clave: "enchufe",  etq: "Enchufes",    icono: "🔌" },
    { clave: "clima",    etq: "Climatización", icono: "🌡️" },
    { clave: "sensor",   etq: "Sensores",    icono: "📡" },
  ];

  // ==================== Utilidades ====================
  function tostada(msg) {
    const t = $("#tostada");
    t.textContent = msg;
    t.classList.add("tostada--visible");
    clearTimeout(tostada._t);
    tostada._t = setTimeout(() => t.classList.remove("tostada--visible"), 2400);
  }

  const escapar = (s) =>
    String(s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));

  async function api(ruta, opciones) {
    const r = await fetch(API + ruta, opciones);
    const dato = await r.json().catch(() => ({}));
    if (!r.ok || dato.ok === false) {
      throw new Error(dato.error || `Error HTTP ${r.status}`);
    }
    return dato;
  }

  const dispositivo = (id) => estado.dispositivos.find((d) => d.id === Number(id));
  const habitacion = (id) => estado.habitaciones.find((h) => h.id == id);
  const planta = (id) => estado.plantas.find((p) => p.id == id);

  // ==================== Reloj y tema ====================
  function tick() {
    $("#reloj").textContent = new Date().toLocaleTimeString("es-ES", { hour: "2-digit", minute: "2-digit" });
  }
  setInterval(tick, 1000); tick();

  const btnTema = $("#btn-tema");
  function aplicarTema(t) {
    document.documentElement.dataset.tema = t;
    btnTema.textContent = t === "oscuro" ? "☀️" : "🌙";
    localStorage.setItem("casa-tema", t);
  }
  aplicarTema(localStorage.getItem("casa-tema") || "claro");
  btnTema.addEventListener("click", () =>
    aplicarTema(document.documentElement.dataset.tema === "oscuro" ? "claro" : "oscuro"));

  // ==================== Pestañas principales ====================
  $$(".pestana").forEach((p) =>
    p.addEventListener("click", () => {
      $$(".pestana").forEach((x) => x.classList.remove("pestana--activa"));
      $$(".panel").forEach((x) => x.classList.remove("panel--activo"));
      p.classList.add("pestana--activa");
      $("#" + p.dataset.panel).classList.add("panel--activo");
    }));

  // ==================== Carga inicial ====================
  async function cargarEstructura() {
    try {
      const d = await api("estructura.php");
      estado.plantas = d.plantas;
      estado.habitaciones = d.habitaciones;
      estado.dispositivos = d.dispositivos;
      $("#aviso-api").classList.add("oculto");
      renderFiltros();
      renderHogar();
      poblarSelectores();
      cargarAutomatizaciones();
      cargarHorarios();
    } catch (e) {
      const aviso = $("#aviso-api");
      aviso.textContent = "⚠️ No se pudo conectar con la API (" + e.message +
        "). Comprueba que el hosting sirve PHP y que config.local.php y la base de datos existen.";
      aviso.classList.remove("oculto");
    }
  }

  // ==================== Filtros cruzados ====================
  function renderFiltros() {
    $("#barra-plantas").innerHTML =
      `<button class="filtro ${estado.filtroPlanta === "todas" ? "filtro--activo" : ""}" data-planta="todas">Todas las plantas</button>` +
      estado.plantas.map((p) =>
        `<button class="filtro ${estado.filtroPlanta == p.id ? "filtro--activo" : ""}" data-planta="${p.id}">${escapar(p.nombre)}</button>`
      ).join("");

    $("#barra-tipos").innerHTML = TIPOS.map((t) =>
      `<button class="filtro ${estado.filtroTipo === t.clave ? "filtro--activo" : ""}" data-tipo="${t.clave}">${t.icono} ${t.etq}</button>`
    ).join("");
  }

  $("#barra-plantas").addEventListener("click", (e) => {
    const b = e.target.closest("[data-planta]");
    if (!b) return;
    estado.filtroPlanta = b.dataset.planta === "todas" ? "todas" : Number(b.dataset.planta);
    renderFiltros(); renderHogar();
    refrescarEstados(false); // batch de la vista recién abierta
  });

  $("#barra-tipos").addEventListener("click", (e) => {
    const b = e.target.closest("[data-tipo]");
    if (!b) return;
    estado.filtroTipo = b.dataset.tipo;
    renderFiltros(); renderHogar(); // filtro en cliente: cero llamadas
  });

  // ==================== Render del hogar ====================
  function dispositivosVisibles() {
    return estado.dispositivos.filter((d) => {
      if (estado.filtroTipo !== "todos" && d.tipo !== estado.filtroTipo) return false;
      if (estado.filtroPlanta !== "todas") {
        const h = habitacion(d.habitacion_id);
        if (!h || h.planta_id != estado.filtroPlanta) return false;
      }
      return true;
    });
  }

  function renderHogar() {
    const cont = $("#lista-hogar");
    const visibles = dispositivosVisibles();
    if (!visibles.length) {
      cont.innerHTML = `<div class="vacio"><span class="vacio__emoji">🔍</span>
        No hay dispositivos que coincidan con el filtro actual.</div>`;
      return;
    }
    // Agrupar por habitación respetando el orden de plantas/habitaciones.
    const porHabitacion = new Map();
    visibles.forEach((d) => {
      if (!porHabitacion.has(d.habitacion_id)) porHabitacion.set(d.habitacion_id, []);
      porHabitacion.get(d.habitacion_id).push(d);
    });

    let html = "";
    estado.habitaciones.forEach((h) => {
      const lista = porHabitacion.get(h.id);
      if (!lista) return;
      const p = planta(h.planta_id);
      html += `<section class="habitacion">
        <div class="habitacion__titulo">
          <h3>${escapar(h.nombre)}</h3>
          <span class="habitacion__planta">${p ? escapar(p.nombre) : ""}</span>
        </div>
        <div class="rejilla">${lista.map(tarjetaDispositivo).join("")}</div>
      </section>`;
    });
    cont.innerHTML = html;
  }

  function tarjetaDispositivo(d) {
    const m = d.mapping || {};
    const e = d.estado || {};
    const off = d.online ? "" : "tarjeta--offline";
    const cab = `
      <div class="tarjeta__cab">
        <div class="tarjeta__ident">
          <span class="tarjeta__icono">${d.icono}</span>
          <div>
            <div class="tarjeta__nombre">${escapar(d.nombre)}</div>
            <div class="tarjeta__sala">${TIPOS.find((t) => t.clave === d.tipo)?.etq || d.tipo}</div>
          </div>
        </div>__DERECHA__
      </div>`;

    if (d.tipo === "luz" || d.tipo === "enchufe" || d.tipo === "clima") {
      const codeSw = m.interruptor;
      const encendido = !!e[codeSw];
      const interruptor = codeSw
        ? `<label class="interruptor">
             <input type="checkbox" data-acc="conmutar" data-code="${codeSw}" ${encendido ? "checked" : ""}>
             <span class="interruptor__pista"></span>
           </label>`
        : "";
      let cuerpo = "";

      if (d.tipo === "luz" && m.brillo) {
        const max = Number(m.brillo_max) || 1000;
        const pct = Math.round(((Number(e[m.brillo]) || 0) / max) * 100);
        cuerpo = `<div class="control-fila">
          <div class="control-fila__etq"><span>Brillo</span><span class="val-brillo">${pct}%</span></div>
          <input type="range" min="1" max="100" value="${pct}"
                 data-acc="brillo" data-code="${m.brillo}" data-max="${max}">
        </div>`;
      }
      if (d.tipo === "clima") {
        const obj = e[m.temp_objetivo];
        const act = e[m.temp_actual];
        cuerpo = `<div class="clima-control">
            <button class="btn btn--sec" data-acc="temp" data-delta="-1" data-code="${m.temp_objetivo || ""}">−</button>
            <span class="clima-temp">${obj ?? "--"}°</span>
            <button class="btn btn--sec" data-acc="temp" data-delta="1" data-code="${m.temp_objetivo || ""}">+</button>
          </div>
          ${act !== undefined ? `<div class="clima-actual">Actual: ${act}°</div>` : ""}`;
      }
      return `<article class="tarjeta ${encendido ? "" : "tarjeta--apagada"} ${off}" data-id="${d.id}">
        ${cab.replace("__DERECHA__", interruptor)}${cuerpo}</article>`;
    }

    if (d.tipo === "persiana") {
      const code = m.posicion;
      const pos = Math.max(0, Math.min(100, Number(e[code]) || 0));
      return `<article class="tarjeta ${off}" data-id="${d.id}">
        ${cab.replace("__DERECHA__", "")}
        <div class="persiana-visual"><div class="persiana-visual__lamas" style="height:${100 - pos}%"></div></div>
        <div class="control-fila">
          <div class="control-fila__etq"><span>Apertura</span><span class="val-pos">${pos}%</span></div>
          <input type="range" min="0" max="100" value="${pos}" data-acc="posicion" data-code="${code}">
        </div>
        <div class="botonera">
          <button class="btn btn--sec" data-acc="pos-fija" data-code="${code}" data-valor="0">⬇️ Cerrar</button>
          <button class="btn btn--sec" data-acc="pos-fija" data-code="${code}" data-valor="50">◑ 50%</button>
          <button class="btn btn--sec" data-acc="pos-fija" data-code="${code}" data-valor="100">⬆️ Abrir</button>
        </div>
      </article>`;
    }

    // Sensores: solo lectura
    const valores = m.valores || {};
    const chips = Object.entries(valores).map(([etq, code]) =>
      `<span class="chip">${escapar(etq)}: <b>${escapar(String(e[code] ?? "—"))}</b></span>`).join("")
      || `<span class="chip">Sin lecturas</span>`;
    return `<article class="tarjeta ${off}" data-id="${d.id}">
      ${cab.replace("__DERECHA__", "")}<div class="chips">${chips}</div></article>`;
  }

  // ==================== Acciones sobre dispositivos ====================
  async function enviarComando(d, comandos) {
    try {
      await api("comando.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ dispositivo_id: d.id, comandos }),
      });
      comandos.forEach((c) => { d.estado[c.code] = c.value; }); // optimista
      renderHogar();
    } catch (e) {
      tostada("❌ " + e.message);
      refrescarEstados(false); // resincronizar con la realidad
    }
  }

  $("#lista-hogar").addEventListener("change", (e) => {
    const t = e.target;
    const d = dispositivo(t.closest(".tarjeta")?.dataset.id);
    if (!d) return;
    if (t.dataset.acc === "conmutar") {
      enviarComando(d, [{ code: t.dataset.code, value: t.checked }]);
    } else if (t.dataset.acc === "brillo") {
      const bruto = Math.round((Number(t.value) / 100) * Number(t.dataset.max));
      enviarComando(d, [{ code: t.dataset.code, value: bruto }]);
    } else if (t.dataset.acc === "posicion") {
      enviarComando(d, [{ code: t.dataset.code, value: Number(t.value) }]);
    }
  });

  $("#lista-hogar").addEventListener("input", (e) => {
    // Feedback visual durante el arrastre; el comando sale en "change".
    const t = e.target;
    const tarjeta = t.closest(".tarjeta");
    if (!tarjeta) return;
    if (t.dataset.acc === "brillo") $(".val-brillo", tarjeta).textContent = t.value + "%";
    if (t.dataset.acc === "posicion") {
      $(".val-pos", tarjeta).textContent = t.value + "%";
      $(".persiana-visual__lamas", tarjeta).style.height = (100 - t.value) + "%";
    }
  });

  $("#lista-hogar").addEventListener("click", (e) => {
    const b = e.target.closest("[data-acc]");
    if (!b) return;
    const d = dispositivo(b.closest(".tarjeta")?.dataset.id);
    if (!d) return;
    if (b.dataset.acc === "pos-fija") {
      enviarComando(d, [{ code: b.dataset.code, value: Number(b.dataset.valor) }]);
    } else if (b.dataset.acc === "temp" && b.dataset.code) {
      const actual = Number(d.estado[b.dataset.code]) || 20;
      enviarComando(d, [{ code: b.dataset.code, value: actual + Number(b.dataset.delta) }]);
    }
  });

  // ==================== Refresco batch de estados ====================
  async function refrescarEstados(avisar = true) {
    const btn = $("#btn-refrescar");
    btn.classList.add("btn-icono--girando");
    try {
      const q = estado.filtroPlanta === "todas" ? "" : "?planta_id=" + estado.filtroPlanta;
      const d = await api("estados.php" + q);
      d.dispositivos.forEach((fresco) => {
        const local = dispositivo(fresco.id);
        if (local) { local.estado = fresco.estado; local.online = fresco.online; }
      });
      renderHogar();
      if (avisar) tostada(d.origen === "tuya" ? "Estados actualizados desde Tuya" : "Estados servidos desde caché");
    } catch (e) {
      if (avisar) tostada("❌ " + e.message);
    } finally {
      btn.classList.remove("btn-icono--girando");
    }
  }
  $("#btn-refrescar").addEventListener("click", () => refrescarEstados(true));

  // ==================== Opciones de disparador y acción ====================
  function opcionesDisparador(d) {
    const m = d.mapping || {};
    const op = [];
    if (m.interruptor) {
      op.push({ etq: "Se enciende", v: { code: m.interruptor, valor: true } });
      op.push({ etq: "Se apaga", v: { code: m.interruptor, valor: false } });
    }
    if (d.tipo === "persiana" && m.posicion) {
      op.push({ etq: "Se abre del todo", v: { code: m.posicion, valor: 100 } });
      op.push({ etq: "Se cierra del todo", v: { code: m.posicion, valor: 0 } });
    }
    if (d.tipo === "sensor") {
      Object.entries(m.valores || {}).forEach(([etq, code]) => {
        if (code === "pir") {
          op.push({ etq: `${etq}: detectado`, v: { code, valor: "pir" } });
        } else {
          op.push({ etq: `${etq}: activado`, v: { code, valor: true } });
          op.push({ etq: `${etq}: desactivado`, v: { code, valor: false } });
        }
      });
    }
    return op;
  }

  function opcionesAccion(d) {
    const m = d.mapping || {};
    const op = [];
    if (m.interruptor) {
      op.push({ etq: "Encender", v: [{ code: m.interruptor, value: true }] });
      op.push({ etq: "Apagar", v: [{ code: m.interruptor, value: false }] });
    }
    if (d.tipo === "luz" && m.brillo) {
      const max = Number(m.brillo_max) || 1000;
      op.push({ etq: "Encender al 50 %", v: [{ code: m.interruptor, value: true }, { code: m.brillo, value: Math.round(max / 2) }] });
      op.push({ etq: "Encender al 100 %", v: [{ code: m.interruptor, value: true }, { code: m.brillo, value: max }] });
    }
    if (d.tipo === "persiana" && m.posicion) {
      op.push({ etq: "Abrir", v: [{ code: m.posicion, value: 100 }] });
      op.push({ etq: "Posición 50 %", v: [{ code: m.posicion, value: 50 }] });
      op.push({ etq: "Cerrar", v: [{ code: m.posicion, value: 0 }] });
    }
    return op;
  }

  function poblarSelectDispositivos(select, filtro = () => true) {
    select.innerHTML = estado.dispositivos.filter(filtro).map((d) => {
      const h = habitacion(d.habitacion_id);
      return `<option value="${d.id}">${d.icono} ${escapar(d.nombre)} (${h ? escapar(h.nombre) : "?"})</option>`;
    }).join("");
  }

  function poblarSelectOpciones(select, opciones) {
    select.innerHTML = opciones.length
      ? opciones.map((o, i) => `<option value="${i}">${escapar(o.etq)}</option>`).join("")
      : `<option value="">— sin opciones para este dispositivo —</option>`;
  }

  function poblarSelectores() {
    // Automatizaciones
    poblarSelectDispositivos($("#sel-auto-origen"));
    poblarSelectDispositivos($("#sel-auto-destino"), (d) => d.tipo !== "sensor");
    actualizarDisparadores();
    actualizarAccionesAuto();
    // Horarios
    poblarSelectDispositivos($("#sel-hor-dispositivo"), (d) => d.tipo !== "sensor");
    actualizarAccionesHorario();
    renderChipsHorario();
  }

  const actualizarDisparadores = () => {
    const d = dispositivo($("#sel-auto-origen").value);
    poblarSelectOpciones($("#sel-auto-disparador"), d ? opcionesDisparador(d) : []);
  };
  const actualizarAccionesAuto = () => {
    const d = dispositivo($("#sel-auto-destino").value);
    poblarSelectOpciones($("#sel-auto-accion"), d ? opcionesAccion(d) : []);
  };
  const actualizarAccionesHorario = () => {
    const d = dispositivo($("#sel-hor-dispositivo").value);
    poblarSelectOpciones($("#sel-hor-accion"), d ? opcionesAccion(d) : []);
  };
  $("#sel-auto-origen").addEventListener("change", actualizarDisparadores);
  $("#sel-auto-destino").addEventListener("change", actualizarAccionesAuto);
  $("#sel-hor-dispositivo").addEventListener("change", actualizarAccionesHorario);

  // ==================== Automatizaciones ====================
  async function cargarAutomatizaciones() {
    try {
      const d = await api("automatizaciones.php");
      const cont = $("#lista-automatizaciones");
      if (!d.automatizaciones.length) {
        cont.innerHTML = `<div class="vacio"><span class="vacio__emoji">⚡</span>Sin automatizaciones todavía.</div>`;
        return;
      }
      cont.innerHTML = d.automatizaciones.map((a) => {
        const disp = JSON.parse(a.estado_disparador || "{}");
        const cond = a.condiciones ? JSON.parse(a.condiciones) : null;
        const franja = cond?.reglas?.find((r) => r.tipo === "franja_horaria");
        const retardo = Number(a.retardo_segundos)
          ? (a.retardo_segundos % 60 === 0 ? (a.retardo_segundos / 60) + " min" : a.retardo_segundos + " s")
          : "inmediato";
        return `<div class="regla" data-id="${a.id}">
          <span class="regla__icono">⚡</span>
          <div class="regla__info">
            <div class="regla__titulo">${escapar(a.nombre || "Automatización " + a.id)}</div>
            <div class="regla__detalle">
              Si <b>${escapar(a.origen_nombre)}</b> → <code>${escapar(disp.code ?? "?")} = ${escapar(String(disp.valor))}</code>
              entonces <b>${escapar(a.destino_nombre)}</b> · ${retardo}
            </div>
            <div class="chips regla__chips">
              ${franja ? `<span class="chip">🌙 entre ${franja.desde} y ${franja.hasta}</span>` : ""}
              ${Number(a.activa) ? "" : `<span class="chip">⏸️ inactiva</span>`}
            </div>
          </div>
          <button class="btn btn--peligro btn--mini" data-borrar-auto="${a.id}">Eliminar</button>
        </div>`;
      }).join("");
    } catch (e) {
      $("#lista-automatizaciones").innerHTML = `<div class="vacio">⚠️ ${escapar(e.message)}</div>`;
    }
  }

  $("#form-automatizacion").addEventListener("submit", async (e) => {
    e.preventDefault();
    const f = e.target;
    const origen = dispositivo(f.origen.value);
    const destino = dispositivo(f.destino.value);
    const disparador = origen && opcionesDisparador(origen)[Number(f.disparador.value)];
    const accion = destino && opcionesAccion(destino)[Number(f.accion.value)];
    if (!origen || !destino || !disparador || !accion) {
      tostada("Completa origen, disparador, destino y acción"); return;
    }
    const condiciones = (f.cond_desde.value && f.cond_hasta.value)
      ? { logica: "AND", reglas: [{ tipo: "franja_horaria", desde: f.cond_desde.value, hasta: f.cond_hasta.value }] }
      : undefined;
    try {
      await api("automatizaciones.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          nombre: f.nombre.value.trim(),
          dispositivo_origen_id: origen.id,
          estado_disparador: disparador.v,
          condiciones,
          dispositivo_destino_id: destino.id,
          accion: accion.v,
          retardo_segundos: Math.max(0, Number(f.retardo.value) * Number(f.retardo_unidad.value)),
        }),
      });
      f.reset(); actualizarDisparadores(); actualizarAccionesAuto();
      cargarAutomatizaciones();
      tostada("⚡ Automatización creada");
    } catch (err) { tostada("❌ " + err.message); }
  });

  $("#lista-automatizaciones").addEventListener("click", async (e) => {
    const id = e.target.dataset.borrarAuto;
    if (!id) return;
    try {
      await api("automatizaciones.php?id=" + id, { method: "DELETE" });
      cargarAutomatizaciones();
      tostada("Automatización eliminada");
    } catch (err) { tostada("❌ " + err.message); }
  });

  // ==================== Horarios ====================
  const DIAS = [["L", "Lun"], ["M", "Mar"], ["X", "Mié"], ["J", "Jue"], ["V", "Vie"], ["S", "Sáb"], ["D", "Dom"]];
  const MESES = ["Ene", "Feb", "Mar", "Abr", "May", "Jun", "Jul", "Ago", "Sep", "Oct", "Nov", "Dic"];

  function chipCheck(nombre, valor, etq) {
    return `<label class="chip-check"><input type="checkbox" name="${nombre}" value="${valor}"><span>${etq}</span></label>`;
  }

  function renderChipsHorario() {
    $("#chips-dias").innerHTML = DIAS.map(([v, e]) => chipCheck("dia", v, e)).join("");
    $("#chips-semanas").innerHTML = [1, 2, 3, 4, 5].map((n) => chipCheck("semana", n, n + "ª")).join("");
    $("#chips-meses").innerHTML = MESES.map((m, i) => chipCheck("mes", i + 1, m)).join("");
  }

  async function cargarHorarios() {
    try {
      const d = await api("horarios.php");
      const cont = $("#lista-horarios");
      if (!d.horarios.length) {
        cont.innerHTML = `<div class="vacio"><span class="vacio__emoji">⏰</span>Sin horarios programados.</div>`;
        return;
      }
      cont.innerHTML = d.horarios.map((h) => {
        const patron = [
          h.dias_semana ? "días: " + h.dias_semana : "todos los días",
          h.semanas_mes ? "semanas: " + h.semanas_mes : null,
          h.meses ? "meses: " + h.meses : null,
        ].filter(Boolean).join(" · ");
        return `<div class="regla" data-id="${h.id}">
          <span class="regla__icono">⏰</span>
          <div class="regla__info">
            <div class="regla__titulo">${String(h.hora).slice(0, 5)} — ${escapar(h.dispositivo_nombre)}</div>
            <div class="regla__detalle">${escapar(patron)}</div>
            <div class="chips regla__chips">
              ${h.ultima_ejecucion ? `<span class="chip">última: ${escapar(h.ultima_ejecucion)}</span>` : ""}
              ${Number(h.activa) ? "" : `<span class="chip">⏸️ inactivo</span>`}
            </div>
          </div>
          <button class="btn btn--peligro btn--mini" data-borrar-horario="${h.id}">Eliminar</button>
        </div>`;
      }).join("");
    } catch (e) {
      $("#lista-horarios").innerHTML = `<div class="vacio">⚠️ ${escapar(e.message)}</div>`;
    }
  }

  $("#form-horario").addEventListener("submit", async (e) => {
    e.preventDefault();
    const f = e.target;
    const d = dispositivo(f.dispositivo.value);
    const accion = d && opcionesAccion(d)[Number(f.accion.value)];
    if (!d || !accion || !f.hora.value) {
      tostada("Completa dispositivo, acción y hora"); return;
    }
    const marcados = (nombre) => $$(`input[name="${nombre}"]:checked`, f).map((c) => c.value);
    try {
      await api("horarios.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          dispositivo_id: d.id,
          hora: f.hora.value,
          dias_semana: marcados("dia"),
          semanas_mes: marcados("semana"),
          meses: marcados("mes"),
          accion_estado: accion.v,
        }),
      });
      f.reset();
      actualizarAccionesHorario();
      cargarHorarios();
      tostada("⏰ Horario creado");
    } catch (err) { tostada("❌ " + err.message); }
  });

  $("#lista-horarios").addEventListener("click", async (e) => {
    const id = e.target.dataset.borrarHorario;
    if (!id) return;
    try {
      await api("horarios.php?id=" + id, { method: "DELETE" });
      cargarHorarios();
      tostada("Horario eliminado");
    } catch (err) { tostada("❌ " + err.message); }
  });

  // ==================== Arranque ====================
  cargarEstructura();
})();
