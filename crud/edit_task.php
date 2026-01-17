<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/config.php';  // ← NUEVO: Cargar configuración

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if (!isset($_GET['id'])) {
    header("Location: ../dashboard.php");
    exit;
}

$task_id = (int)$_GET['id'];
$user_id = $_SESSION['user_id'];
$is_admin = ($_SESSION['rol'] ?? 'user') === 'admin';

// Verificar permiso
$stmt = $pdo->prepare("SELECT * FROM Tarea WHERE id = ?");
$stmt->execute([$task_id]);
$tarea = $stmt->fetch();

if (!$tarea) {
    header("Location: ../dashboard.php");
    exit;
}

$stmt_permiso = $pdo->prepare("
    SELECT COUNT(*) FROM Tarea_Asignacion 
    WHERE tarea_id = ? AND usuario_id = ?
");
$stmt_permiso->execute([$task_id, $user_id]);
$esta_asignado = $stmt_permiso->fetchColumn() > 0;

if (!$is_admin && !$esta_asignado && $tarea['creado_por'] != $user_id) {
    header("Location: ../dashboard.php");
    exit;
}

// Usuarios asignados actuales
$stmt_asignados = $pdo->prepare("SELECT usuario_id FROM Tarea_Asignacion WHERE tarea_id = ?");
$stmt_asignados->execute([$task_id]);
$asignados_actuales = $stmt_asignados->fetchAll(PDO::FETCH_COLUMN);

$users = [];
if ($is_admin) {
    $users_stmt = $pdo->query("SELECT id, nombre, email FROM Usuario ORDER BY nombre");
    $users = $users_stmt->fetchAll();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titulo = trim($_POST['titulo'] ?? '');
    $descripcion = $_POST['descripcion'] ?? '';
    $estado = $_POST['estado'] ?? 'pendiente';
    $prioridad = $_POST['prioridad'] ?? 'media';
    $fecha_limite = !empty($_POST['fecha_limite']) ? $_POST['fecha_limite'] : null;
    
    $usuarios_asignados = [];
    if ($is_admin && !empty($_POST['asignados'])) {
        $usuarios_asignados = array_map('intval', $_POST['asignados']);
    } else {
        $usuarios_asignados = $asignados_actuales;
    }

    if (empty($titulo)) {
        $error = "El título es obligatorio.";
    } elseif ($fecha_limite && $fecha_limite < date('Y-m-d')) {
        $error = "La fecha límite no puede ser anterior a hoy.";
    } elseif (empty($usuarios_asignados)) {
        $error = "Debes asignar la tarea al menos a un usuario.";
    } else {
        try {
            $pdo->beginTransaction();
            
            $primer_asignado = $usuarios_asignados[0];
            $stmt = $pdo->prepare("
                UPDATE Tarea 
                SET titulo = ?, descripcion = ?, estado = ?, prioridad = ?, fecha_limite = ?, asignado_a = ? 
                WHERE id = ?
            ");
            $stmt->execute([$titulo, $descripcion, $estado, $prioridad, $fecha_limite, $primer_asignado, $task_id]);

            $stmt_delete = $pdo->prepare("DELETE FROM Tarea_Asignacion WHERE tarea_id = ?");
            $stmt_delete->execute([$task_id]);

            $stmt_insert = $pdo->prepare("INSERT INTO Tarea_Asignacion (tarea_id, usuario_id) VALUES (?, ?)");
            foreach ($usuarios_asignados as $uid) {
                $stmt_insert->execute([$task_id, $uid]);
            }

            $pdo->commit();

            // ========================================
            // ENVÍO DE CORREOS - USANDO CONFIGURACIÓN
            // ========================================
            $nuevos_asignados = array_diff($usuarios_asignados, $asignados_actuales);
            
            foreach ($nuevos_asignados as $nuevo_asignado_id) {
                if ($nuevo_asignado_id == $user_id) continue;

                $stmt_user = $pdo->prepare("SELECT nombre, email FROM Usuario WHERE id = ?");
                $stmt_user->execute([$nuevo_asignado_id]);
                $usuario = $stmt_user->fetch();

                if ($usuario && $usuario['email']) {
                    $mail = new PHPMailer(true);
                    try {
                        // ✅ CONFIGURACIÓN SMTP DESDE config.php
                        $mail->isSMTP();
                        $mail->Host       = SMTP_HOST;
                        $mail->SMTPAuth   = true;
                        $mail->Username   = SMTP_USERNAME;
                        $mail->Password   = SMTP_PASSWORD;
                        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                        $mail->Port       = SMTP_PORT;
                        $mail->CharSet    = 'UTF-8';

                        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
                        $mail->addAddress($usuario['email']);
                        $mail->addReplyTo(SMTP_REPLY_TO, 'Soporte');

                        $mail->isHTML(true);
                        $mail->Subject = "Te han asignado a una tarea: $titulo";
                        $mail->Body    = '
                        <html>
                        <body style="font-family: Arial, sans-serif; background: #f8f9fa; padding: 30px;">
                            <div style="max-width: 600px; margin: auto; background: white; padding: 40px; border-radius: 16px; text-align: center; box-shadow: 0 15px 35px rgba(0,0,0,0.1);">
                                <h2 style="color: #0d6efd;">Te han asignado a una tarea</h2>
                                <p style="font-size: 18px;">Hola <strong>' . htmlspecialchars($usuario['nombre']) . '</strong>,</p>
                                <p>Se te ha asignado a la tarea:</p>
                                <div style="background: #e3f2fd; padding: 20px; border-radius: 12px; margin: 20px 0;">
                                    <h3 style="margin: 0 0 10px 0; color: #0d6efd;">' . htmlspecialchars($titulo) . '</h3>
                                    <p><strong>Prioridad:</strong> ' . ucfirst($prioridad) . '</p>
                                    <p><strong>Fecha límite:</strong> ' . ($fecha_limite ? date('d/m/Y', strtotime($fecha_limite)) : 'Sin fecha') . '</p>
                                </div>
                                <a href="' . (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/login.php" 
                                   style="background:#0d6efd;color:white;padding:18px 40px;text-decoration:none;border-radius:12px;font-size:18px;display:inline-block;margin:20px 0;">
                                    Iniciar sesión para ver la tarea
                                </a>
                                <p style="color:#666;">¡Éxito con tu trabajo!</p>
                                <hr style="margin:40px 0;border:none;border-top:1px solid #eee">
                                <small style="color:#999">' . APP_NAME . ' © ' . date('Y') . '</small>
                            </div>
                        </body>
                        </html>';

                        $mail->send();
                    } catch (Exception $e) {
                        error_log("Error enviando correo: " . $mail->ErrorInfo);
                    }
                }
            }

            // Redirección final respetando return_to
            $return_to = $_GET['return_to'] ?? 'dashboard';
            $redirect = ($return_to === 'tareas_personales') ? '../tareas_personales.php' : '../dashboard.php';
            header("Location: $redirect?success=Tarea actualizada correctamente");
            exit;

        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "Error al actualizar: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Tarea</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../css/styles.css">
    <style>
        body { background: linear-gradient(to bottom, #e3f2fd, #bbdefb); min-height: 100vh; }
        .card { max-width: 500px; margin: 2rem auto; border-radius: 12px; box-shadow: 0 8px 25px rgba(0,0,0,0.1); }
        .form-control, .form-select { border-radius: 8px; padding: 0.65rem 1rem; }
        .btn-primary, .btn-secondary { border-radius: 8px; padding: 0.75rem; font-weight: 600; }
        .user-select-container {
            max-height: 200px;
            overflow-y: auto;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 10px;
            background: #f8f9fa;
        }
        .user-checkbox {
            padding: 8px;
            margin: 4px 0;
            border-radius: 6px;
            transition: background 0.2s;
        }
        .user-checkbox:hover { background: #e9ecef; }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="card-body p-4">
                <h3 class="text-center mb-4">Editar Tarea</h3>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Título *</label>
                        <input type="text" name="titulo" class="form-control" value="<?php echo htmlspecialchars($tarea['titulo']); ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Descripción</label>
                        <textarea name="descripcion" class="form-control" rows="3"><?php echo htmlspecialchars($tarea['descripcion']); ?></textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Estado</label>
                            <select name="estado" class="form-select" required>
                                <option value="pendiente" <?php echo $tarea['estado'] === 'pendiente' ? 'selected' : ''; ?>>Pendiente</option>
                                <option value="en_progreso" <?php echo $tarea['estado'] === 'en_progreso' ? 'selected' : ''; ?>>En Progreso</option>
                                
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Prioridad</label>
                            <select name="prioridad" class="form-select" required>
                                <option value="alta" <?php echo $tarea['prioridad'] === 'alta' ? 'selected' : ''; ?>>Alta</option>
                                <option value="media" <?php echo $tarea['prioridad'] === 'media' ? 'selected' : ''; ?>>Media</option>
                                <option value="baja" <?php echo $tarea['prioridad'] === 'baja' ? 'selected' : ''; ?>>Baja</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Fecha Límite</label>
                        <input type="date" name="fecha_limite" class="form-control" 
                               value="<?php echo $tarea['fecha_limite'] ?? ''; ?>"
                               min="<?php echo date('Y-m-d'); ?>">
                    </div>

                    <?php if ($is_admin): ?>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Asignar a (selecciona uno o más usuarios) *</label>
                            <div class="user-select-container">
                                <?php foreach ($users as $user): ?>
                                    <div class="user-checkbox">
                                        <label>
                                            <input type="checkbox" name="asignados[]" value="<?php echo $user['id']; ?>"
                                                <?php echo in_array($user['id'], $asignados_actuales) ? 'checked' : ''; ?>>
                                            <?php echo htmlspecialchars($user['nombre']); ?>
                                            <small class="text-muted ms-2">(<?php echo htmlspecialchars($user['email']); ?>)</small>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Usuarios asignados:</label>
                            <div class="alert alert-info">
                                <?php
                                $stmt_nombres = $pdo->prepare("
                                    SELECT u.nombre FROM Usuario u
                                    INNER JOIN Tarea_Asignacion ta ON u.id = ta.usuario_id
                                    WHERE ta.tarea_id = ?
                                ");
                                $stmt_nombres->execute([$task_id]);
                                $nombres = $stmt_nombres->fetchAll(PDO::FETCH_COLUMN);
                                echo implode(', ', array_map('htmlspecialchars', $nombres)) ?: 'Ninguno';
                                ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary flex-fill">Actualizar Tarea</button>
                        <a href="<?php 
                            echo (isset($_GET['return_to']) && $_GET['return_to'] === 'tareas_personales') 
                                ? '../tareas_personales.php' 
                                : '../dashboard.php'; 
                        ?>" class="btn btn-secondary flex-fill">Cancelar</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        const checkboxes = document.querySelectorAll('input[name="asignados[]"]');
        const label = document.querySelector('.user-select-container')?.previousElementSibling;
        
        if (label) {
            const updateCount = () => {
                const count = document.querySelectorAll('input[name="asignados[]"]:checked').length;
                label.innerHTML = `Asignar a (selecciona uno o más usuarios) * ${count > 0 ? `<span class="badge bg-primary">${count} seleccionado${count !== 1 ? 's' : ''}</span>` : ''}`;
            };
            
            checkboxes.forEach(cb => cb.addEventListener('change', updateCount));
            updateCount(); // Inicial
        }
    </script>
</body>
</html>