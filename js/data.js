/* ============================================================
   SMART-BARBER — Capa de datos (js/data.js)
   ------------------------------------------------------------
   Expone el objeto DB, usado por todo el front end.

   Modo API: si api/ping.php responde, todas las operaciones
   pasan por api/*.php (MySQL vía XAMPP).
   Modo local: si no hay servidor disponible, se simula la misma
   lógica de negocio (reglas anti doble-reserva, horarios,
   combinaciones de servicios) en memoria y se persiste en
   localStorage, con los mismos datos de demostración que
   api/instalar.php.
   ============================================================ */

const DB = (() => {
  const API_BASE = "../api/";
  const CLAVE_LOCAL = "smartbarber_local_v1";

  let _modo = "local";
  let _cache = { usuarios: [], servicios: [], barberos: [], citas: [], config: {} };

  /* ---------- Helpers de tiempo (evitan bugs de zona horaria:
     nunca se usa new Date(iso) directo con un string) ---------- */
  function fechaISO(d = new Date()) {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, "0");
    const dia = String(d.getDate()).padStart(2, "0");
    return `${y}-${m}-${dia}`;
  }
  function partesFecha(iso) {
    const [y, m, d] = iso.split("-").map(Number);
    return { y, m, d };
  }
  function diaSemana(iso) {
    const { y, m, d } = partesFecha(iso);
    return new Date(y, m - 1, d).getDay();
  }
  function fechaBonita(iso) {
    const { y, m, d } = partesFecha(iso);
    const dow = new Date(y, m - 1, d).getDay();
    const dowTxt = DIAS[dow].slice(0, 3);
    return `${dowTxt[0].toUpperCase()}${dowTxt.slice(1)} ${d} ${MESES[m - 1]} ${y}`;
  }
  function aMin(hhmm) {
    const [h, m] = hhmm.split(":").map(Number);
    return h * 60 + m;
  }
  function minAHora(min) {
    const h = String(Math.floor(min / 60)).padStart(2, "0");
    const m = String(min % 60).padStart(2, "0");
    return `${h}:${m}`;
  }
  function seSolapan(iniA, durA, iniB, durB) {
    return iniA < iniB + durB && iniB < iniA + durA;
  }

  const DIAS = ["domingo", "lunes", "martes", "miércoles", "jueves", "viernes", "sábado"];
  const MESES = ["ene", "feb", "mar", "abr", "may", "jun", "jul", "ago", "sep", "oct", "nov", "dic"];

  function colones(n) {
    return "₡" + Math.round(n || 0).toLocaleString("es-CR");
  }

  /* ---------- Comunicación con la API ---------- */
  async function llamarApi(ruta, opciones = {}) {
    const resp = await fetch(API_BASE + ruta, {
      headers: { "Content-Type": "application/json" },
      ...opciones,
    });
    let datos = {};
    try { datos = await resp.json(); } catch { /* respuesta vacía */ }
    if (!resp.ok) throw new Error(datos.error || "No se pudo completar la operación.");
    return datos;
  }

  async function detectarApi() {
    try {
      const ctrl = new AbortController();
      const t = setTimeout(() => ctrl.abort(), 1200);
      const resp = await fetch(API_BASE + "ping.php", { signal: ctrl.signal });
      clearTimeout(t);
      if (!resp.ok) return false;
      const datos = await resp.json();
      return !!datos.ok;
    } catch {
      return false;
    }
  }

  /* ---------- Datos de demostración (modo local) ---------- */
  function datosSemilla() {
    const usuarios = [
      { id: 1, nombre: "Administrador", email: "admin@smartbarber.cr", telefono: "8888-0000", rol: "admin", _password: "admin123" },
      { id: 2, nombre: "Cliente Demo", email: "cliente@demo.com", telefono: "8811-2233", rol: "cliente", _password: "cliente123" },
      { id: 3, nombre: "María Fernández", email: "maria@correo.com", telefono: "8700-1122", rol: "cliente", _password: "cliente123" },
      { id: 4, nombre: "Diego Solano", email: "diego@correo.com", telefono: "8600-3344", rol: "cliente", _password: "cliente123" },
      { id: 5, nombre: "Laura Jiménez", email: "laura@correo.com", telefono: "8500-5566", rol: "cliente", _password: "cliente123" },
      { id: 6, nombre: "Kevin Rodríguez", email: "kevin@correo.com", telefono: "8400-7788", rol: "cliente", _password: "cliente123" },
    ];
    const servicios = [
      { id: 1, nombre: "Corte de cabello", descripcion: "Corte clásico o moderno con acabado a máquina y tijera.", precio: 6500, duracion: 45, activo: 1, grupos: ["cabello"] },
      { id: 2, nombre: "Corte + Barba", descripcion: "Combo completo: corte de cabello y perfilado de barba.", precio: 9000, duracion: 60, activo: 1, grupos: ["cabello", "barba"] },
      { id: 3, nombre: "Arreglo de barba", descripcion: "Perfilado, afeitado con toalla caliente y aceites.", precio: 4500, duracion: 30, activo: 1, grupos: ["barba"] },
      { id: 4, nombre: "Cejas", descripcion: "Perfilado y limpieza de cejas con navaja.", precio: 2000, duracion: 15, activo: 1, grupos: ["cejas"] },
      { id: 5, nombre: "Tinte / Color", descripcion: "Aplicación de color o mechas con productos profesionales.", precio: 15000, duracion: 90, activo: 1, grupos: ["color"] },
      { id: 6, nombre: "Limpieza facial", descripcion: "Limpieza profunda, exfoliación y mascarilla.", precio: 8000, duracion: 45, activo: 1, grupos: ["facial"] },
      { id: 7, nombre: "Corte niño", descripcion: "Corte para menores de 12 años.", precio: 5000, duracion: 30, activo: 1, grupos: ["cabello"] },
    ];
    const barberos = [
      { id: 1, nombre: "Carlos Mora", especialidad: "Cortes clásicos y navaja", activo: 1 },
      { id: 2, nombre: "Andrés Vargas", especialidad: "Fades y diseño freestyle", activo: 1 },
      { id: 3, nombre: "José Ramírez", especialidad: "Barba y colorimetría", activo: 1 },
    ];
    const config = {
      nombreNegocio: "Smart-Barber Studio",
      apertura: "10:00",
      cierre: "20:00",
      intervalo: 30,
      diasLaborales: [1, 2, 3, 4, 5, 6],
      bloqueos: [],
    };

    const citas = [];
    let nextId = 1;
    const servIdx = [1, 2, 3, 1, 2, 4, 6, 1, 5, 7];
    const horas = ["10:00", "11:00", "12:00", "13:30", "15:00", "16:00", "17:30", "19:00"];
    const push = (clienteId, barberoId, fecha, hora, estado, ids) => {
      citas.push({
        id: nextId++, clienteId, barberoId, fecha, hora, estado,
        creadaEn: `${fecha} 09:00:00`, servicioIds: ids.map(String),
      });
    };
    for (let atras = 14; atras >= 1; atras--) {
      const d = new Date();
      d.setDate(d.getDate() - atras);
      if (d.getDay() === 0) continue; // domingo cerrado
      const fecha = fechaISO(d);
      const cant = 2 + ((atras * 7) % 3);
      for (let i = 0; i < cant; i++) {
        const r = (atras * 13 + i * 31) % 100;
        const estado = r < 12 ? "no-show" : r < 22 ? "cancelada" : "completada";
        const base = servIdx[(atras * 3 + i) % servIdx.length];
        const ids = (r % 5 === 0 && base !== 4) ? [base, 4] : [base];
        push(2 + ((atras + i) % 5), 1 + (i % 3), fecha, horas[(atras + i * 2) % horas.length], estado, ids);
      }
    }
    const hoy = fechaISO();
    push(3, 1, hoy, "10:00", "completada", [2]);
    push(4, 2, hoy, "11:00", "completada", [1, 4]);
    push(5, 3, hoy, "12:30", "confirmada", [3]);
    push(2, 1, hoy, "15:00", "confirmada", [1]);
    push(6, 3, hoy, "16:30", "pendiente", [5]);
    push(4, 2, hoy, "18:00", "pendiente", [4]);

    return { usuarios, servicios, barberos, citas, config };
  }

  function cargarLocal() {
    const guardado = localStorage.getItem(CLAVE_LOCAL);
    if (guardado) {
      try { _cache = JSON.parse(guardado); return; } catch { /* semilla nueva */ }
    }
    _cache = datosSemilla();
    guardarLocal();
  }
  function guardarLocal() {
    if (_modo === "local") localStorage.setItem(CLAVE_LOCAL, JSON.stringify(_cache));
  }

  /* ---------- Inicialización ---------- */
  async function init() {
    if (await detectarApi()) {
      try {
        _cache = await llamarApi("bootstrap.php");
        _modo = "api";
        return;
      } catch { /* la API respondió mal: usar respaldo local */ }
    }
    _modo = "local";
    cargarLocal();
  }

  /* ---------- Sesión (delega en Auth) ---------- */
  function sesionActual() {
    return Auth.sesion();
  }

  async function login(email, password) {
    if (_modo === "api") {
      const datos = await llamarApi("login.php", {
        method: "POST", body: JSON.stringify({ email, password }),
      });
      return Auth.guardarSesion(datos.usuario);
    }
    const u = _cache.usuarios.find((x) => x.email.toLowerCase() === String(email).toLowerCase());
    if (!u || u._password !== password) throw new Error("Correo o contraseña incorrectos.");
    return Auth.guardarSesion(u);
  }

  async function registrarUsuario({ nombre, email, telefono, password }) {
    if (_modo === "api") {
      const datos = await llamarApi("registro.php", {
        method: "POST", body: JSON.stringify({ nombre, email, telefono, password }),
      });
      return datos.usuario;
    }
    if (!nombre || !email || !telefono || String(password).length < 6) {
      throw new Error("Datos incompletos (la contraseña necesita al menos 6 caracteres).");
    }
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) throw new Error("El correo no tiene un formato válido.");
    if (_cache.usuarios.some((u) => u.email.toLowerCase() === email.toLowerCase())) {
      throw new Error("Ya existe una cuenta con ese correo.");
    }
    const id = Math.max(0, ..._cache.usuarios.map((u) => Number(u.id))) + 1;
    const usuario = { id, nombre, email, telefono, rol: "cliente", _password: password };
    _cache.usuarios.push(usuario);
    guardarLocal();
    return { id, nombre, email, telefono, rol: "cliente" };
  }

  /* ---------- Usuarios ---------- */
  function sinPassword(u) {
    const { _password, ...resto } = u;
    return resto;
  }
  function usuarios() {
    return _cache.usuarios.map(sinPassword);
  }
  function usuarioPorId(id) {
    const u = _cache.usuarios.find((x) => Number(x.id) === Number(id));
    return u ? sinPassword(u) : undefined;
  }

  /* ---------- Servicios ---------- */
  function servicios() { return _cache.servicios; }
  function serviciosActivos() { return _cache.servicios.filter((s) => !!s.activo); }
  function servicioPorId(id) { return _cache.servicios.find((s) => Number(s.id) === Number(id)); }

  async function guardarServicio(s) {
    if (_modo === "api") {
      const datos = await llamarApi("servicios.php", { method: "POST", body: JSON.stringify(s) });
      _cache.servicios = datos.servicios;
      return;
    }
    if (!s.nombre || s.precio < 0 || s.duracion <= 0) throw new Error("Datos del servicio inválidos.");
    if (s.id) {
      const existente = servicioPorId(s.id);
      Object.assign(existente, {
        nombre: s.nombre, descripcion: s.descripcion || "", precio: s.precio,
        duracion: s.duracion, activo: s.activo ? 1 : 0, grupos: s.grupos ?? existente.grupos,
      });
    } else {
      const id = Math.max(0, ..._cache.servicios.map((x) => Number(x.id))) + 1;
      _cache.servicios.push({
        id, nombre: s.nombre, descripcion: s.descripcion || "", precio: s.precio,
        duracion: s.duracion, activo: s.activo ? 1 : 0, grupos: s.grupos || [],
      });
    }
    guardarLocal();
  }

  async function eliminarServicio(id) {
    if (_modo === "api") {
      const datos = await llamarApi(`servicios.php?id=${Number(id)}`, { method: "DELETE" });
      _cache.servicios = datos.servicios;
      return;
    }
    _cache.citas.forEach((c) => { c.servicioIds = c.servicioIds.filter((sid) => Number(sid) !== Number(id)); });
    _cache.servicios = _cache.servicios.filter((s) => Number(s.id) !== Number(id));
    guardarLocal();
  }

  /* ---------- Barberos ---------- */
  function barberos() { return _cache.barberos; }
  function barberosActivos() { return _cache.barberos.filter((b) => !!b.activo); }
  function barberoPorId(id) { return _cache.barberos.find((b) => Number(b.id) === Number(id)); }

  async function guardarBarbero(b) {
    if (_modo === "api") {
      const datos = await llamarApi("barberos.php", { method: "POST", body: JSON.stringify(b) });
      _cache.barberos = datos.barberos;
      return;
    }
    if (!b.nombre) throw new Error("El nombre es obligatorio.");
    if (b.id) {
      Object.assign(barberoPorId(b.id), { nombre: b.nombre, especialidad: b.especialidad || "", activo: b.activo ? 1 : 0 });
    } else {
      const id = Math.max(0, ..._cache.barberos.map((x) => Number(x.id))) + 1;
      _cache.barberos.push({ id, nombre: b.nombre, especialidad: b.especialidad || "", activo: b.activo ? 1 : 0 });
    }
    guardarLocal();
  }

  async function eliminarBarbero(id) {
    if (_modo === "api") {
      const datos = await llamarApi(`barberos.php?id=${Number(id)}`, { method: "DELETE" });
      _cache.barberos = datos.barberos;
      return;
    }
    _cache.barberos = _cache.barberos.filter((b) => Number(b.id) !== Number(id));
    guardarLocal();
  }

  /* ---------- Configuración ----------
     Se copian también los arreglos internos: con un spread simple
     quedaban compartidos con la caché y cualquier .sort() del panel
     de administración la modificaba por detrás. */
  function config() {
    const c = _cache.config || {};
    return {
      ...c,
      diasLaborales: [...(c.diasLaborales || [])],
      bloqueos: [...(c.bloqueos || [])],
    };
  }

  async function guardarConfig(cambios) {
    if (_modo === "api") {
      const datos = await llamarApi("configuracion.php", { method: "POST", body: JSON.stringify(cambios) });
      _cache.config = datos.config;
      return;
    }
    Object.assign(_cache.config, cambios);
    guardarLocal();
  }

  function esDiaLaboral(iso) {
    const cfg = _cache.config;
    return !(cfg.bloqueos || []).includes(iso) && (cfg.diasLaborales || []).includes(diaSemana(iso));
  }

  /* ---------- Servicios combinados ---------- */
  function duracionTotal(ids) {
    return (ids || []).reduce((s, id) => s + (servicioPorId(id)?.duracion || 0), 0);
  }
  function precioTotal(ids) {
    return (ids || []).reduce((s, id) => s + (servicioPorId(id)?.precio || 0), 0);
  }
  function nombresServicios(ids) {
    return (ids || []).map((id) => servicioPorId(id)?.nombre || "—").join(" + ");
  }
  function conflictoDeServicios(ids) {
    const servs = (ids || []).map(servicioPorId).filter(Boolean);
    for (let i = 0; i < servs.length; i++) {
      for (let j = i + 1; j < servs.length; j++) {
        const ga = servs[i].grupos || [], gb = servs[j].grupos || [];
        if (ga.some((g) => gb.includes(g))) return { a: servs[i].nombre, b: servs[j].nombre };
      }
    }
    return null;
  }

  /* ---------- Citas ---------- */
  function citas() { return _cache.citas; }
  function citaPorId(id) { return _cache.citas.find((c) => Number(c.id) === Number(id)); }
  function citasDeCliente(clienteId) {
    return _cache.citas
      .filter((c) => Number(c.clienteId) === Number(clienteId))
      .sort((a, b) => (b.fecha + b.hora).localeCompare(a.fecha + a.hora));
  }
  function citasDeFecha(fecha) {
    return _cache.citas.filter((c) => c.fecha === fecha).sort((a, b) => a.hora.localeCompare(b.hora));
  }

  function citasActivasPor(campo, valor, fecha, ignorarId) {
    return _cache.citas.filter((c) =>
      Number(c[campo]) === Number(valor) && c.fecha === fecha &&
      ["pendiente", "confirmada"].includes(c.estado) &&
      Number(c.id) !== Number(ignorarId || 0));
  }

  function slotsDisponibles(fecha, servicioIds, barberoId, editandoId) {
    if (!fecha || !esDiaLaboral(fecha)) return [];
    const cfg = _cache.config;
    /* Un intervalo de 0 (o negativo) dejaría el for de abajo en un
       bucle infinito y congelaría la pestaña: se cae a 30 minutos. */
    const intervalo = Number(cfg.intervalo) > 0 ? Number(cfg.intervalo) : 30;
    const dur = duracionTotal(servicioIds) || intervalo;
    const apertura = aMin(cfg.apertura), cierre = aMin(cfg.cierre);
    if (!(cierre > apertura)) return [];
    const candidatos = barberoId === "any" ? barberosActivos().map((b) => b.id) : [Number(barberoId)];
    if (!barberoId || !candidatos.length) return [];

    const activas = _cache.citas.filter((c) =>
      c.fecha === fecha && ["pendiente", "confirmada"].includes(c.estado) &&
      Number(c.id) !== Number(editandoId || 0));

    /* Si la fecha es hoy, las horas que ya pasaron no se ofrecen. */
    const ahora = new Date();
    const minAhora = fecha === fechaISO(ahora) ? ahora.getHours() * 60 + ahora.getMinutes() : -1;

    const slots = [];
    for (let t = apertura; t + dur <= cierre; t += intervalo) {
      const libre = t >= minAhora && candidatos.some((bid) => !activas.some((c) =>
        Number(c.barberoId) === Number(bid) &&
        seSolapan(t, dur, aMin(c.hora), duracionTotal(c.servicioIds) || 30)));
      slots.push({ hora: minAHora(t), disponible: libre });
    }
    return slots;
  }

  async function crearCita(payload) {
    if (_modo === "api") {
      const datos = await llamarApi("citas.php", { method: "POST", body: JSON.stringify(payload) });
      _cache.citas = datos.citas;
      return datos.cita;
    }
    return crearCitaLocal(payload);
  }

  function crearCitaLocal({ clienteId, servicioIds, barberoId, fecha, hora, editandoId }) {
    if (!clienteId || !servicioIds?.length || !fecha || !/^\d{2}:\d{2}$/.test(hora || "")) {
      throw new Error("Datos de la reserva incompletos.");
    }
    const servs = servicioIds.map(servicioPorId);
    if (servs.some((s) => !s || !s.activo)) throw new Error("Servicio no válido.");

    const choque = conflictoDeServicios(servicioIds);
    if (choque) throw new Error(`"${choque.a}" y "${choque.b}" no se pueden combinar en la misma cita.`);

    if (fecha < fechaISO()) throw new Error("No se puede reservar en una fecha pasada.");
    if (!esDiaLaboral(fecha)) throw new Error("El negocio no atiende ese día.");

    const cfg = _cache.config;
    const dur = duracionTotal(servicioIds);
    const ini = aMin(hora);
    if (ini < aMin(cfg.apertura) || ini + dur > aMin(cfg.cierre)) {
      throw new Error("Ese horario está fuera del horario de atención.");
    }
    const ahora = new Date();
    if (fecha === fechaISO(ahora) && ini < ahora.getHours() * 60 + ahora.getMinutes()) {
      throw new Error("Ese horario ya pasó. Elegí uno más tarde.");
    }

    const candidatos = barberoId === "any" ? barberosActivos().map((b) => Number(b.id)) : [Number(barberoId)];
    let barberoFinal = null;
    for (const cand of candidatos) {
      const ocupado = citasActivasPor("barberoId", cand, fecha, editandoId)
        .some((c) => seSolapan(ini, dur, aMin(c.hora), duracionTotal(c.servicioIds) || 30));
      if (!ocupado) { barberoFinal = cand; break; }
    }
    if (barberoFinal === null) throw new Error("Ese horario acaba de ser reservado. Por favor elegí otro.");

    const chocaCliente = citasActivasPor("clienteId", clienteId, fecha, editandoId)
      .some((c) => seSolapan(ini, dur, aMin(c.hora), duracionTotal(c.servicioIds) || 30));
    if (chocaCliente) throw new Error("Ya tenés una cita que se cruza con ese horario.");

    let cita;
    if (editandoId) {
      cita = citaPorId(editandoId);
      if (!cita) throw new Error("La cita a modificar ya no existe.");
      Object.assign(cita, { barberoId: barberoFinal, fecha, hora, estado: "pendiente", servicioIds: [...servicioIds] });
    } else {
      const id = Math.max(0, ..._cache.citas.map((c) => Number(c.id))) + 1;
      cita = {
        id, clienteId: Number(clienteId), barberoId: barberoFinal, fecha, hora,
        estado: "pendiente", creadaEn: new Date().toISOString(), servicioIds: [...servicioIds],
      };
      _cache.citas.push(cita);
    }
    guardarLocal();
    return cita;
  }

  async function cambiarEstadoCita(id, estado) {
    if (_modo === "api") {
      const datos = await llamarApi("citas.php", { method: "PUT", body: JSON.stringify({ id, estado }) });
      _cache.citas = datos.citas;
      return;
    }
    const c = citaPorId(id);
    if (c) c.estado = estado;
    guardarLocal();
  }

  return {
    init, sesion: sesionActual, login, registrarUsuario,
    usuarios, usuarioPorId,
    servicios, serviciosActivos, servicioPorId, guardarServicio, eliminarServicio,
    barberos, barberosActivos, barberoPorId, guardarBarbero, eliminarBarbero,
    config, guardarConfig, esDiaLaboral,
    duracionTotal, precioTotal, nombresServicios, conflictoDeServicios,
    citas, citaPorId, citasDeCliente, citasDeFecha, slotsDisponibles, crearCita, cambiarEstadoCita,
    colones, fechaISO, fechaBonita, aMin,
    DIAS, MESES,
  };
})();
