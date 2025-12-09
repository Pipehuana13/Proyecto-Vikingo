<?php
session_start();
date_default_timezone_set('America/Santiago');

require_once __DIR__ . '/../../config/db_connect.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/**
 * TWILIO – Plan B: mensaje con Body normal (sin ContentSid)
 */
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

/**
 * Flash messages
 */
$flash_ok    = $_SESSION['flash_ok']    ?? '';
$flash_error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_ok'], $_SESSION['flash_error']);

/**
 * Filtros GET
 */
$fecha  = trim($_GET['fecha']  ?? '');
$estado = trim($_GET['estado'] ?? '');
$sector = trim($_GET['sector'] ?? '');
$busca  = trim($_GET['q']      ?? '');

/**
 * Acciones POST (confirmar / cancelar / eliminar)
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'], $_POST['reserva_id'])) {
    $accion     = $_POST['accion'];
    $reserva_id = (int)$_POST['reserva_id'];

    try {
        if ($reserva_id <= 0) {
            throw new Exception('ID de reserva inválido.');
        }

        if ($accion === 'eliminar') {

            $conn->begin_transaction();

            $stmt = $conn->prepare("DELETE FROM integrantes WHERE reserva_id = ?");
            $stmt->bind_param('i', $reserva_id);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare("DELETE FROM reservas WHERE id = ?");
            $stmt->bind_param('i', $reserva_id);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            $_SESSION['flash_ok'] = 'Reserva eliminada correctamente.';

        } elseif ($accion === 'cancelar') {

            $stmt = $conn->prepare("UPDATE reservas SET estado = 'cancelada' WHERE id = ?");
            $stmt->bind_param('i', $reserva_id);
            $stmt->execute();
            $stmt->close();
            $_SESSION['flash_ok'] = 'Reserva cancelada.';

        } elseif ($accion === 'confirmar') {

            // Datos para mensaje
            $sql = "
                SELECT r.id, r.reserva_fecha, r.reserva_hora, r.estado,
                       c.nombre, c.telefono,
                       s.nombre AS sector
                FROM reservas r
                JOIN clientes c ON r.cliente_id = c.id
                JOIN sectores s ON r.sector_id = s.id
                WHERE r.id = ?
                LIMIT 1
            ";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('i', $reserva_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res->fetch_assoc();
            $stmt->close();

            if (!$row) {
                throw new Exception('Reserva no encontrada.');
            }

            $telefono = $row['telefono'];
            $fechaR   = $row['reserva_fecha'];
            $horaR    = $row['reserva_hora'];

            // Actualizar estado
            $stmt = $conn->prepare("UPDATE reservas SET estado = 'confirmada' WHERE id = ?");
            $stmt->bind_param('i', $reserva_id);
            $stmt->execute();
            $stmt->close();

            if (!empty($telefono)) {
                try {
                    enviarWhatsAppConfirmacion($telefono, $fechaR, $horaR);
                    $_SESSION['flash_ok'] = 'Reserva confirmada y mensaje de WhatsApp enviado.';
                } catch (Throwable $e) {
                    $_SESSION['flash_error'] =
                        'La reserva se confirmó, pero hubo un problema al enviar el WhatsApp: ' . $e->getMessage();
                }
            } else {
                $_SESSION['flash_ok'] = 'Reserva confirmada (sin teléfono para WhatsApp).';
            }

        } else {
            throw new Exception('Acción no reconocida.');
        }
    } catch (Throwable $e) {
        $_SESSION['flash_error'] = 'Error al procesar la acción: ' . $e->getMessage();
    }

    header("Location: ver_reservas.php");
    exit;
}

/**
 * Cargar sectores para filtro
 */
$sectores = [];
$res = $conn->query("SELECT id, nombre FROM sectores ORDER BY nombre ASC");
while ($row = $res->fetch_assoc()) {
    $sectores[] = $row;
}

/**
 * Construir consulta con filtros
 */
$sql = "
    SELECT 
        r.id,
        r.reserva_fecha,
        r.reserva_hora,
        r.integrantes,
        r.estado,
        r.observaciones,
        c.nombre,
        c.rut,
        c.telefono,
        c.email,
        s.nombre AS sector
    FROM reservas r
    JOIN clientes c ON r.cliente_id = c.id
    JOIN sectores s ON r.sector_id = s.id
    WHERE 1=1
";

$params = [];
$types  = '';

if ($fecha !== '') {
    $sql    .= " AND r.reserva_fecha = ?";
    $types  .= 's';
    $params[] = $fecha;
}

if ($sector !== '') {
    $sql    .= " AND s.nombre = ?";
    $types  .= 's';
    $params[] = $sector;
}

if ($estado !== '') {
    $sql    .= " AND r.estado = ?";
    $types  .= 's';
    $params[] = $estado;
}

if ($busca !== '') {
    $sql    .= " AND (c.nombre LIKE ? OR c.rut LIKE ? OR c.telefono LIKE ?)";
    $types  .= 'sss';
    $like    = '%' . $busca . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

/**
 * ORDEN DE LOS ID
 *
 * Ahora ordenamos por ID DESC para que la reserva más nueva aparezca primero
 * Si prefieres ID ASC (1,2,3...), cambia DESC por ASC.
 */
$sql .= " ORDER BY r.id DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reservas – Panel Valhalla</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        :root{color-scheme:dark;}
        *{box-sizing:border-box;}
        body{
            margin:0;
            font-family:system-ui,Segoe UI,Roboto,Arial,sans-serif;
            background:radial-gradient(800px 400px at 50% -200px,#10121a 0,#0b0c12 45%,#08090f 100%);
            color:#e7e7ea;
            display:flex;
            justify-content:center;
            padding:24px 10px;
        }
        .wrapper{
            width:100%;
            max-width:1200px;
        }
        .logo{
            text-align:left;
            margin-bottom:10px;
        }
        .logo img{
            max-height:70px;
            filter:drop-shadow(0 0 14px rgba(0,0,0,.9));
        }
        .card{
            background:#14161f;
            border-radius:18px;
            border:1px solid #24273c;
            box-shadow:0 18px 40px rgba(0,0,0,.75);
            padding:20px 18px 18px;
            position:relative;
            overflow:hidden;
        }
        .card::before{
            content:"";
            position:absolute;
            inset:-40%;
            background:radial-gradient(circle at 0 0,rgba(109,115,255,.08),transparent 55%);
            pointer-events:none;
        }
        .card-header{
            position:relative;
            display:flex;
            justify-content:space-between;
            align-items:center;
            gap:12px;
            margin-bottom:16px;
            z-index:1;
        }
        .card-title{
            font-size:20px;
            font-weight:600;
        }
        .card-subtitle{
            font-size:12px;
            color:#9fa3c4;
        }
        .nav-buttons{
            display:flex;
            gap:8px;
        }
        .btn{
            display:inline-flex;
            align-items:center;
            justify-content:center;
            padding:7px 13px;
            border-radius:999px;
            border:1px solid #363b5d;
            background:#191b2a;
            color:#e7e7ea;
            font-size:12px;
            text-decoration:none;
            cursor:pointer;
            transition:background .12s ease, transform .12s ease, box-shadow .12s ease;
        }
        .btn:hover{
            background:#272c45;
        }
        .btn-primary{
            background:#6d73ff;
            border-color:#6d73ff;
            box-shadow:0 8px 18px rgba(109,115,255,.4);
        }
        .btn-primary:hover{
            background:#7c82ff;
            box-shadow:0 11px 24px rgba(109,115,255,.6);
        }
        .btn-success{background:#22c55e;border-color:#22c55e;}
        .btn-danger{background:#ef4444;border-color:#ef4444;}
        .btn-warning{background:#eab308;border-color:#eab308;color:#111827;}
        .btn-xs{
            padding:4px 8px;
            font-size:11px;
        }
        .alert{
            position:relative;
            border-radius:12px;
            padding:9px 11px 9px 30px;
            font-size:12px;
            margin-bottom:12px;
            z-index:1;
        }
        .alert::before{
            content:"";
            position:absolute;
            left:10px;
            top:50%;
            transform:translateY(-50%);
            width:10px;height:10px;
            border-radius:50%;
        }
        .alert-success{
            background:#102d19;
            border:1px solid #2fc27b;
            color:#c9ffe3;
        }
        .alert-success::before{background:#2fc27b;}
        .alert-error{
            background:#3a1114;
            border:1px solid #e55366;
            color:#ffd5da;
        }
        .alert-error::before{background:#e55366;}

        .filters{
            position:relative;
            z-index:1;
            display:grid;
            grid-template-columns:repeat(5,minmax(0,1fr));
            gap:10px;
            margin-bottom:14px;
        }
        @media(max-width:900px){
            .filters{grid-template-columns:repeat(2,minmax(0,1fr));}
        }
        @media(max-width:600px){
            .filters{grid-template-columns:1fr;}
        }
        .field{
            display:flex;
            flex-direction:column;
            gap:4px;
        }
        label{
            font-size:11px;
            color:#b4b8d5;
        }
        input,select{
            width:100%;
            padding:7px 9px;
            border-radius:10px;
            border:1px solid #2a2d45;
            background:#11131c;
            color:#e7e7ea;
            font-size:12px;
        }
        input:focus,select:focus{
            outline:none;
            border-color:#6d73ff;
            box-shadow:0 0 0 1px rgba(109,115,255,.6);
        }
        .filters-actions{
            display:flex;
            align-items:flex-end;
            gap:6px;
        }

        .table-wrapper{
            position:relative;
            z-index:1;
            margin-top:6px;
            border-radius:14px;
            border:1px solid #24273c;
            overflow-x:auto;
        }
        table{
            width:100%;
            border-collapse:collapse;
            font-size:12px;
        }
        thead{
            background:#101221;
        }
        th,td{
            padding:8px 9px;
            border-bottom:1px solid #1f2234;
            text-align:left;
        }
        th{
            font-weight:600;
            color:#c3c7f2;
            white-space:nowrap;
        }
        tbody tr:nth-child(even){
            background:#141726;
        }
        tbody tr:hover{
            background:#181b2b;
        }
        .text-center{text-align:center;}
        .pill{
            padding:2px 8px;
            border-radius:999px;
            font-size:11px;
            display:inline-block;
        }
        .pill-pendiente{
            background:#1e293b;
            color:#facc15;
        }
        .pill-confirmada{
            background:#022c22;
            color:#6ee7b7;
        }
        .pill-cancelada{
            background:#3f1d2b;
            color:#fecaca;
        }
        .comentario{
            max-width:220px;
            white-space:nowrap;
            overflow:hidden;
            text-overflow:ellipsis;
        }
    </style>
</head>
<body>
<div class="wrapper">
    <div class="logo">
        <img src="../../logo.png" alt="Valhalla Pub">
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <div class="card-title">Listado de Reservas</div>
                <div class="card-subtitle">Filtra, gestiona y confirma reservas del pub</div>
            </div>
            <div class="nav-buttons">
                <a href="../admin_panel.php" class="btn">← Panel</a>
                <a href="agregar_reserva.php" class="btn btn-primary">Nueva reserva</a>
            </div>
        </div>

        <?php if ($flash_ok): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flash_ok) ?></div>
        <?php endif; ?>
        <?php if ($flash_error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($flash_error) ?></div>
        <?php endif; ?>

        <form method="get" class="filters">
            <div class="field">
                <label for="fecha">Fecha</label>
                <input type="date" id="fecha" name="fecha" value="<?= htmlspecialchars($fecha) ?>">
            </div>
            <div class="field">
                <label for="sector">Sector</label>
                <select id="sector" name="sector">
                    <option value="">Todos</option>
                    <?php foreach ($sectores as $sec): ?>
                        <option value="<?= htmlspecialchars($sec['nombre']) ?>"
                            <?= $sector === $sec['nombre'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sec['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="estado">Estado</label>
                <select id="estado" name="estado">
                    <option value="">Todos</option>
                    <option value="pendiente"  <?= $estado === 'pendiente'  ? 'selected' : '' ?>>Pendiente</option>
                    <option value="confirmada" <?= $estado === 'confirmada' ? 'selected' : '' ?>>Confirmada</option>
                    <option value="cancelada"  <?= $estado === 'cancelada'  ? 'selected' : '' ?>>Cancelada</option>
                </select>
            </div>
            <div class="field">
                <label for="q">Buscar</label>
                <input type="text" id="q" name="q" placeholder="Nombre, RUT o teléfono"
                       value="<?= htmlspecialchars($busca) ?>">
            </div>
            <div class="filters-actions">
                <button type="submit" class="btn btn-primary">Filtrar</button>
                <a href="ver_reservas.php" class="btn">Limpiar</a>
            </div>
        </form>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nombre</th>
                        <th>RUT</th>
                        <th>Teléfono</th>
                        <th>Sector</th>
                        <th>Fecha</th>
                        <th>Hora</th>
                        <th>Integrantes</th>
                        <th>Comentarios</th>
                        <th>Estado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($result && $result->num_rows > 0): ?>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <?php
                        $estadoClass = 'pill-pendiente';
                        if ($row['estado'] === 'confirmada') $estadoClass = 'pill-confirmada';
                        if ($row['estado'] === 'cancelada')  $estadoClass = 'pill-cancelada';
                        ?>
                        <tr>
                            <td><?= $row['id'] ?></td>
                            <td><?= htmlspecialchars($row['nombre']) ?></td>
                            <td><?= htmlspecialchars($row['rut']) ?></td>
                            <td><?= htmlspecialchars($row['telefono']) ?></td>
                            <td><?= htmlspecialchars($row['sector']) ?></td>
                            <td><?= htmlspecialchars($row['reserva_fecha']) ?></td>
                            <td><?= htmlspecialchars(substr($row['reserva_hora'],0,5)) ?></td>
                            <td>
                                <a href="ver_integrantes.php?reserva_id=<?= $row['id'] ?>"
                                   class="btn btn-primary btn-xs">
                                    <?= (int)$row['integrantes'] ?> ver
                                </a>
                            </td>
                            <td>
                                <span class="comentario"
                                      title="<?= htmlspecialchars($row['observaciones'] ?? '') ?>">
                                    <?= htmlspecialchars($row['observaciones'] ?? '') ?>
                                </span>
                            </td>
                            <td>
                                <span class="pill <?= $estadoClass ?>">
                                    <?= htmlspecialchars($row['estado']) ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="reserva_id" value="<?= $row['id'] ?>">
                                    <button type="submit" name="accion" value="confirmar"
                                            class="btn btn-success btn-xs">
                                        Confirmar
                                    </button>
                                </form>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="reserva_id" value="<?= $row['id'] ?>">
                                    <button type="submit" name="accion" value="cancelar"
                                            class="btn btn-warning btn-xs">
                                        Cancelar
                                    </button>
                                </form>
                                <form method="post" style="display:inline;"
                                      onsubmit="return confirm('¿Eliminar esta reserva? Esta acción no se puede deshacer.');">
                                    <input type="hidden" name="reserva_id" value="<?= $row['id'] ?>">
                                    <button type="submit" name="accion" value="eliminar"
                                            class="btn btn-danger btn-xs">
                                        Eliminar
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="11" class="text-center">No hay reservas que coincidan con el filtro.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
