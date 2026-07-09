/**
 * almacen.js — Capa de persistencia sobre localStorage.
 * Actúa como la "base de datos" de la aplicación. Guarda el estado
 * de luces, persianas y pastillas para que se conserve entre sesiones.
 */
const Almacen = (() => {
  const CLAVE = "casa-domotica-v1";

  // Datos de ejemplo la primera vez que se abre la app.
  const SEMILLA = {
    luces: [
      { id: "l1", nombre: "Techo",   sala: "Salón",     icono: "💡", encendida: true,  brillo: 80 },
      { id: "l2", nombre: "Mesita",  sala: "Dormitorio",icono: "🛏️", encendida: false, brillo: 40 },
      { id: "l3", nombre: "Cocina",  sala: "Cocina",    icono: "🍳", encendida: true,  brillo: 100 },
    ],
    persianas: [
      { id: "p1", nombre: "Ventanal", sala: "Salón",      icono: "🪟", posicion: 100 },
      { id: "p2", nombre: "Balcón",   sala: "Dormitorio", icono: "🌇", posicion: 30 },
    ],
    pastillas: [
      { id: "m1", nombre: "Vitamina D", dosis: "1 comprimido", icono: "💊", horas: ["09:00"], tomadaHoy: false, ultimaToma: null },
      { id: "m2", nombre: "Omega 3",    dosis: "2 cápsulas",   icono: "🐟", horas: ["09:00", "21:00"], tomadaHoy: false, ultimaToma: null },
    ],
  };

  let datos = cargar();

  function cargar() {
    try {
      const guardado = localStorage.getItem(CLAVE);
      if (guardado) return JSON.parse(guardado);
    } catch (e) {
      console.warn("No se pudo leer el almacén:", e);
    }
    return structuredClone(SEMILLA);
  }

  function guardar() {
    try {
      localStorage.setItem(CLAVE, JSON.stringify(datos));
    } catch (e) {
      console.warn("No se pudo guardar el almacén:", e);
    }
  }

  const nuevoId = () => "x" + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);

  return {
    // --- Lectura ---
    get: (tipo) => datos[tipo],
    buscar: (tipo, id) => datos[tipo].find((el) => el.id === id),

    // --- Escritura ---
    anadir(tipo, obj) {
      obj.id = nuevoId();
      datos[tipo].push(obj);
      guardar();
      return obj;
    },
    actualizar(tipo, id, cambios) {
      const el = datos[tipo].find((x) => x.id === id);
      if (el) Object.assign(el, cambios);
      guardar();
      return el;
    },
    borrar(tipo, id) {
      datos[tipo] = datos[tipo].filter((x) => x.id !== id);
      guardar();
    },
    reemplazar(nuevos) {
      datos = nuevos;
      guardar();
    },
  };
})();
