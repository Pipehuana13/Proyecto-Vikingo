<?php
session_start();
require_once __DIR__ . '/../config/db_connect.php';

$username = trim($_POST['usuario'] ?? '');
$password = $_POST['password'] ?? '';
if ($username==='' || $password==='') { http_response_code(400); exit('Faltan datos'); }

$sql="SELECT id,usuario,password_hash,rol FROM usuarios WHERE usuario=? AND activo=1 LIMIT 1";
$stmt=$conn->prepare($sql);
if(!$stmt){ http_response_code(500); exit('DB error: '.$conn->error); }

$stmt->bind_param('s',$username);
$stmt->execute();
$user=$stmt->get_result()->fetch_assoc();
$stmt->close();

if(!$user || !password_verify($password,$user['password_hash'])){
  http_response_code(401); exit('Credenciales inválidas');
}

$_SESSION['uid']=(int)$user['id'];
$_SESSION['usr']=$user['usuario'];
$_SESSION['rol']=$user['rol'];
header('Location: ../admin/admin_panel.php');
