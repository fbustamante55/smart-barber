<?php
/* Registro de clientes nuevos. */
require __DIR__ . "/config.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") responder(["error" => "Método no permitido"], 405);

$b = cuerpo();
$nombre = trim((string)($b["nombre"] ?? ""));
$email = trim((string)($b["email"] ?? ""));
$telefono = trim((string)($b["telefono"] ?? ""));
$password = (string)($b["password"] ?? "");

if ($nombre === "" || $email === "" || $telefono === "" || strlen($password) < 6) {
    responder(["error" => "Datos incompletos (la contraseña necesita al menos 6 caracteres)."], 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responder(["error" => "El correo no tiene un formato válido."], 400);
}
/* Largos máximos según las columnas de la tabla usuarios: sin esta
   validación MySQL lanza "Data too long" y el usuario recibía un
   error 500 en vez de un mensaje entendible. */
if (mb_strlen($nombre) > 120)   responder(["error" => "El nombre es demasiado largo (máximo 120 caracteres)."], 400);
if (mb_strlen($email) > 160)    responder(["error" => "El correo es demasiado largo (máximo 160 caracteres)."], 400);
if (mb_strlen($telefono) > 30)  responder(["error" => "El teléfono es demasiado largo (máximo 30 caracteres)."], 400);

$cn = db();
$st = $cn->prepare("SELECT id FROM usuarios WHERE email = ?");
$st->bind_param("s", $email);
$st->execute();
if ($st->get_result()->fetch_assoc()) responder(["error" => "Ya existe una cuenta con ese correo."], 409);

$hash = password_hash($password, PASSWORD_DEFAULT);
$st = $cn->prepare("INSERT INTO usuarios (nombre, email, telefono, password_hash, rol) VALUES (?, ?, ?, ?, 'cliente')");
$st->bind_param("ssss", $nombre, $email, $telefono, $hash);
try {
    $st->execute();
} catch (mysqli_sql_exception $e) {
    // 1062 = clave duplicada: dos registros simultáneos con el mismo
    // correo pasan la comprobación de arriba y chocan contra el UNIQUE.
    if ($e->getCode() === 1062) responder(["error" => "Ya existe una cuenta con ese correo."], 409);
    error_log("Smart-Barber / registro.php: " . $e->getMessage());
    responder(["error" => "No se pudo crear la cuenta. Intentá de nuevo."], 500);
}

responder(["usuario" => [
    "id" => $cn->insert_id, "nombre" => $nombre, "email" => $email,
    "telefono" => $telefono, "rol" => "cliente",
]]);
