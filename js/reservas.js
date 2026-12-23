/* ============================================================
   SMART-BARBER — Reservas del cliente (js/reservas.js)
   Wizard de 4 pasos + "Mis citas" (reprogramar / cancelar).

   Regla central: el paso 3 solo pinta horarios donde el barbero
   está libre (DB.slotsDisponibles) y DB.crearCita vuelve a
   validar el conflicto al confirmar — dos clientes no pueden
   quedar nunca en el mismo espacio.
   ============================================================ */

document.addEventListener("DOMContentLoaded", async () => {
  const sesion = Auth.requerir("cliente");
  if (!sesion) return;
  await DB.init(); // detecta XAMPP (API) o usa respaldo local
  Auth.pintarNavUsuario();

  /* ---------- Estado del wizard ---------- */
  const estado = {
    paso: 1,
    servicioIds: [], // se pueden combinar servicios compatibles
    barberoId: null, // "any" = cualquiera
    fecha: null,
    hora: null,
    editandoId: null, // si se está reprogramando una cita existente
  };

  const $ = (id) => document.getElementById(id);

  /* ---------- Tabs superiores ---------- */
  const tabNueva = $("tabNueva"), tabMis = $("tabMisCitas");
  function mostrarVista(cual) {
    tabNueva.classList.toggle("active", cual === "nueva");
    tabMis.classList.toggle("active", cual === "mis");
    $("vistaNueva").classList.toggle("hidden", cual !== "nueva");
    $("vistaMisCitas").classList.toggle("hidden", cual !== "mis");
    if (cual === "mis") pintarMisCitas();
  }
  tabNueva.onclick = () => mostrarVista("nueva");
  tabMis.onclick = () => mostrarVista("mis");

  /* ---------- Navegación del wizard ---------- */
  function irAPaso(n) {
    estado.paso = n;
    document.querySelectorAll(".paso").forEach((p) => p.classList.add("hidden"));
    $("paso" + n)?.classList.remove("hidden");
    document.querySelectorAll(".step-item").forEach((s) => {
      const num = Number(s.dataset.paso);
      s.classList.toggle("active", num === n);
      s.classList.toggle("done", num < n);
    });
    $("wizardNav").classList.remove("hidden");
    $("btnAtras").style.visibility = n === 1 ? "hidden" : "visible";
    $("btnSiguiente").textContent = n === 4 ? "✓ Confirmar reserva" : "Siguiente →";
    actualizarBotonSiguiente();
    if (n === 3) { pintarFechas(); pintarSlots(); }
    if (n === 4) pintarResumen();
  }

  function actualizarBotonSiguiente() {
    const ok =
      (estado.paso === 1 && estado.servicioIds.length > 0) ||
      (estado.paso === 2 && !!estado.barberoId) ||
      (estado.paso === 3 && !!estado.fecha && !!estado.hora) ||
      estado.paso === 4;
    $("btnSiguiente").disabled = !ok;
  }

  $("btnAtras").onclick = () => { if (estado.paso > 1) irAPaso(estado.paso - 1); };
  $("btnSiguiente").onclick = () => {
    if (estado.paso < 4) return irAPaso(estado.paso + 1);
    confirmarReserva();
  };

  /* ---------- Paso 1: servicios (selección múltiple compatible) ---------- */
  function pintarServicios() {
    const seleccion = estado.servicioIds;
    $("gridServicios").innerHTML = DB.serviciosActivos().map((s) => `
      <button class="option-card ${seleccion.includes(String(s.id)) ? "selected" : ""}" data-id="${s.id}" type="button">
        <h4>${seleccion.includes(String(s.id)) ? "✓ " : ""}${UI.esc(s.nombre)}</h4>
        <p class="sub">${UI.esc(s.descripcion || "")}</p>
        <div class="meta"><span class="sub">🕐 ${s.duracion} min</span><span class="price">${DB.colones(s.precio)}</span></div>
      </button>`).join("");

    // Resumen de la combinación elegida
    const resumen = seleccion.length
      ? `Seleccionados: <b>${UI.esc(DB.nombresServicios(seleccion))}</b> · ${DB.duracionTotal(seleccion)} min · ${DB.colones(DB.precioTotal(seleccion))}`
      : "Podés combinar servicios compatibles en una misma cita (ej: corte + cejas).";
    $("resumenServicios").innerHTML = resumen;

    $("gridServicios").querySelectorAll(".option-card").forEach((b) => {
      b.onclick = () => {
        const id = b.dataset.id;
        if (seleccion.includes(id)) {
          estado.servicioIds = seleccion.filter((x) => x !== id); // deseleccionar
        } else {
          const choque = DB.conflictoDeServicios([...seleccion, id]);
          if (choque) {
            UI.toast(`"${choque.a}" y "${choque.b}" no se pueden combinar en la misma cita.`, "error", "Combinación no válida");
            return;
          }
          estado.servicioIds = [...seleccion, id];
        }
        estado.hora = null; // la duración total cambia los horarios válidos
        pintarServicios();
        actualizarBotonSiguiente();
      };
    });
  }

  /* ---------- Paso 2: barberos ---------- */
  function pintarBarberos() {
    const opciones = [
      { id: "any", nombre: "Cualquier barbero", especialidad: "El primero disponible en el horario que elijás" },
      ...DB.barberosActivos(),
    ];
    $("gridBarberos").innerHTML = opciones.map((b) => `
      <button class="option-card ${estado.barberoId === String(b.id) ? "selected" : ""}" data-id="${b.id}" type="button">
        <h4>${b.id === "any" ? "✨ " : "💈 "}${UI.esc(b.nombre)}</h4>
        <p class="sub">${UI.esc(b.especialidad || "")}</p>
      </button>`).join("");
    $("gridBarberos").querySelectorAll(".option-card").forEach((btn) => {
      btn.onclick = () => {
        estado.barberoId = btn.dataset.id;
        estado.hora = null;
        pintarBarberos();
        actualizarBotonSiguiente();
      };
    });
  }

  /* ---------- Paso 3: fechas y horas ---------- */
  function proximosDias(n = 14) {
    const dias = [];
    const d = new Date();
    for (let i = 0; i < n; i++) {
      dias.push({
        iso: DB.fechaISO(d),
        dow: DB.DIAS[d.getDay()].slice(0, 3),
        day: d.getDate(),
        mon: DB.MESES[d.getMonth()],
        laboral: DB.esDiaLaboral(DB.fechaISO(d)),
      });
      d.setDate(d.getDate() + 1);
    }
    return dias;
  }

  function pintarFechas() {
    const dias = proximosDias();
    if (!estado.fecha || !dias.some((d) => d.iso === estado.fecha && d.laboral)) {
      estado.fecha = (dias.find((d) => d.laboral) || dias[0]).iso;
    }
    $("stripFechas").innerHTML = dias.map((d) => `
      <button class="date-chip ${estado.fecha === d.iso ? "selected" : ""}" data-iso="${d.iso}" ${d.laboral ? "" : "disabled title='Cerrado'"} type="button">
        <span class="dow">${d.dow}</span><span class="day">${d.day}</span><span class="mon">${d.mon}</span>
      </button>`).join("");
    $("stripFechas").querySelectorAll(".date-chip:not(:disabled)").forEach((c) => {
      c.onclick = () => {
        estado.fecha = c.dataset.iso;
        estado.hora = null;
        pintarFechas();
        pintarSlots();
        actualizarBotonSiguiente();
      };
    });
  }

  function pintarSlots() {
    // Al reprogramar se ignora la propia cita para no bloquear su horario.
    const slots = DB.slotsDisponibles(estado.fecha, estado.servicioIds, estado.barberoId, estado.editandoId);
    if (!slots.length) {
      $("gridSlots").innerHTML = `<p class="muted" style="grid-column:1/-1">No hay horarios disponibles para ese día. Probá con otra fecha.</p>`;
      return;
    }
    $("gridSlots").innerHTML = slots.map((s) => `
      <button class="slot ${estado.hora === s.hora ? "selected" : ""}" data-hora="${s.hora}"
        ${s.disponible ? "" : "disabled title='Horario ocupado'"} type="button">${s.hora}</button>`).join("");
    $("gridSlots").querySelectorAll(".slot:not(:disabled)").forEach((b) => {
      b.onclick = () => {
        estado.hora = b.dataset.hora;
        pintarSlots();
        actualizarBotonSiguiente();
      };
    });
  }

  /* ---------- Paso 4: resumen ---------- */
  function pintarResumen() {
    const b = estado.barberoId === "any"
      ? { nombre: "Cualquier barbero disponible" }
      : DB.barberoPorId(estado.barberoId);
    const filasServicios = estado.servicioIds.map((id) => {
      const s = DB.servicioPorId(id);
      return `<div class="row"><span>· ${UI.esc(s.nombre)} (${s.duracion} min)</span><b>${DB.colones(s.precio)}</b></div>`;
    }).join("");
    $("resumenReserva").innerHTML = `
      <div class="row"><span>Cliente</span><b>${UI.esc(sesion.nombre)}</b></div>
      ${filasServicios}
      <div class="row"><span>Barbero</span><b>${UI.esc(b.nombre)}</b></div>
      <div class="row"><span>Fecha</span><b>${DB.fechaBonita(estado.fecha)}</b></div>
      <div class="row"><span>Hora</span><b>${estado.hora} (${DB.duracionTotal(estado.servicioIds)} min en total)</b></div>
      <div class="row total"><span>Total a pagar en el local</span><b>${DB.colones(DB.precioTotal(estado.servicioIds))}</b></div>`;
  }

  /* ---------- Confirmación ---------- */
  async function confirmarReserva() {
    try {
      const cita = await DB.crearCita({
        clienteId: sesion.userId,
        servicioIds: estado.servicioIds,
        barberoId: estado.barberoId,
        fecha: estado.fecha,
        hora: estado.hora,
        editandoId: estado.editandoId,
      });
      const nombres = DB.nombresServicios(cita.servicioIds);
      const b = DB.barberoPorId(cita.barberoId) || { nombre: "—" };
      $("textoExito").innerHTML =
        `${UI.esc(nombres)} con <b>${UI.esc(b.nombre)}</b><br>${DB.fechaBonita(cita.fecha)} · ${cita.hora}`;
      document.querySelectorAll(".paso").forEach((p) => p.classList.add("hidden"));
      $("pasoExito").classList.remove("hidden");
      $("wizardNav").classList.add("hidden");
      UI.notificar("Correo/SMS", sesion.email,
        `Tu cita de ${nombres} quedó reservada para el ${DB.fechaBonita(cita.fecha)} a las ${cita.hora}. Te recordaremos 24 h antes.`);
      estado.editandoId = null;
    } catch (err) {
      UI.toast(err.message, "error", "No se pudo reservar");
      irAPaso(3); // el horario se ocupó: recargar slots
    }
  }

  function reiniciarWizard() {
    estado.servicioIds = []; estado.barberoId = null;
    estado.fecha = null; estado.hora = null; estado.editandoId = null;
    $("tituloWizard").textContent = "Reservá tu cita";
    $("subtituloWizard").textContent = "Cuatro pasos y listo. Solo se muestran horarios realmente disponibles.";
    pintarServicios(); pintarBarberos();
    irAPaso(1);
  }

  $("btnOtraReserva").onclick = () => { reiniciarWizard(); mostrarVista("nueva"); };
  $("btnVerMisCitas").onclick = () => mostrarVista("mis");

  /* ---------- Mis citas ---------- */
  function tarjetaCita(c, esProxima) {
    const b = DB.barberoPorId(c.barberoId) || { nombre: "—" };
    const [, m, d] = c.fecha.split("-").map(Number);
    const activa = ["pendiente", "confirmada"].includes(c.estado);
    return `
      <div class="cita-card">
        <div class="flex">
          <div class="fecha-box"><b>${d}</b><span>${DB.MESES[m - 1]}</span></div>
          <div>
            <b>${UI.esc(DB.nombresServicios(c.servicioIds))}</b> · ${DB.colones(DB.precioTotal(c.servicioIds))}<br>
            <span class="muted small">🕐 ${c.hora} · 💈 ${UI.esc(b.nombre)}</span>
          </div>
        </div>
        <div class="flex">
          ${UI.badgeEstado(c.estado)}
          ${esProxima && activa ? `
            <button class="btn btn-outline btn-sm" data-repro="${c.id}" type="button">Reprogramar</button>
            <button class="btn btn-danger btn-sm" data-cancelar="${c.id}" type="button">Cancelar</button>` : ""}
        </div>
      </div>`;
  }

  function pintarMisCitas() {
    const hoy = DB.fechaISO();
    const todas = DB.citasDeCliente(sesion.userId);
    const proximas = todas
      .filter((c) => ["pendiente", "confirmada"].includes(c.estado) && c.fecha >= hoy)
      .sort((a, b2) => (a.fecha + a.hora).localeCompare(b2.fecha + b2.hora));
    const historial = todas.filter((c) => !proximas.includes(c));

    $("listaProximas").innerHTML = proximas.length
      ? proximas.map((c) => tarjetaCita(c, true)).join("")
      : `<p class="muted">No tenés citas próximas. ¡Reservá una!</p>`;
    $("listaHistorial").innerHTML = historial.length
      ? historial.slice(0, 12).map((c) => tarjetaCita(c, false)).join("")
      : `<p class="muted">Todavía no hay historial.</p>`;

    document.querySelectorAll("[data-cancelar]").forEach((btn) => {
      btn.onclick = async () => {
        const ok = await UI.confirmar(
          "El espacio quedará libre para otros clientes. ¿Seguro que querés cancelar esta cita?",
          { titulo: "Cancelar cita", textoOk: "Sí, cancelar", peligro: true });
        if (!ok) return;
        await DB.cambiarEstadoCita(btn.dataset.cancelar, "cancelada");
        UI.notificar("Correo", sesion.email, "Tu cita fue cancelada y el horario quedó liberado.");
        pintarMisCitas();
      };
    });

    document.querySelectorAll("[data-repro]").forEach((btn) => {
      btn.onclick = () => {
        const c = DB.citaPorId(btn.dataset.repro);
        if (!c) return;
        estado.editandoId = c.id;
        // Los ids se comparan como texto contra los data-* del DOM:
        // sin convertirlos, al reprogramar no quedaba nada marcado.
        estado.servicioIds = c.servicioIds.map(String);
        estado.barberoId = String(c.barberoId);
        estado.fecha = null; estado.hora = null;
        $("tituloWizard").textContent = "Reprogramar cita";
        $("subtituloWizard").textContent = "Elegí la nueva fecha y hora. Tu horario anterior quedará liberado.";
        pintarServicios(); pintarBarberos();
        mostrarVista("nueva");
        irAPaso(3);
      };
    });
  }

  /* ---------- Arranque ---------- */
  pintarServicios();
  pintarBarberos();

  // ¿Vino desde la página de inicio con un servicio preseleccionado?
  const pre = new URLSearchParams(location.search).get("servicio");
  if (pre && DB.servicioPorId(pre)) {
    estado.servicioIds = [pre];
    pintarServicios();
  }
  irAPaso(1);
});
