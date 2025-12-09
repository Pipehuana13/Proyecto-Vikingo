<?php
// admin/reservas/procesar_reserva.php
session_start();
date_default_timezone_set('America/Santiago');

require_once __DIR__ . '/../../config/db_connect.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// ===============================
// CONFIG VALHALLA (PROFESIONAL)
// ===============================
$valhallaConfig = require __DIR__ . '/../../config/valhalla_config.php';

$PERSONAS_POR_MESA      = (int)($valhallaConfig['personas_por_mesa'] ?? 4);
$PORC_AUTO_CONFIRM      = (float)($valhallaConfig['porcentaje_auto_confirmacion'] ?? 0.90);
$MIN_INTEGRANTES_PEDIDO = (int)($valhallaConfig['minimo_integrantes_pedido'] ?? 9);

// ===============================
// TWILIO – Plan B (Body normal)
// ===============================
const TWILIO_ACCOUNT_SID = 'ACa03b1f9bac7ad2f22840c58943b7ebed';
const TWILIO_AUTH_TOKEN  = '77d9a60a1906e63f59a8fc3b018cdb77';
const TWILIO_FROM        = 'whatsapp:+14155238886';

function enviarWhatsAppConfirmacion(string $telefono, string $fecha, string $hora): void
{
    $telefono = preg_replace('/\s+/', '', $telefono);
    if ($telefono === '') {
        throw new Exception('Teléfono vacío para WhatsApp.');
    }

    $accountSid = TWILIO_ACCOUNT_SID;
    $authToken  = TWILIO_AUTH_TOKEN;
    $from       = TWILIO_FROM;

    $fechaFmt = date('d/m/Y', strtotime($fecha));
    $horaFmt  = substr($hora, 0, 5);

    $body = "Tu reserva en Valhalla Pub para el {$fechaFmt} a las {$horaFmt} ha sido CONFIRMADA. "
          . "Si no puedes asistir, responde este mensaje para coordinar.";

    $postFields = http_build_query([
        'To'   => 'whatsapp:' . $telefono,
        'From' => $from,
        'Body' => $body,
    ]);

    $url = "https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Messages.json";

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS     => $postFields,
        CURLOPT_USERPWD        => $accountSid . ':' . $authToken,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new Exception('Error cURL Twilio: ' . $error);
    }

    curl_close($ch);

    if ($httpCode < 200 || $httpCode >= 300) {
        throw new Exception('Twilio devolvió código ' . $httpCode . ' Respuesta: ' . $response);
    }
}

// ===============================
// Helpers
// ===============================
function write_log($msg) {
    $logDir = __DIR__ . '/../logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0777, true);
    }
    $file = $logDir . '/procesar.log';
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
    @file_put_contents($file, $line, FILE_APPEND);
}

function rut_valido(string $rut): bool {
    $rut = preg_replace('/[^0-9kK]/', '', $rut);
    if (strlen($rut) < 2) return false;

    $dv  = strtolower(substr($rut, -1));
    $num = substr($rut, 0, -1);
    if (!ctype_digit($num)) return false;

    $suma = 0;
    $mul  = 2;
    for ($i = strlen($num) - 1; $i >= 0; $i--) {
        $suma += $mul * intval($num[$i]);
        $mul = ($mul == 7) ? 2 : $mul + 1;
    }
    $resto = $suma % 11;
    $calc  = 11 - $resto;
    if     ($calc == 11) $calc = '0';
    elseif ($calc == 10) $calc = 'k';
    else                 $calc = (string)$calc;

    return $dv === $calc;
}

function solo_letras(string $txt): bool {
    return (bool)preg_match('/^[\p{L}\s]+$/u', $txt);
}
function solo_numeros(string $txt): bool {
    return (bool)preg_match('/^[0-9]+$/', $txt);
}

// ===============================
// Procesar POST
// ===============================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: agregar_reserva.php');
    exit;
}

// CSRF
if (empty($_POST['csrf']) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
    write_log('CSRF inválido');
    $_SESSION['form_error'] = 'La sesión expiró. Intenta enviar la reserva nuevamente.';
    $_SESSION['form_data']  = $_POST;
    header('Location: agregar_reserva.php');
    exit;
}

// Leer campos
$nombre        = trim($_POST['nombre'] ?? '');
$rut           = trim($_POST['rut'] ?? '');
$telefono      = trim($_POST['telefono'] ?? '');
$email         = trim($_POST['email'] ?? '');
$integrantes   = trim($_POST['integrantes'] ?? '');
$fecha         = trim($_POST['fecha'] ?? '');
$hora          = trim($_POST['hora'] ?? '');
$sector        = trim($_POST['sector'] ?? '');
$comentarios   = trim($_POST['comentarios'] ?? '');
$terminos      = $_POST['terminos'] ?? null;
$pedido_minimo = trim($_POST['pedido_minimo'] ?? '');

$errores = [];

// ===============================
// VALIDACIONES
// ===============================
if ($nombre === '' || !solo_letras($nombre)) {
    $errores[] = 'El nombre debe contener solo letras y espacios.';
}

if ($rut === '' || !rut_valido($rut)) {
    $errores[] = 'El RUT ingresado no es válido.';
}

if ($integrantes === '' || !solo_numeros($integrantes) || (int)$integrantes < 1) {
    $errores[] = 'La cantidad de integrantes debe ser un número entero mayor o igual a 1.';
} else {
    $integrantes = (int)$integrantes;
}

// Pedido mínimo según config
if ($integrantes >= $MIN_INTEGRANTES_PEDIDO && $pedido_minimo === '') {
    $errores[] = 'Para reservas de ' . $MIN_INTEGRANTES_PEDIDO . ' o más personas se requiere un pedido mínimo (2 tablas o bebestibles).';
}

$fechaObj = null;

if ($fecha === '') {
    $errores[] = 'Debes seleccionar una fecha.';
} else {
    try {
        $hoy      = new DateTime('today');
        $fechaObj = new DateTime($fecha);
        if ($fechaObj < $hoy) {
            $errores[] = 'No puedes reservar en fechas anteriores a hoy.';
        }
    } catch (Exception $e) {
        $errores[] = 'La fecha ingresada no es válida.';
    }
}

// ---- VALIDACIÓN DE HORA ----
if ($hora === '') {
    $errores[] = 'Debes seleccionar una hora.';
} else {
    // Rango permitido: 20:00 a 23:00
    $hMin = DateTime::createFromFormat('H:i', '20:00');
    $hMax = DateTime::createFromFormat('H:i', '23:00');
    $hRes = DateTime::createFromFormat('H:i', $hora);

    if (!$hRes || $hRes < $hMin || $hRes > $hMax) {
        $errores[] = 'El horario de reservas es entre 20:00 y 23:00.';
    } else {
        // Si la reserva es para hoy, la hora no puede ser en el pasado
        if ($fechaObj instanceof DateTime) {
            $hoy = new DateTime('today');
            if ($fechaObj->format('Y-m-d') === $hoy->format('Y-m-d')) {
                // Combinar fecha + hora de la reserva
                $dtReserva = DateTime::createFromFormat('Y-m-d H:i', $fechaObj->format('Y-m-d') . ' ' . $hora);
                $ahora     = new DateTime();

                if ($dtReserva && $dtReserva <= $ahora) {
                    $errores[] = 'No puedes reservar para una hora que ya pasó.';
                }
            }
        }
    }
}

if ($telefono === '' || !preg_match('/^[0-9\+\s]+$/', $telefono)) {
    $errores[] = 'El teléfono solo puede contener números, espacios y el signo +.';
}

if ($sector === '') {
    $errores[] = 'Debes seleccionar un sector.';
}

if (empty($terminos)) {
    $errores[] = 'Debes aceptar los términos y condiciones para continuar.';
}

if (!empty($errores)) {
    write_log('VALIDACION FALLA: ' . json_encode($errores, JSON_UNESCAPED_UNICODE));
    $_SESSION['form_error'] = implode(' ', $errores);
    $_SESSION['form_data']  = $_POST;
    header('Location: agregar_reserva.php');
    exit;
}

// Pedido mínimo → lo agregamos a observaciones
if ($pedido_minimo !== '') {
    $extra = 'Pedido mínimo (grupos grandes): ' . $pedido_minimo;
    $comentarios = $comentarios ? $comentarios . ' | ' . $extra : $extra;
}

// ===============================
// BD + CAPACIDAD + AUTO-CONFIRMACIÓN
// ===============================
try {
    $conn->begin_transaction();

    // 1) Sector y mesas
    $stmt = $conn->prepare("SELECT id, total_mesas FROM sectores WHERE nombre = ? LIMIT 1");
    // Si tu columna se llama distinto, cámbiala aquí ↑
    $stmt->bind_param('s', $sector);
    $stmt->execute();
    $stmt->bind_result($sector_id, $total_mesas);
    if (!$stmt->fetch()) {
        $stmt->close();
        throw new Exception('Sector no válido.');
    }
    $stmt->close();

    if ($total_mesas <= 0) {
        $total_mesas = 20; // fallback por si no está configurado
    }

    // Capacidad en personas según config
    $capacidad_personas = $total_mesas * max(1, $PERSONAS_POR_MESA);

    // 2) Chequeo de bloqueos
    $stmtBlk = $conn->prepare("
        SELECT 1 
        FROM sector_bloqueos 
        WHERE sector_id = ? AND fecha = ? AND bloqueado = 1
        LIMIT 1
    ");
    $stmtBlk->bind_param('is', $sector_id, $fecha);
    $stmtBlk->execute();
    $stmtBlk->store_result();

    if ($stmtBlk->num_rows > 0) {
        $stmtBlk->close();
        $conn->rollback();

        $_SESSION['form_error'] = 'El sector seleccionado no está disponible para esa fecha.';
        $_SESSION['form_data']  = $_POST;
        header('Location: agregar_reserva.php');
        exit;
    }
    $stmtBlk->close();

    // 3) Ocupación actual (personas) en ese sector/fecha
    $stmtOcc = $conn->prepare("
        SELECT COALESCE(SUM(integrantes), 0)
        FROM reservas
        WHERE sector_id = ?
          AND reserva_fecha = ?
          AND estado IN ('pendiente','confirmada')
    ");
    $stmtOcc->bind_param('is', $sector_id, $fecha);
    $stmtOcc->execute();
    $stmtOcc->bind_result($ocupadas_actual);
    $stmtOcc->fetch();
    $stmtOcc->close();

    $ocupadas_despues = $ocupadas_actual + $integrantes;

    $estadoInicial = 'pendiente';

    if ($capacidad_personas > 0) {
        $disponibles_despues = $capacidad_personas - $ocupadas_despues;
        $ratio_disponible    = $disponibles_despues / $capacidad_personas;

        // AUTO-CONFIRMACIÓN según config
        if ($ratio_disponible >= $PORC_AUTO_CONFIRM) {
            $estadoInicial = 'confirmada';
        }
    }

    // 4) Cliente
    $stmt = $conn->prepare("INSERT INTO clientes (nombre, rut, telefono, email) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('ssss', $nombre, $rut, $telefono, $email);
    $stmt->execute();
    $cliente_id = $stmt->insert_id;
    $stmt->close();

    // 5) Reserva
    $stmt = $conn->prepare(
        "INSERT INTO reservas (cliente_id, sector_id, integrantes, reserva_fecha, reserva_hora, observaciones, estado)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('iiissss', $cliente_id, $sector_id, $integrantes, $fecha, $hora, $comentarios, $estadoInicial);
    $stmt->execute();
    $reserva_id = $stmt->insert_id;
    $stmt->close();

    // 6) Integrantes detalle
    if (!empty($_POST['integrante_nombre']) && is_array($_POST['integrante_nombre'])) {
        $nombres   = $_POST['integrante_nombre'];
        $apellidos = $_POST['integrante_apellido'] ?? [];
        $ruts      = $_POST['integrante_rut'] ?? [];

        $stmtInt = $conn->prepare(
            "INSERT INTO integrantes (reserva_id, nombre, apellido, rut)
             VALUES (?, ?, ?, ?)"
        );

        for ($i = 0; $i < count($nombres); $i++) {
            $nom    = trim($nombres[$i]   ?? '');
            $ape    = trim($apellidos[$i] ?? '');
            $rutInt = trim($ruts[$i]      ?? '');

            if ($nom === '' && $ape === '' && $rutInt === '') {
                continue;
            }

            $stmtInt->bind_param('isss', $reserva_id, $nom, $ape, $rutInt);
            $stmtInt->execute();
        }

        $stmtInt->close();
    }

    $conn->commit();

    write_log("RESERVA OK: id={$reserva_id}, cliente={$cliente_id}, estado={$estadoInicial}");

    // 7) WhatsApp auto si fue confirmada automáticamente
    if ($estadoInicial === 'confirmada') {
        try {
            enviarWhatsAppConfirmacion($telefono, $fecha, $hora);
        } catch (Throwable $e) {
            write_log('ERROR WHATSAPP AUTO: ' . $e->getMessage());
        }

        $_SESSION['reserva_ok'] =
            'Tu reserva ha sido confirmada automáticamente. Te enviamos un mensaje por WhatsApp.';
    } else {
        $_SESSION['reserva_ok'] =
            'Tu reserva ha sido enviada con éxito. Te contactaremos por WhatsApp para confirmar.';
    }

    header('Location: agregar_reserva.php');
    exit;

} catch (Throwable $e) {
    $conn->rollback();
    write_log('ERROR BD: ' . $e->getMessage());
    $_SESSION['form_error'] = 'Ocurrió un error al procesar tu reserva. Intenta nuevamente.';
    $_SESSION['form_data']  = $_POST;
    header('Location: agregar_reserva.php');
    exit;
}
