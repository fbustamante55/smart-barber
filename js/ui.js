/* ============================================================
   SMART-BARBER — Utilidades de interfaz (js/ui.js)
   Toasts, modales y confirmaciones reutilizables.
   ============================================================ */

const UI = (() => {
  /* ---------- Toasts (notificaciones flotantes) ---------- */
  function contenedorToasts() {
    let c = document.querySelector(".toast-container");
    if (!c) {
      c = document.createElement("div");
      c.className = "toast-container";
      document.body.appendChild(c);
    }
    return c;
  }

  function toast(mensaje, tipo = "ok", titulo = "") {
    const t = document.createElement("div");
    t.className = `toast toast-${tipo}`;
    t.innerHTML = (titulo ? `<b>${titulo}</b>` : "") + mensaje;
    contenedorToasts().appendChild(t);
    setTimeout(() => { t.classList.add("out"); setTimeout(() => t.remove(), 350); }, 4200);
  }

  /* Simula el envío de correo/SMS del Módulo de Notificaciones.
     En el Avance 2 esto lo hará el servidor (PHPMailer / API SMS). */
  function notificar(canal, destinatario, mensaje) {
    toast(mensaje, "info", `📨 ${canal} enviado a ${destinatario}`);
  }

  /* ---------- Modal genérico ---------- */
  function modal(html, { onOpen } = {}) {
    cerrarModal();
    const overlay = document.createElement("div");
    overlay.className = "modal-overlay";
    overlay.innerHTML = `<div class="modal">${html}</div>`;
    overlay.addEventListener("click", (e) => { if (e.target === overlay) cerrarModal(); });
    document.body.appendChild(overlay);
    if (onOpen) onOpen(overlay);
    return overlay;
  }

  function cerrarModal() {
    document.querySelectorAll(".modal-overlay").forEach((m) => m.remove());
  }

  /* ---------- Confirmación (reemplaza window.confirm) ---------- */
  function confirmar(mensaje, { titulo = "Confirmar acción", textoOk = "Sí, continuar", peligro = false } = {}) {
    return new Promise((resolve) => {
      const overlay = modal(`
        <h3>${titulo}</h3>
        <p class="muted">${mensaje}</p>
        <div class="modal-actions">
          <button class="btn btn-ghost" data-x="no">Cancelar</button>
          <button class="btn ${peligro ? "btn-danger" : "btn-gold"}" data-x="si">${textoOk}</button>
        </div>`);
      overlay.querySelector('[data-x="no"]').onclick = () => { cerrarModal(); resolve(false); };
      overlay.querySelector('[data-x="si"]').onclick = () => { cerrarModal(); resolve(true); };
    });
  }

  /* ---------- Badge de estado de cita ---------- */
  const NOMBRE_ESTADO = {
    pendiente: "Pendiente",
    confirmada: "Confirmada",
    completada: "Completada",
    cancelada: "Cancelada",
    "no-show": "No asistió",
  };
  const badgeEstado = (estado) =>
    `<span class="badge badge-${estado === "no-show" ? "noshow" : estado}">${NOMBRE_ESTADO[estado] || estado}</span>`;

  const iniciales = (nombre = "") =>
    nombre.split(" ").slice(0, 2).map((p) => p[0] || "").join("").toUpperCase();

  const esc = (s = "") => String(s)
    .replaceAll("&", "&amp;").replaceAll("<", "&lt;").replaceAll(">", "&gt;").replaceAll('"', "&quot;");

  return { toast, notificar, modal, cerrarModal, confirmar, badgeEstado, NOMBRE_ESTADO, iniciales, esc };
})();
