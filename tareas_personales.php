<?php
session_start();
require_once 'includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$nombre_usuario = $_SESSION['nombre'];
$is_admin = ($_SESSION['rol'] ?? 'user') === 'admin';

$stmt = $pdo->prepare("
    SELECT t.*, u.nombre AS asignado_nombre, c.nombre AS creador_nombre
    FROM Tarea t 
    LEFT JOIN Usuario u ON t.asignado_a = u.id 
    LEFT JOIN Usuario c ON t.creado_por = c.id 
    WHERE t.creado_por = ? AND t.asignado_a = ?
    ORDER BY t.fecha_limite ASC, t.estado ASC
");
$stmt->execute([$user_id, $user_id]);
$tareas = $stmt->fetchAll();
$fecha_actual = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tareas Personales - Gestor de Tareas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/styles.css">
    <style>
        :root {
            --primary: #3b82f6;
            --light-blue: #e0f2fe;
            --purple-hover: #dbeafe;
            --soft-shadow: 0 10px 30px rgba(139, 92, 246, 0.12);
        }

        body {
            background: var(--light-blue);
            animation: fadeIn 0.8s ease-in-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .sidebar {
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            width: 280px;
            background: white;
            color: #333;
            padding-top: 20px;
            box-shadow: 4px 0 20px rgba(0,0,0,0.08);
            border-right: 1px solid #f3e8ff;
            animation: slideInLeft 0.6s ease-out;
        }

        @keyframes slideInLeft {
            from { transform: translateX(-100%); }
            to { transform: translateX(0); }
        }

        .sidebar .nav-link {
            color: #555;
            padding: 16px 24px;
            border-radius: 14px;
            margin: 10px 20px;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 14px;
            position: relative;
            overflow: hidden;
        }

        .sidebar .nav-link::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.6s;
        }

        .sidebar .nav-link:hover::before {
            left: 100%;
        }

        .sidebar .nav-link i {
            font-size: 1.4rem;
            width: 30px;
            text-align: center;
            color: #4dabf7;
            transition: all 0.3s;
        }

        .sidebar .nav-link:hover {
            background: var(--purple-hover);
            color: #1e40af;
            transform: translateX(12px) scale(1.02);
            box-shadow: var(--soft-shadow);
        }

        .sidebar .nav-link.active {
            background: var(--primary);
            color: white !important;
            transform: translateX(12px) scale(1.03);
            box-shadow: 0 8px 25px rgba(139, 92, 246, 0.4);
            font-weight: 600;
        }

        .sidebar .nav-link.active i {
            color: white;
            transform: rotate(10deg);
        }

        .sidebar .nav-link.text-danger:hover {
            background: #fee2e2;
            color: #dc2626 !important;
            transform: translateX(12px) scale(1.02);
        }

        .main-content {
            margin-left: 280px;
            padding: 30px;
            background: var(--light-blue);
            min-height: 100vh;
            animation: fadeIn 1s ease-in-out;
        }

        .task-card {
            border-left: 6px solid;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            background: white;
            border-radius: 16px;
            overflow: hidden;
            opacity: 0;
            transform: translateY(30px);
            animation: cardFadeIn 0.6s ease-out forwards;
        }

        @keyframes cardFadeIn {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .task-card:hover {
            transform: translateY(-10px) scale(1.02);
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            border-left-width: 8px;
        }

        .estado-pendiente { border-left-color: #fbbf24; }
        .estado-en_progreso { border-left-color: #0dcaf0; }
        .estado-completada { border-left-color: #16a34a; opacity: 0.95; }
        .estado-vencida { 
            border-left-color: #dc2626; 
            opacity: 0.9;
            background: linear-gradient(90deg, rgba(220, 38, 38, 0.08) 0%, transparent 100%);
        }

        .badge-prioridad {
            font-size: 0.8rem;
            padding: 0.4em 0.8em;
            font-weight: 600;
            border-radius: 50px;
        }

        .tarea-personal {
            border-left: 8px solid #8b5cf6 !important;
            background: linear-gradient(90deg, rgba(139,92,246,0.1) 0%, transparent 100%);
        }

        .tarea-personal::before {
            content: "PERSONAL";
            position: absolute;
            top: 12px;
            right: 12px;
            background: linear-gradient(135deg, #8b5cf6, #a78bfa);
            color: white;
            font-size: 0.7rem;
            padding: 5px 12px;
            border-radius: 50px;
            font-weight: bold;
            z-index: 1;
            box-shadow: 0 4px 10px rgba(139,92,246,0.3);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        .action-btn {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            transition: all 0.3s ease;
            box-shadow: 0 6px 20px rgba(0,0,0,0.15);
            border: none;
        }

        .action-btn:hover {
            transform: translateY(-6px) scale(1.1);
            box-shadow: 0 15px 30px rgba(0,0,0,0.25);
        }

        .btn-edit { background: #e9d5ff; color: #3b82f6; }
        .btn-complete { background: #d1fae5; color: #16a34a; }
        .btn-delete { background: #fee2e2; color: #dc3545; }
        .btn-completed { background: #f3f4f6; color: #6b7280; cursor: default; }
        .btn-locked { background: #fef3c7; color: #f59e0b; cursor: not-allowed; }
    </style>
</head>
<body>

    <!-- Sidebar -->
    <div class="sidebar">
        <div class="text-center mb-4">
            <div class="rounded-circle mx-auto d-inline-block overflow-hidden border border-4 border-primary shadow" style="width: 90px; height: 90px;">
                <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($nombre_usuario); ?>&background=3b82f6&color=fff&bold=true&size=90" 
                     alt="Perfil" class="w-100 h-100">
            </div>
            <h5 class="mt-3 mb-0 text-primary fw-bold"><?php echo htmlspecialchars($nombre_usuario); ?></h5>
            <small class="text-muted"><?php echo $is_admin ? '' : 'Usuario'; ?></small>
            <?php if ($is_admin): ?>
                <span class="badge bg-gradient bg-danger mt-2 px-3 py-2">ADMIN</span>
            <?php endif; ?>
        </div>
        <hr class="mx-4 opacity-25">
        <nav class="nav flex-column px-3">
            <a href="dashboard.php" class="nav-link">
                <i class="bi bi-house-door-fill"></i> Inicio
            </a>
            <a href="tareas_personales.php" class="nav-link active">
                <i class="bi bi-person-fill-lock"></i> Tareas Personales
            </a>
            <a href="crud/create_task.php" class="nav-link">
                <i class="bi bi-plus-circle-fill"></i> Nueva Tarea
            </a>
            <a href="logout.php" class="nav-link text-danger">
                <i class="bi bi-box-arrow-right"></i> Cerrar Sesión
            </a>
        </nav>
    </div>

    <!-- Contenido Principal -->
    <div class="main-content">
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center mb-5">
                <h1 class="display-6 fw-bold text-primary">
                    <i class="bi bi-person-fill-lock me-2"></i> Mis Tareas Personales
                </h1>
                <div class="badge bg-primary fs-5 px-4 py-3 rounded-pill shadow-sm">
                    <?php echo count($tareas); ?> tarea<?php echo count($tareas) !== 1 ? 's' : ''; ?>
                </div>
            </div>

            <!-- Filtros -->
            <div class="card mb-4 shadow-sm border-0">
                <div class="card-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold text-center d-block">Estado</label>
                            <select id="filtro_estado" class="form-select form-select-lg shadow-sm text-center d-block">
                                <option value="">Todos</option>
                                <option value="pendiente">Pendiente</option>
                                <option value="en_progreso">En Progreso</option>
                                <option value="completada">Completada</option>
                                <option value="vencida">Vencida</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold text-center d-block">Prioridad</label>
                            <select id="filtro_prioridad" class="form-select form-select-lg shadow-sm text-center d-block">
                                <option value="">Todas</option>
                                <option value="alta">Alta</option>
                                <option value="media">Media</option>
                                <option value="baja">Baja</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Lista de Tareas -->
            <div class="row" id="lista_tareas">
                <?php if (empty($tareas)): ?>
                    <div class="col-12">
                        <div class="text-center py-5">
                            <i class="bi bi-person-fill-lock display-1 opacity-25 text-primary"></i>
                            <h4 class="mt-4 text-muted fw-light">No tienes tareas personales</h4>
                            <p class="text-muted">Las tareas personales son aquellas que creas y te asignas a ti mismo</p>
                            <a href="crud/create_task.php" class="btn btn-primary btn-lg mt-4 px-5 shadow">
                                Crear tarea personal
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($tareas as $index => $tarea): 
                        $esta_vencida = false;
                        if ($tarea['fecha_limite'] && $tarea['estado'] != 'completada' && $tarea['fecha_limite'] < $fecha_actual) {
                            $esta_vencida = true;
                            $estado_visual = 'vencida';
                        } else {
                            $estado_visual = $tarea['estado'];
                        }
                    ?>
                        <div class="col-md-6 col-lg-4 mb-4 task-item" 
                             data-estado="<?php echo $esta_vencida ? 'vencida' : $tarea['estado']; ?>" 
                             data-prioridad="<?php echo $tarea['prioridad']; ?>"
                             style="animation-delay: <?php echo $index * 0.1; ?>s;">
                            <div class="card task-card estado-<?php echo $estado_visual; ?> <?php echo !$esta_vencida ? 'tarea-personal' : ''; ?> h-100">
                                <div class="card-body p-4 d-flex flex-column">
                                    <?php if ($esta_vencida): ?>
                                        <div class="alert alert-danger py-2 px-3 mb-3 d-flex align-items-center gap-2">
                                            <i class="bi bi-exclamation-triangle-fill"></i>
                                            <strong>TAREA VENCIDA</strong>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <h5 class="card-title mb-0 fw-bold text-dark"><?php echo htmlspecialchars($tarea['titulo']); ?></h5>
                                        <span class="badge bg-<?php 
                                            echo $tarea['prioridad'] == 'alta' ? 'danger' : 
                                                ($tarea['prioridad'] == 'media' ? 'warning' : 'success'); 
                                        ?> badge-prioridad shadow-sm">
                                            <?php echo ucfirst($tarea['prioridad']); ?>
                                        </span>
                                    </div>
                                    
                                    <?php if ($tarea['descripcion']): ?>
                                        <p class="text-muted small lh-lg">
                                            <?php echo htmlspecialchars(substr($tarea['descripcion'], 0, 100)) . (strlen($tarea['descripcion']) > 100 ? '...' : ''); ?>
                                        </p>
                                    <?php endif; ?>

                                    <div class="mt-auto pt-3">
                                        <div class="small text-muted mb-4">
                                            <div><strong>Estado:</strong> 
                                                <span class="badge bg-<?php 
                                                    if ($esta_vencida) {
                                                        echo 'danger';
                                                    } else {
                                                        echo $tarea['estado'] == 'pendiente' ? 'warning' : 
                                                            ($tarea['estado'] == 'en_progreso' ? 'info' : 'success');
                                                    }
                                                ?>">
                                                    <?php echo $esta_vencida ? 'Vencida' : ucfirst(str_replace('_', ' ', $tarea['estado'])); ?>
                                                </span>
                                            </div>
                                            <?php if ($tarea['fecha_limite']): ?>
                                                <div class="<?php echo $esta_vencida ? 'text-danger' : 'text-warning'; ?> fw-bold mt-2">
                                                    <i class="bi bi-calendar-<?php echo $esta_vencida ? 'x-fill' : 'event'; ?>"></i> 
                                                    Fecha límite: <?php echo date('d/m/Y', strtotime($tarea['fecha_limite'])); ?>
                                                    <?php if ($esta_vencida): ?>
                                                        <span class="badge bg-danger ms-1">VENCIDA</span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <!-- BOTONES CIRCULARES -->
                                        <div class="d-flex justify-content-center gap-3">
                                            <?php if (!$esta_vencida): ?>
                                                <a href="crud/edit_task.php?id=<?php echo $tarea['id']; ?>&return_to=tareas_personales" 
                                                   class="action-btn btn-edit" title="Editar tarea">
                                                    <i class="bi bi-pencil-square"></i>
                                                </a>
                                            <?php else: ?>
                                                <div class="action-btn btn-locked" title="No se puede editar - Tarea vencida">
                                                    <i class="bi bi-lock-fill"></i>
                                                </div>
                                            <?php endif; ?>

                                            <?php if (!$esta_vencida && $tarea['estado'] != 'completada'): ?>
                                                <a href="crud/mark_complete.php?id=<?php echo $tarea['id']; ?>&return_to=tareas_personales" 
                                                   class="action-btn btn-complete" title="Marcar como completada">
                                                    <i class="bi bi-check-circle-fill"></i>
                                                </a>
                                            <?php elseif ($tarea['estado'] == 'completada'): ?>
                                                <div class="action-btn btn-completed" title="Tarea completada">
                                                    <i class="bi bi-check2-all"></i>
                                                </div>
                                            <?php elseif ($esta_vencida): ?>
                                                <div class="action-btn btn-locked" title="No se puede completar - Tarea vencida">
                                                    <i class="bi bi-x-circle-fill"></i>
                                                </div>
                                            <?php endif; ?>

                                            <button type="button" 
                                                    class="action-btn btn-delete delete-task-btn" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#modalConfirmDelete"
                                                    data-task-id="<?php echo $tarea['id']; ?>"
                                                    data-return-to="tareas_personales"
                                                    title="Eliminar tarea personal">
                                                <i class="bi bi-trash-fill"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modal de confirmación de eliminación -->
    <div class="modal fade" id="modalConfirmDelete" tabindex="-1" aria-labelledby="modalConfirmDeleteLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="modalConfirmDeleteLabel">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>
                        ¿Eliminar tarea personal?
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center py-4">
                    <p class="fs-5 mb-1">Esta acción no se puede deshacer.</p>
                    <p class="text-muted">La tarea personal será eliminada permanentemente.</p>
                </div>
                <div class="modal-footer justify-content-center gap-4 pb-4 border-0">
                    <button type="button" class="btn btn-lg btn-outline-secondary px-5" data-bs-dismiss="modal">
                        Cancelar
                    </button>
                    <button type="button" class="btn btn-lg btn-danger px-5" id="btnConfirmDelete">
                        Sí, eliminar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.animationPlayState = 'running';
                }
            });
        }, { threshold: 0.1 });

        document.querySelectorAll('.task-card').forEach(card => {
            observer.observe(card);
        });

        document.getElementById('filtro_estado')?.addEventListener('change', filtrar);
        document.getElementById('filtro_prioridad')?.addEventListener('change', filtrar);

        function filtrar() {
            const estado = document.getElementById('filtro_estado')?.value.toLowerCase() || '';
            const prioridad = document.getElementById('filtro_prioridad')?.value.toLowerCase() || '';
            const items = document.querySelectorAll('.task-item');

            items.forEach((item, index) => {
                const itemEstado = item.dataset.estado.toLowerCase();
                const itemPrioridad = item.dataset.prioridad.toLowerCase();

                const mostrar = 
                    (!estado || itemEstado === estado) && 
                    (!prioridad || itemPrioridad === prioridad);

                if (mostrar) {
                    item.style.display = '';
                    item.style.animation = `cardFadeIn 0.6s ease-out forwards`;
                    item.style.animationDelay = `${index * 0.05}s`;
                } else {
                    item.style.display = 'none';
                }
            });
        }

        // Modal de eliminación
        let deleteUrl = '';

        document.querySelectorAll('.delete-task-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const taskId = this.getAttribute('data-task-id');
                const returnTo = this.getAttribute('data-return-to') || 'dashboard';
                deleteUrl = `crud/delete_task.php?id=${taskId}&return_to=${returnTo}`;
            });
        });

        document.getElementById('btnConfirmDelete')?.addEventListener('click', function() {
            if (deleteUrl) {
                window.location.href = deleteUrl;
            }
        });
    </script>
</body>
</html>