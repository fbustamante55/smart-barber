# 💈 Smart-Barber — Manual de instalación y uso

Sistema de reservas para barbería. Los clientes reservan citas en línea eligiendo
servicio, barbero, fecha y hora; el administrador gestiona la agenda, el catálogo,
el personal, los horarios y los reportes del negocio.

- **Front end:** HTML5, CSS3 y JavaScript (sin frameworks ni librerías externas)
- **Back end:** PHP 8 con MySQLi (consultas preparadas)
- **Base de datos:** MySQL / MariaDB (XAMPP)

---

## Tabla de contenido

1. [Requisitos](#1-requisitos)
2. [Instalación paso a paso](#2-instalación-paso-a-paso)
3. [Cuentas de prueba](#3-cuentas-de-prueba)
4. [Manual de uso — Cliente](#4-manual-de-uso--cliente)
5. [Manual de uso — Administrador](#5-manual-de-uso--administrador)
6. [Modo API y modo local](#6-modo-api-y-modo-local)
7. [Solución de problemas](#7-solución-de-problemas)
8. [Reinstalar o reiniciar los datos](#8-reinstalar-o-reiniciar-los-datos)
9. [Estructura del proyecto](#9-estructura-del-proyecto)
10. [Base de datos](#10-base-de-datos)

---

## 1. Requisitos

| Requisito | Versión mínima | Notas |
|-----------|----------------|-------|
| XAMPP | 8.0 o superior | Incluye Apache, PHP y MySQL |
| PHP | 8.0 | Con la extensión **mysqli** activada |
| MySQL / MariaDB | 5.7 / 10.4 | Se instala con XAMPP |
| Navegador | Chrome, Edge o Firefox actualizado | |

> **Descarga de XAMPP:** https://www.apachefriends.org/es/index.html
> Durante la instalación basta con marcar **Apache**, **MySQL** y **PHP**.

---

## 2. Instalación paso a paso

### Paso 1 — Copiar el proyecto a `htdocs`

Copiá la carpeta completa del proyecto dentro de la carpeta `htdocs` de XAMPP:

```
C:\xampp\htdocs\smartbarber\
```

Debe quedar así:

```
C:\xampp\htdocs\smartbarber\
    ├── index.html
    ├── api\
    ├── css\
    ├── html\
    ├── js\
    └── sql\
```

> **El nombre de la carpeta no importa.** Puede llamarse `smartbarber`,
> `G4_SC502_LN_AVANCEFINAL` o cualquier otro: las rutas internas son relativas.
> Sólo tenés que usar ese mismo nombre en la dirección del navegador.
>
> ⚠️ **Importante:** el proyecto debe estar dentro de `htdocs`. Si lo abrís
> haciendo doble clic al archivo (`file:///C:/...`), Apache no interviene, PHP no
> se ejecuta y el sistema funcionará sin base de datos (ver
> [modo local](#6-modo-api-y-modo-local)).

### Paso 2 — Encender Apache y MySQL

Abrí el **XAMPP Control Panel** y presioná **Start** en los dos módulos:

```
Apache   [ Start ]   → debe quedar en verde
MySQL    [ Start ]   → debe quedar en verde
```

### Paso 3 — Ejecutar el instalador

Abrí en el navegador:

```
http://localhost/smartbarber/api/instalar.php
```

*(reemplazá `smartbarber` por el nombre real de tu carpeta)*

El instalador crea automáticamente:

- La base de datos `smartbarber`
- Las 6 tablas del sistema
- 6 usuarios (1 administrador y 5 clientes)
- 7 servicios y 3 barberos
- La configuración del negocio (lunes a sábado, 10:00 a 20:00)
- ~88 citas de demostración: 3 semanas de historial más la agenda del día

Si todo salió bien verás:

```
✔ Instalación completada
```

y un botón **→ Entrar a Smart-Barber**.

> **Es seguro volver a abrir el instalador.** Cada tabla se llena únicamente si
> está vacía, así que recargar la página no duplica información ni borra los
> cambios que hayas hecho desde el panel de administración.

### Paso 4 — Entrar al sistema

```
http://localhost/smartbarber/
```

---

## 3. Cuentas de prueba

| Rol | Correo | Contraseña | Entra a |
|-----|--------|-----------|---------|
| **Administrador** | `admin@smartbarber.cr` | `admin123` | Panel de administración |
| **Cliente** | `cliente@demo.com` | `cliente123` | Reservas y "Mis citas" |
| Cliente | `maria@correo.com` | `cliente123` | |
| Cliente | `diego@correo.com` | `cliente123` | |
| Cliente | `laura@correo.com` | `cliente123` | |
| Cliente | `kevin@correo.com` | `cliente123` | |

Las contraseñas se guardan cifradas con **bcrypt** (`password_hash` de PHP);
en la base de datos nunca se almacena la contraseña en texto plano.

También podés crear una cuenta nueva desde **Ingresar → Registrarme**.

---

## 4. Manual de uso — Cliente

### 4.1 Registrarse o iniciar sesión

1. En la página de inicio, hacé clic en **Ingresar** (arriba a la derecha).
2. Para una cuenta nueva: pestaña **Registrarme** → nombre, correo, teléfono y
   contraseña (mínimo 6 caracteres).
3. Al entrar, el sistema te lleva directo a la pantalla de reservas.

### 4.2 Reservar una cita (asistente de 4 pasos)

| Paso | Qué hacés |
|------|-----------|
| **1. Servicio** | Elegí uno o varios servicios. Podés **combinar servicios compatibles** (por ejemplo *Corte de cabello + Cejas*). El sistema muestra la duración y el precio total. |
| **2. Barbero** | Elegí un barbero específico o **"Cualquier barbero"**, que asigna al primero disponible en el horario que elijas. |
| **3. Fecha y hora** | Se muestran los próximos 14 días; los días cerrados aparecen deshabilitados. **Sólo se habilitan las horas realmente libres** para la duración total de tu combinación. Si la fecha es hoy, las horas que ya pasaron no se ofrecen. |
| **4. Confirmar** | Revisá el resumen (servicios, barbero, fecha, hora y total a pagar) y confirmá. |

**Combinaciones no permitidas:** dos servicios que compiten por la misma parte del
trabajo no se pueden reservar juntos. Por ejemplo *Corte de cabello* y
*Corte + Barba* comparten el grupo `cabello`, así que el sistema lo bloquea y
avisa con un mensaje. *Corte de cabello* + *Cejas* sí es válido.

### 4.3 Ver, reprogramar o cancelar

En la pestaña **Mis citas**:

- **Próximas** — citas pendientes o confirmadas, con botones para actuar.
- **Historial** — citas completadas, canceladas o marcadas como "No asistió".

| Acción | Qué hace |
|--------|----------|
| **Reprogramar** | Reabre el asistente en el paso 3 para elegir nueva fecha y hora. Tu horario anterior queda liberado y la cita vuelve al estado *Pendiente*. |
| **Cancelar** | Pide confirmación y libera el espacio para otros clientes. |

---

## 5. Manual de uso — Administrador

Entrá con `admin@smartbarber.cr` / `admin123`. El panel tiene 7 secciones en el
menú lateral:

### 📊 Dashboard
Indicadores del día: citas de hoy, ingresos estimados, tasa de no-show de los
últimos 30 días y total de clientes registrados. Debajo, la agenda del día con
teléfono del cliente y botones de acción rápida.

### 📅 Reservas
Listado completo de citas con filtros por **fecha** y por **estado**.
Sobre cada cita podés:

| Botón | Efecto |
|-------|--------|
| ✓ Confirmar | Pasa de *Pendiente* a *Confirmada* y notifica al cliente |
| Completar | Marca la cita como atendida (cuenta para ingresos) |
| No asistió | Registra la ausencia (cuenta para la tasa de no-show) |
| Cancelar | Libera el horario para otros clientes |

### ✂️ Servicios
Crear, editar, activar/desactivar y eliminar servicios (nombre, descripción,
precio en colones y duración en minutos).

> Un servicio con citas asociadas **no se puede eliminar** (lo impide la llave
> foránea). En ese caso usá **Desactivar**: deja de ofrecerse a los clientes
> nuevos pero conserva el historial.

### 💈 Barberos
Alta, edición, activación y baja del personal. Aplica la misma regla: un barbero
con citas no se elimina, se desactiva.

### 🕐 Horarios
- **Hora de apertura y cierre** del negocio.
- **Intervalo** entre horarios ofrecidos (15, 30 o 60 minutos).
- **Días laborales** — marcá los días en que se atiende.
- **Fechas bloqueadas** — feriados o cierres puntuales en los que nadie puede reservar.

Los cambios afectan inmediatamente los horarios que ven los clientes.

### 👥 Clientes
Lista de clientes registrados con cantidad de visitas completadas, última visita
y ausencias. El botón **Ver historial** abre el detalle de sus citas.

### 📈 Reportes
Análisis de los últimos 30 días: citas del período, ingresos por citas
completadas, tasa de no-show, servicios más solicitados, horas pico, ocupación
por día de la semana y una tabla resumen.

---

## 6. Modo API y modo local

El sistema detecta automáticamente si hay servidor disponible:

| Modo | Cuándo se activa | Dónde se guardan los datos |
|------|------------------|---------------------------|
| **API** (recomendado) | Apache + MySQL encendidos y el instalador ejecutado | **MySQL** — compartido entre todos los navegadores y computadoras |
| **Local** (respaldo) | No hay servidor (por ejemplo, abriendo el HTML con doble clic) | `localStorage` del navegador — sólo en esa máquina |

El modo local existe para poder demostrar la interfaz sin XAMPP: reproduce las
mismas reglas de negocio en JavaScript. **Pero los datos no se comparten y se
pierden al limpiar el navegador.** Para la entrega y la evaluación usá siempre el
modo API.

### Cómo verificar en cuál modo estás

Abrí esta dirección en el navegador:

```
http://localhost/smartbarber/api/ping.php
```

| Respuesta | Significado |
|-----------|-------------|
| `{"ok":true,"servicios":7}` | ✅ Modo **API**: estás usando MySQL |
| `{"error":"Base de datos no disponible..."}` | MySQL apagado → encendelo en XAMPP |
| `{"error":"La base existe pero faltan tablas..."}` | Falta ejecutar `api/instalar.php` |
| Se descarga el archivo o ves el código PHP | Apache no está procesando PHP: no abriste el sitio por `http://localhost/` |

---

## 7. Solución de problemas

### El instalador dice "Hubo un problema"

| Mensaje | Causa y solución |
|---------|------------------|
| `No connection could be made...` / `Connection refused` | MySQL está apagado. Encendelo en el XAMPP Control Panel. |
| `Access denied for user 'root'@'localhost'` | Tu MySQL tiene contraseña. Ponela en `PASS` dentro de `api/instalar.php` **y** en `DB_PASS` dentro de `api/config.php`. |
| `La extensión mysqli está desactivada` | Abrí `C:\xampp\php\php.ini`, quitá el `;` de la línea `extension=mysqli`, guardá y reiniciá Apache. |

### Apache no arranca (puerto 80 ocupado)

Suele ser IIS, Skype o algún otro servidor web. Opciones:

1. Cerrá el programa que usa el puerto 80, **o**
2. En XAMPP: **Config → Apache (httpd.conf)**, cambiá `Listen 80` por `Listen 8080`
   y `ServerName localhost:80` por `ServerName localhost:8080`. Después entrá con
   `http://localhost:8080/smartbarber/`.

### MySQL no arranca (puerto 3306 ocupado)

Ya hay otro MySQL instalado como servicio de Windows. Detenelo desde
**Servicios** (`services.msc`) o cambiá el puerto de XAMPP en
**Config → my.ini**.

### Veo el código PHP en vez de la página

Estás abriendo el archivo directamente desde el disco. Cerrá esa pestaña y entrá
por `http://localhost/smartbarber/`.

### La página de inicio muestra servicios pero el panel no guarda cambios

Estás en modo local. Verificá con `api/ping.php` (ver
[sección 6](#6-modo-api-y-modo-local)).

### El dashboard dice "No hay citas para hoy"

- Si hoy es **domingo**, el negocio no atiende y la agenda está vacía a propósito.
- Si probaste primero en modo local y después encendiste XAMPP, puede quedar
  una sesión vieja guardada. Presioná **Salir** y volvé a iniciar sesión.

### Los datos se ven raros o mezclados

Limpiá el almacenamiento del navegador: `F12` → **Application** →
**Local Storage** → borrá las claves `smartbarber_local_v1` y
`smartbarber_sesion`. Recargá la página.

---

## 8. Reinstalar o reiniciar los datos

Para volver al estado de demostración **borrando todo** (usuarios registrados,
citas y configuración):

```
http://localhost/smartbarber/api/instalar.php?reset=1
```

El instalador pide confirmación antes de borrar. También hay un enlace
**"Reinstalar con datos de demostración desde cero"** al final de la página del
instalador.

> ⚠️ Esta acción elimina las tablas y las vuelve a crear. No se puede deshacer.

---

## 9. Estructura del proyecto

```
smartbarber/
├── index.html              Redirección a html/index.html
├── MANUAL.md               Este documento
│
├── api/                    Back end en PHP
│   ├── config.php          Conexión a MySQL + helpers JSON compartidos
│   ├── instalar.php        Instalador: crea la base, las tablas y los datos demo
│   ├── ping.php            Verifica que Apache + MySQL + tablas estén listos
│   ├── bootstrap.php       Carga inicial: devuelve todas las tablas de una vez
│   ├── login.php           Inicio de sesión (verifica el hash bcrypt)
│   ├── registro.php        Registro de clientes nuevos
│   ├── citas.php           Crear, reprogramar, listar y cambiar estado de citas
│   ├── servicios.php       CRUD de servicios
│   ├── barberos.php        CRUD de barberos
│   └── configuracion.php   Horarios, días laborales y fechas bloqueadas
│
├── html/
│   ├── index.html          Página pública de inicio
│   ├── login.html          Ingreso y registro
│   ├── reservar.html       Asistente de reserva + "Mis citas"
│   └── admin.html          Panel de administración
│
├── js/
│   ├── data.js             Capa de datos (objeto DB): modo API y modo local
│   ├── auth.js             Sesión y control de acceso por rol
│   ├── ui.js               Toasts, modales y confirmaciones
│   ├── main.js             Lógica de la página de inicio
│   ├── login.js            Lógica de ingreso y registro
│   ├── reservas.js         Asistente de 4 pasos y gestión de citas del cliente
│   └── admin.js            Las 7 secciones del panel de administración
│
├── css/
│   └── styles.css          Estilos del sistema
│
└── sql/
    └── smartbarber.sql     Esquema documentado (referencia para el informe)
```

---

## 10. Base de datos

Base: **`smartbarber`** — codificación `utf8mb4`, motor **InnoDB**.

| Tabla | Contenido |
|-------|-----------|
| `usuarios` | Clientes y administradores. Contraseña en `password_hash` (bcrypt). Correo único. |
| `servicios` | Catálogo: nombre, descripción, precio (colones), duración (minutos), activo y `grupos`. |
| `barberos` | Personal: nombre, especialidad y estado activo. |
| `citas` | Cita: cliente, barbero, fecha, hora, estado y fecha de creación. |
| `cita_servicios` | Relación N:M — una cita puede incluir varios servicios compatibles. |
| `configuracion` | Pares clave/valor: apertura, cierre, intervalo, días laborales y bloqueos. |

### Estados de una cita

`pendiente` → `confirmada` → `completada`
&nbsp;&nbsp;&nbsp;&nbsp;↘ `cancelada` &nbsp;&nbsp; ↘ `no-show`

### El campo `grupos`

Es un arreglo JSON que define **compatibilidad entre servicios**: dos servicios
que comparten al menos un grupo no pueden reservarse en la misma cita.

| Servicio | Grupos | Se combina con *Cejas* `["cejas"]` |
|----------|--------|-----------------------------------|
| Corte de cabello | `["cabello"]` | ✅ Sí |
| Corte + Barba | `["cabello","barba"]` | ✅ Sí |
| Corte niño | `["cabello"]` | ✅ Sí |

Pero *Corte de cabello* y *Corte + Barba* comparten `cabello` → ❌ no se combinan.

### Regla anti doble-reserva

El espacio que ocupa una cita es `[hora, hora + suma de duraciones)`.
En `api/citas.php` la validación corre **dentro de una transacción** con
`SELECT ... FOR UPDATE` sobre las citas activas del barbero en esa fecha: si dos
clientes intentan tomar el mismo espacio al mismo tiempo, sólo el primero logra
insertar y el segundo recibe un mensaje pidiéndole elegir otro horario.

La misma validación se aplica al cliente: no puede tener dos citas que se crucen.

Además, la API rechaza reservas en fechas pasadas y, si la cita es para hoy,
en horas que ya transcurrieron. Todas estas reglas se validan **también en el
servidor**, no sólo en el navegador: el asistente limita lo que se puede elegir,
pero `api/citas.php` vuelve a comprobarlo todo antes de guardar.

### Instalar el esquema manualmente (opcional)

El archivo `sql/smartbarber.sql` documenta el esquema y puede importarse desde
phpMyAdmin (`http://localhost/phpmyadmin`). **Contiene sólo las tablas, sin
datos.** Para tener los datos de demostración usá `api/instalar.php`, que además
cifra las contraseñas al momento de instalarlas.
