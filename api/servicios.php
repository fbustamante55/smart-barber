<?php
/* CRUD de servicios (POST crea/actualiza, DELETE elimina). */
require __DIR__ . "/config.php";
$cn = db();
$metodo = $_SERVER["REQUEST_METHOD"];

if ($metodo === "GET") responder(["servicios" => tabla_servicios($cn)]);

if ($metodo === "DELETE") {
    $id = (int)($_GET["id"] ?? 0);
    if (!$id) responder(["error" => "Falta el id."], 400);
    try {
        $cn->query("DELETE FROM servicios WHERE id = $id");
    } catch (mysqli_sql_exception $e) {
        responder(["error" => "No se puede eliminar: este servicio tiene citas asociadas. Desactivalo en su lugar."], 409);
    }
    responder(["servicios" => tabla_servicios($cn)]);
}

if ($metodo !== "POST") responder(["error" => "Método no permitido"], 405);

$b = cuerpo();
$nombre = trim((string)($b["nombre"] ?? ""));
$descripcion = trim((string)($b["descripcion"] ?? ""));
$precio = (int)($b["precio"] ?? 0);
$duracion = (int)($b["duracion"] ?? 30);
$activo = !empty($b["activo"]) ? 1 : 0;
// Sólo se aceptan cadenas dentro de "grupos": con array_values sobre
// un valor que no sea arreglo, PHP 8 lanzaba un error fatal.
$listaGrupos = is_array($b["grupos"] ?? null) ? array_filter($b["grupos"], "is_string") : [];
$grupos = json_encode(array_values($listaGrupos), JSON_UNESCAPED_UNICODE);
$id = (int)($b["id"] ?? 0);

if ($nombre === "" || $precio < 0 || $duracion <= 0) responder(["error" => "Datos del servicio inválidos."], 400);
if ($duracion > 480) responder(["error" => "La duración no puede superar las 8 horas."], 400);
if (mb_strlen($nombre) > 120) responder(["error" => "El nombre del servicio es demasiado largo (máximo 120 caracteres)."], 400);
if (mb_strlen($descripcion) > 255) responder(["error" => "La descripción es demasiado larga (máximo 255 caracteres)."], 400);
if (mb_strlen($grupos) > 255) responder(["error" => "Demasiados grupos de compatibilidad."], 400);

if ($id) {
    $st = $cn->prepare("UPDATE servicios SET nombre=?, descripcion=?, precio=?, duracion=?, activo=?, grupos=? WHERE id=?");
    $st->bind_param("ssiiisi", $nombre, $descripcion, $precio, $duracion, $activo, $grupos, $id);
} else {
    $st = $cn->prepare("INSERT INTO servicios (nombre, descripcion, precio, duracion, activo, grupos) VALUES (?, ?, ?, ?, ?, ?)");
    $st->bind_param("ssiiis", $nombre, $descripcion, $precio, $duracion, $activo, $grupos);
}
$st->execute();
responder(["servicios" => tabla_servicios($cn)]);
