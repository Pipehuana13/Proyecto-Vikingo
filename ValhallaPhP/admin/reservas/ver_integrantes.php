<?php
require '../../config/db_connect.php';

// Verificar si `reserva_id` se está recibiendo
if (!isset($_GET['reserva_id']) || empty($_GET['reserva_id'])) {
    die("Error: ID de reserva no proporcionado o vacío.");
}

// Convertir el ID a entero para evitar inyecciones SQL
$reserva_id = intval($_GET['reserva_id']);
echo "<h3>DEBUG ID Reserva: " . $reserva_id . "</h3>";

// Consulta para obtener los integrantes
$query = "SELECT nombre, apellido, rut FROM integrantes WHERE reserva_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $reserva_id);
$stmt->execute();
$result = $stmt->get_result();

// Verificar si hay resultados
if ($result->num_rows == 0) {
    die("DEBUG: No se encontraron integrantes para esta reserva.");
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalles de Integrantes</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="container mt-4">
    <h2 class="text-center">Detalles de Integrantes</h2>
    
    <table class="table table-bordered mt-3">
        <thead class="table-dark">
            <tr>
                <th>Nombre</th>
                <th>Apellido</th>
                <th>RUT</th>
            </tr>
        </thead>
        <tbody>
            <?php
            while ($row = $result->fetch_assoc()) {
                echo "<tr>";
                echo "<td>" . htmlspecialchars($row['nombre']) . "</td>";
                echo "<td>" . htmlspecialchars($row['apellido']) . "</td>";
                echo "<td>" . htmlspecialchars($row['rut']) . "</td>";
                echo "</tr>";
            }
            ?>
        </tbody>
    </table>

    <a href="ver_reservas.php" class="btn btn-secondary">Volver</a>
</body>
</html>

<?php
$stmt->close();
$conn->close();
?>
