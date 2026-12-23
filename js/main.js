/* ============================================================
   SMART-BARBER — Página de inicio (js/main.js)
   ============================================================ */

document.addEventListener("DOMContentLoaded", async () => {
  await DB.init(); // detecta XAMPP (API) o usa respaldo local
  Auth.pintarNavUsuario();

  const navToggle = document.getElementById("navToggle");
  const navLinks = document.getElementById("navLinks");
  if (navToggle && navLinks) {
    navToggle.onclick = () => navLinks.classList.toggle("open");
  }

  /* ---------- Estadísticas del hero ---------- */
  const servicios = DB.serviciosActivos();
  document.getElementById("statServicios").textContent = servicios.length;
  document.getElementById("statBarberos").textContent = DB.barberosActivos().length;

  /* ---------- Listado de servicios ---------- */
  document.getElementById("listaServicios").innerHTML = servicios.map((s) => `
    <a class="service-row" href="reservar.html?servicio=${s.id}">
      <div class="service-info">
        <h3>${UI.esc(s.nombre)}</h3>
        <p>${UI.esc(s.descripcion || "")}</p>
      </div>
      <div class="service-meta">
        <span class="duration">🕐 ${s.duracion} min</span>
        <span class="price">${DB.colones(s.precio)}</span>
      </div>
    </a>`).join("");

  /* ---------- Horario de atención ---------- */
  const cfg = DB.config();
  const abiertos = [...(cfg.diasLaborales || [])].sort((a, b) => a - b);
  const cap = (txt) => txt[0].toUpperCase() + txt.slice(1);
  const textoDias = abiertos.map((d) => cap(DB.DIAS[d]).slice(0, 3)).join(", ");
  document.getElementById("textoHorario").textContent =
    `${textoDias} · ${cfg.apertura} a ${cfg.cierre}`;

  const cerrados = DB.DIAS.filter((_, i) => !abiertos.includes(i));
  document.getElementById("textoCerrado").textContent = cerrados.length
    ? `Cerrado: ${cerrados.map(cap).join(", ")}`
    : "Abierto todos los días.";
});
