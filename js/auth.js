/* ============================================================
   SMART-BARBER — Sesión y control de acceso (js/auth.js)
   ============================================================ */

const Auth = (() => {
  const CLAVE_SESION = "smartbarber_sesion";

  function sesion() {
    try {
      return JSON.parse(localStorage.getItem(CLAVE_SESION));
    } catch {
      return null;
    }
  }

  /* Guarda solo lo que la interfaz necesita (nunca la contraseña). */
  function guardarSesion(usuario) {
    const s = { userId: usuario.id, nombre: usuario.nombre, email: usuario.email, rol: usuario.rol };
    localStorage.setItem(CLAVE_SESION, JSON.stringify(s));
    return s;
  }

  function salir() {
    localStorage.removeItem(CLAVE_SESION);
    location.href = "index.html";
  }

  /* Exige sesión (y opcionalmente un rol). Si no corresponde, redirige
     y devuelve null: la página que llama debe cortar su ejecución. */
  function requerir(rolRequerido) {
    const s = sesion();
    if (!s) {
      const destino = location.pathname.split("/").pop() + location.search;
      location.href = "login.html?redirect=" + encodeURIComponent(destino);
      return null;
    }
    if (rolRequerido && s.rol !== rolRequerido) {
      location.href = s.rol === "admin" ? "admin.html" : "reservar.html";
      return null;
    }
    return s;
  }

  function pintarNavUsuario() {
    const cont = document.getElementById("navUser");
    if (!cont) return;
    const s = sesion();
    if (!s) {
      cont.innerHTML = `<a class="btn btn-outline btn-sm" href="login.html">Ingresar</a>`;
      return;
    }
    cont.innerHTML = `
      <a class="btn btn-ghost btn-sm" href="${s.rol === "admin" ? "admin.html" : "reservar.html"}">
        ${s.rol === "admin" ? "Panel" : "Mis citas"}
      </a>
      <div class="avatar" title="${s.nombre}">${UI.iniciales(s.nombre)}</div>
      <button class="btn btn-ghost btn-sm" id="btnSalirNav" type="button">Salir</button>`;
    const btn = document.getElementById("btnSalirNav");
    if (btn) btn.onclick = salir;
  }

  return { sesion, guardarSesion, salir, requerir, pintarNavUsuario };
})();
