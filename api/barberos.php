<?php
/* CRUD de barberos/personal (POST crea/actualiza, DELETE elimina). */
require __DIR__ . "/config.php";
$cn = db();
$metodo = $_SERVER["REQUEST_METHOD"];

if ($metodo === "GET") responder(["barberos" => tabla_barberos($cn)]);

if ($metodo === "DELETE") {
    $id = (int)($_GET["id"] ?? 0);
    if (!$id) responder(["error" => "Falta el id."], 400);
    try {
        $cn->query("DELETE FROM barberos WHERE id = $id");
    } catch (mysqli_sql_exception $e) {
        responder(["error" => "No se puede eliminar: este barbero tiene citas asociadas. Desactivalo en su lugar."], 409);
    }
    responder(["barberos" => tabla_barberos($cn)]);
}

if ($metodo !== "POST") responder(["error" => "Método no permitido"], 405);

$b = cuerpo();
$nombre = trim((string)($b["nombre"] ?? ""));
$especialidad = trim((string)($b["especialidad"] ?? ""));
$activo = !empty($b["activo"]) ? 1 : 0;
$id = (int)($b["id"] ?? 0);

if ($nombre === "") responder(["error" => "El nombre es obligatorio."], 400);
// Largos máximos de las columnas: evita el error 500 "Data too long".
if (mb_strlen($nombre) > 120) responder(["error" => "El nombre es demasiado largo (máximo 120 caracteres)."], 400);
if (mb_strlen($especialidad) > 160) responder(["error" => "La especialidad es demasiado larga (máximo 160 caracteres)."], 400);

if ($id) {
    $st = $cn->prepare("UPDATE barberos SET nombre=?, especialidad=?, activo=? WHERE id=?");
    $st->bind_param("ssii", $nombre, $especialidad, $activo, $id);
} else {
    $st = $cn->prepare("INSERT INTO barberos (nombre, especialidad, activo) VALUES (?, ?, ?)");
    $st->bind_param("ssi", $nombre, $especialidad, $activo);
}
$st->execute();
responder(["barberos" => tabla_barberos($cn)]);
