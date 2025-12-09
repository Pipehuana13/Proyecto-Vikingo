<?php
require '../../config/db_connect.php';

$id = $_GET['id'];
$query = "DELETE FROM usuarios WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $id);
$stmt->execute();
$stmt->close();
$conn->close();

header("Location: ../admin_panel.php");
?>
