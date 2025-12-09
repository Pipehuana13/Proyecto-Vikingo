<?php
// db_connect.php (raíz del proyecto)
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli('localhost', 'root', '', 'pub_reservas'); // <-- NOMBRE EXACTO
$conn->set_charset('utf8mb4');
date_default_timezone_set('America/Santiago');
