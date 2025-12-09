<?php
// admin/reservas/agregar_reserva.php
session_start();

require_once __DIR__ . '/../../config/db_connect.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Token CSRF
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];

// Mensajes desde procesar_reserva
$form_error = $_SESSION['form_error'] ?? '';
$reserva_ok = $_SESSION['reserva_ok'] ?? '';
$form_data  = $_SESSION['form_data'] ?? [];
unset($_SESSION['form_error'], $_SESSION['reserva_ok'], $_SESSION['form_data']);

// Disponibilidad por sector (fallback + vista si existe)
$disponibilidad = [
    'Comedor'           => ['disponibles' => 20],
    'Karaoke 1er piso'  => ['disponibles' => 60],
    'Terraza'           => ['disponibles' => 20],
    'Karaoke 2do piso'  => ['disponibles' => 60],
];

try {
    $res = $conn->query("SELECT sector, mesas_disponibles FROM v_disponibilidad_sector");
    while ($row = $res->fetch_assoc()) {
        $sector = $row['sector'];
        if (!isset($disponibilidad[$sector])) {
            $disponibilidad[$sector] = ['disponibles' => 0];
        }
        $disponibilidad[$sector]['disponibles'] = (int)$row['mesas_disponibles'];
    }
} catch (Throwable $e) {
    // Si la vista no existe, seguimos con el fallback
}

// helper para mantener valores si hubo error
function old($key, $default = '') {
    global $form_data;
    return isset($form_data[$key]) ? htmlspecialchars($form_data[$key]) : $default;
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reserva tu mesa – Valhalla Pub</title>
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
            padding:32px 12px;
        }

        .wrapper{
            width:100%;
            max-width:960px;
        }

        .logo{
            text-align:center;
            margin-bottom:12px;
        }
        .logo img{
            max-height:90px;
            filter:drop-shadow(0 0 14px rgba(0,0,0,.8));
        }

        .card{
            background:#14161f;
            border-radius:18px;
            border:1px solid #24273c;
            box-shadow:0 18px 40px rgba(0,0,0,.75);
            padding:24px 20px 22px;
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
            align-items:flex-start;
            margin-bottom:16px;
            gap:12px;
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
        .badge{
            padding:4px 10px;
            border-radius:999px;
            font-size:11px;
            border:1px solid #363b5d;
            background:#191b2a;
            color:#b8bdf0;
        }

        .alert{
            position:relative;
            border-radius:12px;
            padding:10px 12px 10px 32px;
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
            width:12px;height:12px;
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

        .chips{
            position:relative;
            display:grid;
            grid-template-columns:repeat(4,minmax(0,1fr));
            gap:10px;
            margin-bottom:20px;
            z-index:1;
        }
        .chip{
            border-radius:14px;
            padding:9px 10px;
            background:#191b28;
            border:1px solid #252843;
            display:flex;
            flex-direction:column;
            gap:4px;
            font-size:12px;
        }
        .chip-header{
            display:flex;
            justify-content:space-between;
            align-items:center;
        }
        .chip-title{
            display:flex;
            align-items:center;
            gap:6px;
            font-weight:500;
        }
        .chip-dot{
            width:8px;height:8px;border-radius:999px;background:#3cd77d;
        }
        .chip-count{
            font-weight:600;
        }
        .chip-label{
            color:#9fa3c4;
            font-size:11px;
        }

        form{
            position:relative;
            z-index:1;
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            gap:14px 18px;
        }
        @media(max-width:768px){
            .card{padding:20px 14px;}
            form{grid-template-columns:1fr;}
            .chips{grid-template-columns:1fr 1fr;}
        }

        .field{
            display:flex;
            flex-direction:column;
            gap:6px;
        }
        label{
            font-size:12px;
            color:#b4b8d5;
        }
        input,select,textarea{
            width:100%;
            padding:9px 11px;
            border-radius:10px;
            border:1px solid #2a2d45;
            background:#11131c;
            color:#e7e7ea;
            font-size:13px;
        }
        input:focus,select:focus,textarea:focus{
            outline:none;
            border-color:#6d73ff;
            box-shadow:0 0 0 1px rgba(109,115,255,.6);
        }
        textarea{min-height:80px;resize:vertical;}

        .span-2{grid-column:span 2;}
        @media(max-width:768px){.span-2{grid-column:span 1;}}

        .checkbox-row{
            display:flex;
            align-items:flex-start;
            gap:8px;
            font-size:12px;
        }
        .checkbox-row input[type="checkbox"]{
            width:auto;
            margin-top:2px;
        }
        .checkbox-row a{
            color:#8f96ff;
            text-decoration:none;
        }
        .checkbox-row a:hover{
            text-decoration:underline;
        }

        .form-footer{
            margin-top:4px;
            display:flex;
            justify-content:space-between;
            align-items:center;
            gap:12px;
        }
        .form-note{
            font-size:11px;
            color:#8084a0;
        }
        .btn{
            display:inline-flex;
            align-items:center;
            justify-content:center;
            padding:10px 20px;
            border-radius:999px;
            background:#6d73ff;
            border:none;
            color:#fff;
            font-weight:600;
            font-size:14px;
            cursor:pointer;
            box-shadow:0 10px 25px rgba(109,115,255,.35);
            transition:transform .12s ease, box-shadow .12s ease, background .12s ease;
        }
        .btn:hover{
            transform:translateY(-1px);
            box-shadow:0 14px 30px rgba(109,115,255,.5);
            background:#7c82ff;
        }

        .integrantes-card{
            margin-top:4px;
            padding:10px 11px 8px;
            border-radius:14px;
            border:1px solid #262b41;
            background:#111321;
        }
        .integrantes-header{
            display:flex;
            justify-content:space-between;
            align-items:center;
            margin-bottom:6px;
        }
        .integrantes-title{
            font-size:13px;
            font-weight:600;
        }
        .integrantes-sub{
            font-size:11px;
            color:#9fa3c4;
        }
        .integrante-row{
            display:grid;
            grid-template-columns:repeat(3,minmax(0,1fr));
            gap:8px;
            margin-bottom:8px;
        }
        @media(max-width:768px){
            .integrante-row{grid-template-columns:1fr;}
        }
        .integrante-label{
            font-size:11px;
            color:#a6a9c5;
        }

        .sector-hint{
            margin-top:4px;
            font-size:11px;
            color:#9fa3c4;
        }
        .sector-hint-alert{
            color:#ffc4cc;
        }

        .pedido-minimo-hint{
            font-size:11px;
            color:#ffc4cc;
            margin-top:2px;
        }

        .card{
            opacity:0;
            transform:translateY(8px);
            animation:cardIn .35s ease-out forwards;
        }
        @keyframes cardIn{
            to{opacity:1;transform:translateY(0);}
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
                <div class="card-title">Reserva tu mesa – Valhalla Pub</div>
                <div class="card-subtitle">Completa tus datos y te confirmaremos por WhatsApp</div>
            </div>
            <span class="badge">Reservas online</span>
        </div>

        <?php if ($reserva_ok): ?>
            <div class="alert alert-success">
                <?= htmlspecialchars($reserva_ok) ?>
            </div>
        <?php endif; ?>

        <?php if ($form_error): ?>
            <div class="alert alert-error">
                <?= htmlspecialchars($form_error) ?>
            </div>
        <?php endif; ?>

        <div class="chips">
            <?php
            $orden = ['Comedor','Karaoke 1er piso','Terraza','Karaoke 2do piso'];
            foreach ($orden as $nombre):
                $disp = $disponibilidad[$nombre]['disponibles'] ?? 0;
            ?>
            <div class="chip">
                <div class="chip-header">
                    <div class="chip-title">
                        <span class="chip-dot"></span>
                        <span><?= htmlspecialchars($nombre) ?></span>
                    </div>
                    <span class="chip-count"><?= (int)$disp ?></span>
                </div>
                <span class="chip-label">Mesas disponibles</span>
            </div>
            <?php endforeach; ?>
        </div>

        <form action="procesar_reserva.php" method="post" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">

            <div class="field">
                <label for="nombre">Nombre y Apellido</label>
                <input
                    type="text"
                    id="nombre"
                    name="nombre"
                    placeholder="Ej: Felipe Araya"
                    value="<?= old('nombre') ?>"
                    required>
            </div>

            <div class="field">
                <label for="rut">RUT</label>
                <input
                    type="text"
                    id="rut"
                    name="rut"
                    placeholder="12.345.678-9"
                    value="<?= old('rut') ?>"
                    required>
            </div>

            <div class="field">
                <label for="telefono">Teléfono</label>
                <input
                    type="tel"
                    id="telefono"
                    name="telefono"
                    placeholder="+56 9 1234 5678"
                    value="<?= old('telefono') ?>"
                    required>
            </div>

            <div class="field">
                <label for="email">Correo (opcional)</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="tucorreo@ejemplo.cl"
                    value="<?= old('email') ?>">
            </div>

            <div class="field">
                <label for="fecha">Fecha</label>
                <input
                    type="date"
                    id="fecha"
                    name="fecha"
                    value="<?= old('fecha') ?>"
                    required>
            </div>

            <div class="field">
                <label for="hora">Hora</label>
                <input
                    type="time"
                    id="hora"
                    name="hora"
                    min="19:00"
                    max="23:00"
                    value="<?= old('hora') ?>"
                    required>
            </div>

            <div class="field">
                <label for="integrantes">Integrantes</label>
                <input
                    type="number"
                    id="integrantes"
                    name="integrantes"
                    min="1"
                    max="20"
                    value="<?= old('integrantes','1') ?>"
                    required>
            </div>

            <div class="field">
                <label for="sector">Sector</label>
                <select id="sector" name="sector" required>
                    <option value="">Selecciona un sector</option>
                    <?php foreach ($orden as $nombre): ?>
                        <option value="<?= htmlspecialchars($nombre) ?>">
                            <?= htmlspecialchars($nombre) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div id="sector-hint" class="sector-hint">
                    Selecciona un sector disponible para la fecha elegida.
                </div>
            </div>

            <!-- Pedido mínimo (para 9+ personas) -->
            <div class="field span-2" id="pedido-minimo-wrapper" style="display:none;">
                <label for="pedido_minimo">Pedido mínimo (obligatorio para grupos de 9 o más personas)</label>
                <select id="pedido_minimo" name="pedido_minimo">
                    <option value="">Selecciona una opción</option>
                    <option value="2 tablas de comida">2 TABLAS </option>
                    <option value="2 bebestibles"> BEBESTIBLES </option>
                    <option value="1 tabla + 1 bebestible">2 TABLAS + BEBESTIBLES</option>
                </select>
                <div class="pedido-minimo-hint">
                    Para grupos grandes se requiere un consumo mínimo (2 tablas o bebestibles).
                </div>
            </div>

            <!-- Integrantes extra -->
            <div class="field span-2" id="integrantes-wrapper" style="display:none;">
                <div class="integrantes-card">
                    <div class="integrantes-header">
                        <div class="integrantes-title">Datos de los integrantes</div>
                        <div class="integrantes-sub" id="integrantes-subtext">
                            Completa los datos de cada integrante.
                        </div>
                    </div>
                    <div id="integrantes-detalle"></div>
                </div>
            </div>

            <div class="field span-2">
                <label for="comentarios">Comentarios (opcional)</label>
                <textarea
                    id="comentarios"
                    name="comentarios"
                    placeholder="¿Algo que debamos considerar? Cumpleaños, preferencia de mesa, etc."><?= old('comentarios') ?></textarea>
            </div>

            <div class="field span-2">
                <div class="checkbox-row">
                    <input type="checkbox" id="terminos" name="terminos" value="1" required>
                    <label for="terminos">
                        Acepto los
                        <a href="terminos_y_condiciones.html" target="_blank" rel="noopener">
                            Términos y Condiciones
                        </a>.
                    </label>
                </div>
            </div>

            <div class="form-footer span-2">
                <span class="form-note">
                    Horario de reservas: de 19:00 a 23:00 hrs. Recibirás la confirmación por WhatsApp.
                </span>
                <button class="btn" type="submit" id="btn-submit">Confirmar reserva</button>
            </div>
        </form>
    </div>
</div>

<script>
// --- Fecha mínima: hoy ---
(function() {
    const fecha = document.getElementById('fecha');
    if (!fecha) return;
    const hoy = new Date();
    const iso = hoy.toISOString().split('T')[0];
    if (!fecha.value) {
        fecha.value = iso;
    }
    fecha.min = iso;
})();

// --- Integrantes dinámicos + pedido mínimo ---
(function() {
    const inputIntegrantes    = document.getElementById('integrantes');
    const wrapperIntegrantes  = document.getElementById('integrantes-wrapper');
    const detalle             = document.getElementById('integrantes-detalle');
    const subtext             = document.getElementById('integrantes-subtext');
    const pedidoWrapper       = document.getElementById('pedido-minimo-wrapper');
    const pedidoSelect        = document.getElementById('pedido_minimo');

    function renderIntegrantes() {
        let n = parseInt(inputIntegrantes.value, 10);
        if (isNaN(n) || n < 1) n = 1;
        if (n > 20) n = 20;
        inputIntegrantes.value = n;

        // Mostrar pedido mínimo si n >= 9
        if (n >= 9) {
            pedidoWrapper.style.display = 'block';
        } else {
            pedidoWrapper.style.display = 'none';
            if (pedidoSelect) pedidoSelect.value = '';
        }

        if (n <= 1) {
            wrapperIntegrantes.style.display = 'none';
            detalle.innerHTML = '';
            return;
        }

        wrapperIntegrantes.style.display = 'block';
        detalle.innerHTML = '';
        subtext.textContent = 'Completa los datos de los ' + n + ' integrantes.';

        for (let i = 1; i <= n; i++) {
            const row = document.createElement('div');
            row.className = 'integrante-row';

            const f1 = document.createElement('div');
            const f2 = document.createElement('div');
            const f3 = document.createElement('div');

            f1.innerHTML = `
                <div class="integrante-label">Nombre integrante ${i}</div>
                <input type="text" name="integrante_nombre[]" placeholder="Nombre ${i}">
            `;
            f2.innerHTML = `
                <div class="integrante-label">Apellido integrante ${i}</div>
                <input type="text" name="integrante_apellido[]" placeholder="Apellido ${i}">
            `;
            f3.innerHTML = `
                <div class="integrante-label">RUT integrante ${i}</div>
                <input type="text" name="integrante_rut[]" placeholder="RUT ${i}">
            `;

            row.appendChild(f1);
            row.appendChild(f2);
            row.appendChild(f3);
            detalle.appendChild(row);
        }
    }

    inputIntegrantes.addEventListener('input', renderIntegrantes);
    inputIntegrantes.addEventListener('change', renderIntegrantes);

    renderIntegrantes();
})();

// --- Validación rápida de hora en front (entre 19:00 y 23:00) ---
(function() {
    const hora = document.getElementById('hora');
    const form = document.querySelector('form');
    if (!hora || !form) return;

    form.addEventListener('submit', function(e) {
        const val = hora.value;
        if (!val) return;

        const [h, m] = val.split(':').map(Number);
        const total = h * 60 + m;
        const min = 19 * 60;
        const max = 23 * 60;

        if (total < min || total > max) {
            e.preventDefault();
            alert('El horario de reservas es entre 19:00 y 23:00.');
            hora.focus();
        }
    });
})();

// --- Actualizar sectores según bloqueos por fecha ---
(function() {
    const fechaInput   = document.getElementById('fecha');
    const selectSector = document.getElementById('sector');
    const hint         = document.getElementById('sector-hint');

    if (!fechaInput || !selectSector || !hint) return;

    const originalTexts = {};
    Array.from(selectSector.options).forEach(opt => {
        if (opt.value) {
            originalTexts[opt.value] = opt.textContent;
        }
    });

    function actualizarSectores(fecha) {
        if (!fecha) return;

        fetch('reservas_api.php?fecha=' + encodeURIComponent(fecha))
            .then(r => r.json())
            .then(data => {
                const activosMap = {};
                data.forEach(s => {
                    activosMap[s.nombre] = !!s.activo;
                });

                let activos = 0;

                Array.from(selectSector.options).forEach(opt => {
                    if (!opt.value) return;

                    const baseText = originalTexts[opt.value] || opt.value;
                    const activo   = (activosMap.hasOwnProperty(opt.value))
                        ? activosMap[opt.value]
                        : true;

                    opt.disabled = !activo;
                    opt.textContent = activo ? baseText : baseText + ' (No disponible)';

                    if (!activo && opt.selected) {
                        selectSector.value = '';
                    }
                    if (activo) activos++;
                });

                if (activos === 0) {
                    hint.textContent = 'Para esta fecha no hay sectores disponibles. Elige otra fecha.';
                    hint.classList.add('sector-hint-alert');
                } else {
                    hint.textContent = 'Selecciona un sector disponible para la fecha elegida.';
                    hint.classList.remove('sector-hint-alert');
                }
            })
            .catch(err => {
                console.error('Error cargando disponibilidad de sectores:', err);
            });
    }

    fechaInput.addEventListener('change', function() {
        actualizarSectores(fechaInput.value);
    });

    if (fechaInput.value) {
        actualizarSectores(fechaInput.value);
    }
})();
</script>
</body>
</html>
