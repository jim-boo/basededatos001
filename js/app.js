/**
 * app.js — Lógica de la interfaz gráfica.
 * Gestiona pestañas, renderizado de tarjetas y las acciones del usuario
 * sobre luces, persianas y pastillas.
 */
(() => {
  "use strict";

  const $ = (sel, ctx = document) => ctx.querySelector(sel);
  const $$ = (sel, ctx = document) => [...ctx.querySelectorAll(sel)];

  // ==================== Utilidades ====================
  function tostada(msg) {
    const t = $("#tostada");
    t.textContent = msg;
    t.classList.add("tostada--visible");
    clearTimeout(tostada._t);
    tostada._t = setTimeout(() => t.classList.remove("tostada--visible"), 2200);
  }

  const escapar = (s) =>
    String(s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));

  // ==================== Reloj ====================
  function tick() {
    const ahora = new Date();
    $("#reloj").textContent = ahora.toLocaleTimeString("es-ES", { hour: "2-digit", minute: "2-digit" });
  }
  setInterval(tick, 1000);
  tick();

  // ==================== Tema ====================
  const btnTema = $("#btn-tema");
  function aplicarTema(t) {
    document.documentElement.dataset.tema = t;
    btnTema.textContent = t === "oscuro" ? "☀️" : "🌙";
    localStorage.setItem("casa-tema", t);
  }
  aplicarTema(localStorage.getItem("casa-tema") || "claro");
  btnTema.addEventListener("click", () =>
    aplicarTema(document.documentElement.dataset.tema === "oscuro" ? "claro" : "oscuro")
  );

  // ==================== Pestañas ====================
  $$(".pestana").forEach((p) => {
    p.addEventListener("click", () => {
      $$(".pestana").forEach((x) => x.classList.remove("pestana--activa"));
      $$(".panel").forEach((x) => x.classList.remove("panel--activo"));
      p.classList.add("pestana--activa");
      $("#" + p.dataset.panel).classList.add("panel--activo");
    });
  });

  // ==================== LUCES ====================
  function renderLuces() {
    const cont = $("#lista-luces");
    const luces = Almacen.get("luces");
    if (!luces.length) {
      cont.innerHTML = vacio("💡", "No hay luces. Añade una para empezar.");
      return;
    }
    cont.innerHTML = luces
      .map(
        (l) => `
      <article class="tarjeta ${l.encendida ? "" : "tarjeta--apagada"}" data-id="${l.id}">
        <div class="tarjeta__cab">
          <div class="tarjeta__ident">
            <span class="tarjeta__icono">${l.icono}</span>
            <div>
              <div class="tarjeta__nombre">${escapar(l.nombre)}</div>
              <div class="tarjeta__sala">${escapar(l.sala)}</div>
            </div>
          </div>
          <label class="interruptor">
            <input type="checkbox" data-accion="luz-toggle" ${l.encendida ? "checked" : ""}>
            <span class="interruptor__pista"></span>
          </label>
        </div>
        <div class="control-fila">
          <div class="control-fila__etq"><span>Brillo</span><span class="val-brillo">${l.brillo}%</span></div>
          <input type="range" min="0" max="100" value="${l.brillo}" data-accion="luz-brillo">
        </div>
        <button class="tarjeta__borrar" data-accion="luz-borrar" title="Eliminar">🗑️</button>
      </article>`
      )
      .join("");
  }

  $("#lista-luces").addEventListener("input", (e) => {
    const tarjeta = e.target.closest(".tarjeta");
    if (!tarjeta) return;
    const id = tarjeta.dataset.id;
    const accion = e.target.dataset.accion;

    if (accion === "luz-toggle") {
      Almacen.actualizar("luces", id, { encendida: e.target.checked });
      tarjeta.classList.toggle("tarjeta--apagada", !e.target.checked);
      tostada(e.target.checked ? "Luz encendida" : "Luz apagada");
    } else if (accion === "luz-brillo") {
      const v = +e.target.value;
      Almacen.actualizar("luces", id, { brillo: v });
      $(".val-brillo", tarjeta).textContent = v + "%";
    }
  });

  $("#lista-luces").addEventListener("click", (e) => {
    if (e.target.dataset.accion !== "luz-borrar") return;
    const id = e.target.closest(".tarjeta").dataset.id;
    Almacen.borrar("luces", id);
    renderLuces();
    tostada("Luz eliminada");
  });

  $$("[data-luces-todas]").forEach((b) =>
    b.addEventListener("click", () => {
      const on = b.dataset.lucesTodas === "on";
      Almacen.get("luces").forEach((l) => Almacen.actualizar("luces", l.id, { encendida: on }));
      renderLuces();
      tostada(on ? "Todas encendidas" : "Todas apagadas");
    })
  );

  // ==================== PERSIANAS ====================
  function renderPersianas() {
    const cont = $("#lista-persianas");
    const persianas = Almacen.get("persianas");
    if (!persianas.length) {
      cont.innerHTML = vacio("🪟", "No hay persianas. Añade una para empezar.");
      return;
    }
    cont.innerHTML = persianas
      .map(
        (p) => `
      <article class="tarjeta" data-id="${p.id}">
        <div class="tarjeta__cab">
          <div class="tarjeta__ident">
            <span class="tarjeta__icono">${p.icono}</span>
            <div>
              <div class="tarjeta__nombre">${escapar(p.nombre)}</div>
              <div class="tarjeta__sala">${escapar(p.sala)}</div>
            </div>
          </div>
          <button class="tarjeta__borrar" data-accion="persiana-borrar" title="Eliminar">🗑️</button>
        </div>
        <div class="persiana-visual">
          <div class="persiana-visual__lamas" style="height:${100 - p.posicion}%"></div>
        </div>
        <div class="control-fila">
          <div class="control-fila__etq"><span>Apertura</span><span class="val-pos">${p.posicion}%</span></div>
          <input type="range" min="0" max="100" value="${p.posicion}" data-accion="persiana-pos">
        </div>
        <div class="botonera">
          <button class="btn btn--sec" data-accion="persiana-cerrar">⬇️ Cerrar</button>
          <button class="btn btn--sec" data-accion="persiana-mitad">◑ 50%</button>
          <button class="btn btn--sec" data-accion="persiana-abrir">⬆️ Abrir</button>
        </div>
      </article>`
      )
      .join("");
  }

  function fijarPersiana(tarjeta, id, pos) {
    Almacen.actualizar("persianas", id, { posicion: pos });
    $(".val-pos", tarjeta).textContent = pos + "%";
    $(".persiana-visual__lamas", tarjeta).style.height = 100 - pos + "%";
    $('[data-accion="persiana-pos"]', tarjeta).value = pos;
  }

  $("#lista-persianas").addEventListener("input", (e) => {
    if (e.target.dataset.accion !== "persiana-pos") return;
    const tarjeta = e.target.closest(".tarjeta");
    fijarPersiana(tarjeta, tarjeta.dataset.id, +e.target.value);
  });

  $("#lista-persianas").addEventListener("click", (e) => {
    const accion = e.target.dataset.accion;
    const tarjeta = e.target.closest(".tarjeta");
    if (!tarjeta) return;
    const id = tarjeta.dataset.id;

    if (accion === "persiana-cerrar") fijarPersiana(tarjeta, id, 0);
    else if (accion === "persiana-mitad") fijarPersiana(tarjeta, id, 50);
    else if (accion === "persiana-abrir") fijarPersiana(tarjeta, id, 100);
    else if (accion === "persiana-borrar") {
      Almacen.borrar("persianas", id);
      renderPersianas();
      tostada("Persiana eliminada");
    }
  });

  $$("[data-persianas-todas]").forEach((b) =>
    b.addEventListener("click", () => {
      const pos = +b.dataset.persianasTodas;
      Almacen.get("persianas").forEach((p) => Almacen.actualizar("persianas", p.id, { posicion: pos }));
      renderPersianas();
      tostada(pos === 0 ? "Todas cerradas" : "Todas abiertas");
    })
  );

  // ==================== PASTILLAS ====================
  function proximaHora(horas) {
    // Devuelve la próxima hora del día a partir de ahora (o null si ya pasaron todas).
    const ahora = new Date();
    const minAhora = ahora.getHours() * 60 + ahora.getMinutes();
    let mejor = null;
    horas.forEach((h) => {
      const [hh, mm] = h.split(":").map(Number);
      const m = hh * 60 + mm;
      if (m >= minAhora && (mejor === null || m < mejor.min)) mejor = { texto: h, min: m };
    });
    return mejor ? mejor.texto : null;
  }

  function renderPastillas() {
    const cont = $("#lista-pastillas");
    const pastillas = Almacen.get("pastillas");
    if (!pastillas.length) {
      cont.innerHTML = vacio("💊", "No hay pastillas registradas. Añade tu medicación.");
      return;
    }
    cont.innerHTML = pastillas
      .map((m) => {
        const prox = proximaHora(m.horas);
        const chips = m.horas
          .map((h) => `<span class="chip ${h === prox && !m.tomadaHoy ? "chip--proxima" : ""}">🕒 ${h}</span>`)
          .join("");
        return `
        <div class="pastilla ${m.tomadaHoy ? "pastilla--tomada" : ""}" data-id="${m.id}">
          <span class="pastilla__icono">${m.icono}</span>
          <div class="pastilla__info">
            <div class="pastilla__nombre">${escapar(m.nombre)}</div>
            <div class="pastilla__detalle">${escapar(m.dosis)}</div>
            <div class="pastilla__horas">${chips}</div>
          </div>
          <div class="pastilla__acc">
            <button class="btn ${m.tomadaHoy ? "btn--sec" : "btn--pri"}" data-accion="pastilla-tomar">
              ${m.tomadaHoy ? "↩️ Deshacer" : "✔️ Tomada"}
            </button>
            <button class="btn btn--peligro" data-accion="pastilla-borrar">Eliminar</button>
          </div>
        </div>`;
      })
      .join("");
  }

  $("#lista-pastillas").addEventListener("click", (e) => {
    const accion = e.target.dataset.accion;
    const fila = e.target.closest(".pastilla");
    if (!fila) return;
    const id = fila.dataset.id;

    if (accion === "pastilla-tomar") {
      const m = Almacen.buscar("pastillas", id);
      const nuevo = !m.tomadaHoy;
      Almacen.actualizar("pastillas", id, {
        tomadaHoy: nuevo,
        ultimaToma: nuevo ? new Date().toISOString() : null,
      });
      renderPastillas();
      tostada(nuevo ? "💊 ¡Registrada! Que te mejores." : "Marca deshecha");
    } else if (accion === "pastilla-borrar") {
      Almacen.borrar("pastillas", id);
      renderPastillas();
      tostada("Pastilla eliminada");
    }
  });

  // ==================== MODAL (añadir) ====================
  const modal = $("#modal");
  const modalForm = $("#modal-form");
  let modalTipo = null;

  const CAMPOS = {
    luces: [
      { name: "nombre", etq: "Nombre", tipo: "text", req: true },
      { name: "sala", etq: "Sala", tipo: "text", req: true },
      { name: "icono", etq: "Icono", tipo: "select", opciones: ["💡", "🛏️", "🍳", "🚿", "🛋️", "🪑", "🌟"] },
    ],
    persianas: [
      { name: "nombre", etq: "Nombre", tipo: "text", req: true },
      { name: "sala", etq: "Sala", tipo: "text", req: true },
      { name: "icono", etq: "Icono", tipo: "select", opciones: ["🪟", "🌇", "🌆", "🏙️", "🌄"] },
    ],
    pastillas: [
      { name: "nombre", etq: "Nombre del medicamento", tipo: "text", req: true },
      { name: "dosis", etq: "Dosis", tipo: "text", req: true, ph: "Ej: 1 comprimido" },
      { name: "horas", etq: "Horas (separadas por comas)", tipo: "text", req: true, ph: "09:00, 21:00" },
      { name: "icono", etq: "Icono", tipo: "select", opciones: ["💊", "🐟", "🩹", "💉", "🧴", "🌡️"] },
    ],
  };

  function abrirModal(tipo) {
    modalTipo = tipo;
    $("#modal-titulo").textContent = "Añadir " + { luces: "luz", persianas: "persiana", pastillas: "pastilla" }[tipo];
    modalForm.innerHTML = CAMPOS[tipo]
      .map((c) => {
        if (c.tipo === "select") {
          return `<div class="campo"><label>${c.etq}</label><select name="${c.name}">${c.opciones
            .map((o) => `<option>${o}</option>`)
            .join("")}</select></div>`;
        }
        return `<div class="campo"><label>${c.etq}</label><input name="${c.name}" type="${c.tipo}" placeholder="${c.ph || ""}" ${c.req ? "required" : ""}></div>`;
      })
      .join("");
    modal.classList.remove("oculto");
    modalForm.querySelector("input")?.focus();
  }

  function cerrarModal() {
    modal.classList.add("oculto");
    modalTipo = null;
  }

  function guardarModal() {
    const fd = new FormData(modalForm);
    const obj = Object.fromEntries(fd.entries());

    // Validación básica.
    for (const c of CAMPOS[modalTipo]) {
      if (c.req && !String(obj[c.name] || "").trim()) {
        tostada("Completa el campo: " + c.etq);
        return;
      }
    }

    if (modalTipo === "luces") {
      Almacen.anadir("luces", { nombre: obj.nombre, sala: obj.sala, icono: obj.icono, encendida: false, brillo: 70 });
      renderLuces();
    } else if (modalTipo === "persianas") {
      Almacen.anadir("persianas", { nombre: obj.nombre, sala: obj.sala, icono: obj.icono, posicion: 100 });
      renderPersianas();
    } else if (modalTipo === "pastillas") {
      const horas = obj.horas
        .split(",")
        .map((h) => h.trim())
        .filter((h) => /^\d{1,2}:\d{2}$/.test(h));
      if (!horas.length) {
        tostada("Introduce al menos una hora válida (HH:MM)");
        return;
      }
      Almacen.anadir("pastillas", {
        nombre: obj.nombre,
        dosis: obj.dosis,
        icono: obj.icono,
        horas,
        tomadaHoy: false,
        ultimaToma: null,
      });
      renderPastillas();
    }
    cerrarModal();
    tostada("Añadido correctamente");
  }

  $("#btn-add-luz").addEventListener("click", () => abrirModal("luces"));
  $("#btn-add-persiana").addEventListener("click", () => abrirModal("persianas"));
  $("#btn-add-pastilla").addEventListener("click", () => abrirModal("pastillas"));
  $("#modal-cancelar").addEventListener("click", cerrarModal);
  $("#modal-guardar").addEventListener("click", guardarModal);
  modal.addEventListener("click", (e) => { if (e.target === modal) cerrarModal(); });
  modalForm.addEventListener("submit", (e) => { e.preventDefault(); guardarModal(); });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape" && !modal.classList.contains("oculto")) cerrarModal(); });

  // ==================== Plantilla vacía ====================
  function vacio(emoji, texto) {
    return `<div class="vacio"><span class="vacio__emoji">${emoji}</span>${texto}</div>`;
  }

  // ==================== Arranque ====================
  renderLuces();
  renderPersianas();
  renderPastillas();
})();
