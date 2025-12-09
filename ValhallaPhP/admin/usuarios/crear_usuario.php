<?php
require'../../config/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = htmlspecialchars(trim($_POST['username']));
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT); // Encriptar contraseña
    $role = htmlspecialchars(trim($_POST['role']));

    // Verificar si el usuario ya existe
    $query_check = "SELECT id FROM usuarios WHERE username = ?";
    $stmt_check = $conn->prepare($query_check);
    $stmt_check->bind_param("s", $username);
    $stmt_check->execute();
    $stmt_check->store_result();

    if ($stmt_check->num_rows > 0) {
        die("Error: El usuario ya existe.");
    }

    // Insertar nuevo usuario
    $query_insert = "INSERT INTO usuarios (username, password, role) VALUES (?, ?, ?)";
    $stmt_insert = $conn->prepare($query_insert);
    $stmt_insert->bind_param("sss", $username, $password, $role);

    if ($stmt_insert->execute()) {
        echo "Usuario creado exitosamente.";
    } else {
        echo "Error al crear el usuario.";
    }

    $stmt_check->close();
    $stmt_insert->close();
    $conn->close();
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Crear Usuario</title>
</head>
<body>
    <h1>Crear Usuario</h1>
    <form action="" method="POST">
        <label for="username">Usuario:</label>
        <input type="text" id="username" name="username" required><br><br>

        <label for="password">Contraseña:</label>
        <input type="password" id="password" name="password" required><br><br>

        <label for="role">Rol:</label>
        <select id="role" name="role" required>
            <option value="admin">Administrador</option>
            <option value="anfitriona">Anfitriona</option>
        </select><br><br>

        <button type="submit">Crear Usuario</button>
    </form>
</body>
</html>
