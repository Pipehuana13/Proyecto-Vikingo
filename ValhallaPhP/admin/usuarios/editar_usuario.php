<?php
require '../../config/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = intval($_GET['id']);

    // Eliminar el usuario
    $query_delete = "DELETE FROM usuarios WHERE id = ?";
    $stmt_delete = $conn->prepare($query_delete);
    $stmt_delete->bind_param("i", $id);

    if ($stmt_delete->execute()) {
        echo "Usuario eliminado correctamente.";
    } else {
        echo "Error al eliminar el usuario.";
    }

    $stmt_delete->close();
    $conn->close();
    exit;
}
?>
