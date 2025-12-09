<?php
// admin/admin_panel.php
session_start();

// 🔧 Ruta correcta a db_connect.php (sube 1 carpeta y entra a config/)
require_once __DIR__ . '/../config/db_connect.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Crear tabla de bloqueos si no existe
try {
    $conn->query("
        CREATE TABLE IF NOT EXISTS sector_bloqueos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sector_id INT NOT NULL,
            fecha DATE NOT NULL,
            bloqueado TINYINT(1) NOT NULL DEFAULT 1,
            UNIQUE KEY ux_sector_fecha (sector_id, fecha),
            CONSTRAINT fk_sector_bloqueos_sector
              FOREIGN KEY (sector_id) REFERENCES sectores(id)
              ON UPDATE CASCADE
              ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Throwable $e) {
    error_log('Error creando sector_bloqueos: ' . $e->getMessage());
}

// Cargar sectores
$sectores = [];
$res = $conn->query("SELECT id, nombre FROM sectores ORDER BY id ASC");
while ($row = $res->fetch_assoc()) {
    $sectores[] = $row;
}

// Fecha seleccionada para gestionar disponibilidad
$fechaGestion = $_POST['fecha_gestion'] ?? date('Y-m-d');
$msg_ok = '';
$msg_error = '';

// Guardar cambios de disponibilidad
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'guardar_disponibilidad') {
    try {
        $fecha = $_POST['fecha_gestion'] ?? date('Y-m-d');
        $activos = isset($_POST['sector_activo']) && is_array($_POST['sector_activo'])
            ? array_map('intval', array_keys($_POST['sector_activo']))
            : [];

        $conn->begin_transaction();

        // Limpiar bloqueos para esa fecha
        $stmtDel = $conn->prepare("DELETE FROM sector_bloqueos WHERE fecha = ?");
        $stmtDel->bind_param('s', $fecha);
        $stmtDel->execute();
        $stmtDel->close();

        // Insertar bloqueos para sectores NO activos
        if (!empty($sectores)) {
            $stmtIns = $conn->prepare(
                "INSERT INTO sector_bloqueos (sector_id, fecha, bloqueado)
                 VALUES (?, ?, 1)"
            );

            foreach ($sectores as $sec) {
                $sid = (int)$sec['id'];
                if (!in_array($sid, $activos, true)) {
                    $stmtIns->bind_param('is', $sid, $fecha);
                    $stmtIns->execute();
                }
            }

            $stmtIns->close();
        }

        $conn->commit();
        $msg_ok = "Disponibilidad actualizada para la fecha {$fecha}.";
        $fechaGestion = $fecha;

    } catch (Throwable $e) {
        $conn->rollback();
        $msg_error = 'Error al guardar la disponibilidad. Inténtalo nuevamente.';
        error_log('Error guardando disponibilidad: ' . $e->getMessage());
    }
}

// Bloqueos para la fecha seleccionada
$bloqueados = [];
$stmtBlk = $conn->prepare("SELECT sector_id FROM sector_bloqueos WHERE fecha = ? AND bloqueado = 1");
$stmtBlk->bind_param('s', $fechaGestion);
$stmtBlk->execute();
$resBlk = $stmtBlk->get_result();
while ($row = $resBlk->fetch_assoc()) {
    $bloqueados[(int)$row['sector_id']] = true;
}
$stmtBlk->close();

// Datos Dashboard
$hoy = date('Y-m-d');

$statsHoy = [
    'total'      => 0,
    'pendiente'  => 0,
    'confirmada' => 0,
    'cancelada'  => 0,
];

$stmtHoy = $conn->prepare("
    SELECT estado, COUNT(*) AS c
    FROM reservas
    WHERE reserva_fecha = ?
    GROUP BY estado
");
$stmtHoy->bind_param('s', $hoy);
$stmtHoy->execute();
$resStats = $stmtHoy->get_result();
while ($row = $resStats->fetch_assoc()) {
    $estado = $row['estado'];
    $c      = (int)$row['c'];
    $statsHoy['total'] += $c;
    if (isset($statsHoy[$estado])) {
        $statsHoy[$estado] += $c;
    }
}
$stmtHoy->close();

$stmtWeek = $conn->prepare("
    SELECT COUNT(*) AS c
    FROM reservas
    WHERE YEARWEEK(reserva_fecha, 1) = YEARWEEK(CURDATE(), 1)
");
$stmtWeek->execute();
$resWeek = $stmtWeek->get_result()->fetch_assoc();
$reservasSemana = (int)($resWeek['c'] ?? 0);
$stmtWeek->close();

?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Panel de Administración – Valhalla Pub</title>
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
            max-width:1100px;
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
            padding:8px 14px;
            border-radius:999px;
            border:1px solid #363b5d;
            background:#191b2a;
            color:#e7e7ea;
            font-size:13px;
            text-decoration:none;
            cursor:pointer;
            transition:background .12s ease, transform .12s ease, box-shadow .12s ease;
        }
        .btn-primary{
            background:#6d73ff;
            border-color:#6d73ff;
            box-shadow:0 8px 18px rgba(109,115,255,.4);
        }
        .btn-primary:hover{
            background:#7c82ff;
            transform:translateY(-1px);
            box-shadow:0 11px 24px rgba(109,115,255,.6);
        }
        .btn:hover{
            background:#272c45;
        }

        .alert{
            position:relative;
            border-radius:12px;
            padding:9px 11px 9px 30px;
            font-size:12px;
            margin-bottom:14px;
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

        .dashboard-grid{
            position:relative;
            z-index:1;
            display:grid;
            grid-template-columns:repeat(4,minmax(0,1fr));
            gap:10px;
            margin-bottom:18px;
        }
        .stat-card{
            border-radius:14px;
            padding:9px 10px;
            background:#191b28;
            border:1px solid #252843;
            display:flex;
            flex-direction:column;
            gap:3px;
            font-size:12px;
        }
        .stat-label{
            color:#9fa3c4;
        }
        .stat-value{
            font-size:18px;
            font-weight:600;
        }
        .stat-pill{
            font-size:11px;
            padding:2px 8px;
            border-radius:999px;
            border:1px solid #333a66;
            align-self:flex-start;
            color:#b8bdf0;
        }

        .section-title{
            font-size:14px;
            font-weight:600;
            margin:4px 0 8px;
        }
        .dispo-card{
            border-radius:14px;
            border:1px solid #242842;
            background:#111321;
            padding:10px 11px 12px;
            margin-top:4px;
        }
        .dispo-header{
            display:flex;
            justify-content:space-between;
            align-items:center;
            gap:8px;
            margin-bottom:8px;
        }
        .dispo-date{
            display:flex;
            align-items:center;
            gap:6px;
            font-size:12px;
        }
        .dispo-date input[type="date"]{
            padding:4px 8px;
            border-radius:8px;
            border:1px solid #2a2d45;
            background:#11131c;
            color:#e7e7ea;
            font-size:12px;
        }
        .dispo-legend{
            font-size:11px;
            color:#9fa3c4;
        }
        .dispo-grid{
            display:grid;
            grid-template-columns:repeat(4,minmax(0,1fr));
            gap:8px;
            margin-top:6px;
            margin-bottom:8px;
        }
        @media(max-width:900px){
            .dashboard-grid{grid-template-columns:repeat(2,minmax(0,1fr));}
            .dispo-grid{grid-template-columns:repeat(2,minmax(0,1fr));}
        }
        @media(max-width:600px){
            .dashboard-grid{grid-template-columns:1fr;}
            .dispo-grid{grid-template-columns:1fr;}
        }
        .dispo-item{
            border-radius:10px;
            padding:7px 8px;
            background:#191b28;
            border:1px solid #252843;
            display:flex;
            flex-direction:column;
            gap:4px;
            font-size:11px;
        }
        .dispo-top{
            display:flex;
            justify-content:space-between;
            align-items:center;
            gap:6px;
        }
        .dispo-name{
            font-weight:500;
        }
        .badge-on{
            padding:2px 8px;
            border-radius:999px;
            background:#102d19;
            color:#82f3b3;
            border:1px solid #2fc27b;
            font-size:10px;
        }
        .badge-off{
            padding:2px 8px;
            border-radius:999px;
            background:#3a1114;
            color:#ffc4cc;
            border:1px solid #e55366;
            font-size:10px;
        }
        .dispo-bottom{
            display:flex;
            justify-content:space-between;
            align-items:center;
            margin-top:2px;
        }
        .dispo-checkbox{
            display:flex;
            align-items:center;
            gap:4px;
        }
        .dispo-checkbox input[type="checkbox"]{
            margin:0;
        }
        .dispo-hint{
            font-size:10px;
            color:#8c90b0;
        }
        .dispo-footer{
            display:flex;
            justify-content:flex-end;
            margin-top:4px;
        }
        .btn-sm{
            padding:7px 14px;
            font-size:12px;
        }

        .fade-in{
            opacity:0;
            transform:translateY(6px);
            animation:fadeIn .35s ease-out forwards;
        }
        @keyframes fadeIn{
            to{opacity:1;transform:translateY(0);}
        }
    </style>
</head>
<body>
<div class="wrapper">
    <div class="logo">
        <img src="../logo.png" alt="Valhalla Pub">
    </div>

    <div class="card fade-in">
        <div class="card-header">
            <div>
                <div class="card-title">Panel de Administración</div>
                <div class="card-subtitle">Gestiona reservas y disponibilidad por sector</div>
            </div>
            <div class="nav-buttons">
                <a href="reservas/ver_reservas.php" class="btn">Ver reservas</a>
                <a href="reservas/agregar_reserva.php" class="btn btn-primary">Nueva reserva</a>
            </div>
        </div>

        <?php if ($msg_ok): ?>
            <div class="alert alert-success"><?= htmlspecialchars($msg_ok) ?></div>
        <?php endif; ?>
        <?php if ($msg_error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($msg_error) ?></div>
        <?php endif; ?>

        <div class="section-title">Dashboard</div>
        <div class="dashboard-grid">
            <div class="stat-card">
                <div class="stat-label">Reservas hoy</div>
                <div class="stat-value"><?= $statsHoy['total'] ?></div>
                <div class="stat-pill">Fecha <?= htmlspecialchars($hoy) ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Pendientes hoy</div>
                <div class="stat-value"><?= $statsHoy['pendiente'] ?></div>
                <div class="stat-pill">En espera</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Confirmadas hoy</div>
                <div class="stat-value"><?= $statsHoy['confirmada'] ?></div>
                <div class="stat-pill">Listas</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Reservas esta semana</div>
                <div class="stat-value"><?= $reservasSemana ?></div>
                <div class="stat-pill">Semana actual</div>
            </div>
        </div>

        <div class="section-title">Disponibilidad por día y sector</div>
        <form method="post">
            <input type="hidden" name="accion" value="guardar_disponibilidad">
            <div class="dispo-card">
                <div class="dispo-header">
                    <div class="dispo-date">
                        <span>Fecha:</span>
                        <input type="date" name="fecha_gestion" value="<?= htmlspecialchars($fechaGestion) ?>">
                    </div>
                    <div class="dispo-legend">
                        Marca los sectores <strong>activos</strong> para esta fecha.<br>
                        Los no seleccionados quedarán <strong>bloqueados</strong>.
                    </div>
                </div>

                <div class="dispo-grid">
                    <?php foreach ($sectores as $sec):
                        $sid = (int)$sec['id'];
                        $nombre = $sec['nombre'];
                        $estaBloqueado = isset($bloqueados[$sid]);
                        $activo = !$estaBloqueado;
                    ?>
                    <div class="dispo-item">
                        <div class="dispo-top">
                            <div class="dispo-name"><?= htmlspecialchars($nombre) ?></div>
                            <span class="<?= $activo ? 'badge-on' : 'badge-off' ?>">
                                <?= $activo ? 'Activo' : 'Bloqueado' ?>
                            </span>
                        </div>
                        <div class="dispo-bottom">
                            <label class="dispo-checkbox">
                                <input
                                    type="checkbox"
                                    name="sector_activo[<?= $sid ?>]"
                                    <?= $activo ? 'checked' : '' ?>
                                >
                                <span>Disponible</span>
                            </label>
                            <span class="dispo-hint">
                                <?= $activo ? 'Acepta reservas' : 'No disponible' ?>
                            </span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="dispo-footer">
                    <button type="submit" class="btn btn-primary btn-sm">Guardar disponibilidad</button>
                </div>
            </div>
        </form>
    </div>
</div>
</body>
</html>
