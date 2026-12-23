<?php
/* Inicio de sesión: valida credenciales contra la tabla usuarios.
   Las contraseñas están cifradas con password_hash (bcrypt). */
require __DIR__ . "/config.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") responder(["error" => "Método no permitido"], 405);

$b = cuerpo();
$email = trim($b["email"] ?? "");
$password = $b["password"] ?? "";
if ($email === "" || $password === "") responder(["error" => "Completá el correo y la contraseña."], 400);

$cn = db();
$st = $cn->prepare("SELECT id, nombre, email, telefono, password_hash, rol FROM usuarios WHERE email = ?");
$st->bind_param("s", $email);
$st->execute();
$u = $st->get_result()->fetch_assoc();

if (!$u || !password_verify($password, $u["password_hash"])) {
    responder(["error" => "Correo o contraseña incorrectos."], 401);
}

unset($u["password_hash"]);
responder(["usuario" => $u]);
