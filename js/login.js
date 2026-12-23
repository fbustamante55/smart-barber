/* ============================================================
   SMART-BARBER — Login y registro (js/login.js)
   ============================================================ */

document.addEventListener("DOMContentLoaded", async () => {
  await DB.init(); // detecta XAMPP (API) o usa respaldo local
  const params = new URLSearchParams(location.search);
  const redirect = params.get("redirect");

  const tabLogin = document.getElementById("tabLogin");
  const tabRegistro = document.getElementById("tabRegistro");
  const formLogin = document.getElementById("formLogin");
  const formRegistro = document.getElementById("formRegistro");

  function mostrarTab(cual) {
    const esLogin = cual === "login";
    tabLogin.classList.toggle("active", esLogin);
    tabRegistro.classList.toggle("active", !esLogin);
    formLogin.classList.toggle("hidden", !esLogin);
    formRegistro.classList.toggle("hidden", esLogin);
  }
  tabLogin.onclick = () => mostrarTab("login");
  tabRegistro.onclick = () => mostrarTab("registro");
  if (params.get("tab") === "registro") mostrarTab("registro");

  // Si ya hay sesión, saltar directo a su página
  const s = DB.sesion();
  if (s) return irSegunRol(s);

  function irSegunRol(sesion) {
    if (redirect && sesion.rol === "cliente") location.href = decodeURIComponent(redirect);
    else location.href = sesion.rol === "admin" ? "admin.html" : "reservar.html";
  }

  function mostrarError(id, msg) {
    const el = document.getElementById(id);
    el.textContent = msg;
    el.classList.toggle("visible", !!msg);
  }

  /* ---------- Login ---------- */
  formLogin.addEventListener("submit", async (e) => {
    e.preventDefault();
    mostrarError("errorLogin", "");
    const email = document.getElementById("loginEmail").value.trim();
    const pass = document.getElementById("loginPass").value;
    if (!email || !pass) return mostrarError("errorLogin", "Completá el correo y la contraseña.");
    try {
      const sesion = await DB.login(email, pass);
      UI.toast(`Bienvenido, ${sesion.nombre}.`, "ok");
      setTimeout(() => irSegunRol(sesion), 400);
    } catch (err) {
      mostrarError("errorLogin", err.message);
    }
  });

  /* ---------- Registro ---------- */
  formRegistro.addEventListener("submit", async (e) => {
    e.preventDefault();
    mostrarError("errorRegistro", "");
    const nombre = document.getElementById("regNombre").value.trim();
    const email = document.getElementById("regEmail").value.trim();
    const telefono = document.getElementById("regTel").value.trim();
    const pass = document.getElementById("regPass").value;
    const pass2 = document.getElementById("regPass2").value;

    if (!nombre || !email || !telefono || !pass)
      return mostrarError("errorRegistro", "Todos los campos son obligatorios.");
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email))
      return mostrarError("errorRegistro", "El correo no tiene un formato válido.");
    if (pass.length < 6)
      return mostrarError("errorRegistro", "La contraseña debe tener al menos 6 caracteres.");
    if (pass !== pass2)
      return mostrarError("errorRegistro", "Las contraseñas no coinciden.");

    try {
      await DB.registrarUsuario({ nombre, email, telefono, password: pass });
      const sesion = await DB.login(email, pass);
      UI.notificar("Correo", email, "Tu cuenta en Smart-Barber fue creada con éxito. ¡Bienvenido!");
      setTimeout(() => irSegunRol(sesion), 600);
    } catch (err) {
      mostrarError("errorRegistro", err.message);
    }
  });
});
