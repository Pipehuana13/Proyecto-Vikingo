<?php
// admin/reservas/reservas_api.php
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/db_connect.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$fecha = $_GET['fecha'] ?? null;
if (!$fecha) {
    echo json_encode([]);
    exit;
}

/*
 Devuelve, para la fecha indicada, todos los sectores con su estado:

 activo = 1 → sector disponible
 activo = 0 → sector bloqueado (aparece en sector_bloqueos con bloqueado = 1)
*/

$sql = "
    SELECT 
        s.id,
        s.nombre,
        CASE 
            WHEN sb.id IS NULL OR sb.bloqueado = 0 THEN 1
            ELSE 0
        END AS activo
    FROM sectores s
    LEFT JOIN sector_bloqueos sb
        ON sb.sector_id = s.id
       AND sb.fecha = ?
    ORDER BY s.id
";

$stmt = $conn->prepare($sql);
$stmt->bind_param('s', $fecha);
$stmt->execute();
$res = $stmt->get_result();

$data = [];
while ($row = $res->fetch_assoc()) {
    $data[] = [
        'id'     => (int)$row['id'],
        'nombre' => $row['nombre'],
        'activo' => (int)$row['activo'],
    ];
}

echo json_encode($data);
