<?php
// admin/reservas/reserva_exitosa.php
session_start();
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Reserva enviada</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <style>
    :root{color-scheme:dark;}
    body{
      margin:0;
      font-family:system-ui,Segoe UI,Roboto,Arial,sans-serif;
      background:radial-gradient(800px 400px at 50% -200px,#10121a 0,#0b0c12 45%,#08090f 100%);
      color:#e7e7ea;
      display:flex;
      flex-direction:column;
      align-items:center;
      justify-content:center;
      min-height:100vh;
      text-align:center;
    }
    .card{
      background:#14161f;
      border:1px solid #25283a;
      border-radius:18px;
      box-shadow:0 8px 28px rgba(0,0,0,.4);
      padding:40px 32px;
      max-width:420px;
    }
    h1{margin:0 0 10px;font-size:22px;font-weight:600;color:#8ee59b;}
    p{margin:0 0 20px;font-size:15px;color:#cfd3e2;}
    a.btn{
      display:inline-block;
      background:#6d73ff;
      color:#fff;
      text-decoration:none;
      padding:12px 24px;
      border-radius:12px;
      font-weight:600;
      box-shadow:0 6px 18px rgba(109,115,255,.25);
      transition:.2s;
    }
    a.btn:hover{transform:translateY(-2px);}
    .emoji{font-size:36px;margin-bottom:12px}
  </style>
</head>
<body>
  <div class="card">
    <div class="emoji">🎉</div>
    <h1>Su reserva ha sido enviada con éxito</h1>
    <p>Nos pondremos en contacto por WhatsApp para confirmar su mesa.<br>
    ¡Gracias por preferir <strong>Valhalla Pub</strong>!</p>
    <a href="agregar_reserva.php" class="btn">Hacer otra reserva</a>
  </div>
</body>
</html>
