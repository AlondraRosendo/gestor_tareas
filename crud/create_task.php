<?php
session_start();
require_once '../includes/db.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require '../PHPMailer/src/Exception.php';
require '../PHPMailer/src/PHPMailer.php';
require '../PHPMailer/src/SMTP.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$is_admin = ($_SESSION['rol'] ?? 'user') === 'admin';

// Obtener usuarios solo si es admin
$users = [];
if ($is_admin) {
    $users_stmt = $pdo->query("SELECT id, nombre, email FROM Usuario ORDER BY nombre");
    $users = $users_stmt->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titulo = trim($_POST['titulo']);
    $descripcion = $_POST['descripcion'];
    $estado = $_POST['estado'];
    $prioridad = $_POST['prioridad'];
    $fecha_limite = $_POST['fecha_limite'] ?: null;
    
    // Obtener usuarios asignados (puede ser array si es admin, o solo el user_id si es usuario normal)
    $usuarios_asignados = [];
    if ($is_admin && !empty($_POST['asignados'])) {
        $usuarios_asignados = $_POST['asignados']; // Array de IDs
    } else {
        $usuarios_asignados = [$user_id]; // Solo el usuario actual
    }

    if (empty($titulo)) {
        $error = "El título es obligatorio.";
    } elseif ($fecha_limite && $fecha_limite < date('Y-m-d')) {
        $error = "La fecha límite no puede ser anterior a hoy.";
    } elseif (empty($usuarios_asignados)) {
        $error = "Debes asignar la tarea al menos a un usuario.";
    } else {
        try {
            // Iniciar transacción
            $pdo->beginTransaction();
            
            // Insertar la tarea (asignado_a se mantiene para compatibilidad, usamos el primero del array)
            $primer_asignado = $usuarios_asignados[0];
            $stmt = $pdo->prepare("INSERT INTO Tarea (titulo, descripcion, estado, prioridad, fecha_limite, asignado_a, creado_por) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$titulo, $descripcion, $estado, $prioridad, $fecha_limite, $primer_asignado, $user_id]);
            
            $tarea_id = $pdo->lastInsertId();

            // Insertar asignaciones múltiples
            $stmt_asignacion = $pdo->prepare("INSERT INTO Tarea_Asignacion (tarea_id, usuario_id) VALUES (?, ?)");
            foreach ($usuarios_asignados as $usuario_id_asignado) {
                $stmt_asignacion->execute([$tarea_id, $usuario_id_asignado]);
            }

            // Commit de la transacción
            $pdo->commit();

            // === ENVIAR CORREOS A TODOS LOS USUARIOS ASIGNADOS ===
            $emails_enviados = 0;
            foreach ($usuarios_asignados as $usuario_asignado_id) {
                // No enviar correo si el usuario asignado es el creador
                if ($usuario_asignado_id == $user_id) {
                    continue;
                }

                // Buscar info del usuario
                $stmt = $pdo->prepare("SELECT nombre, email FROM Usuario WHERE id = ?");
                $stmt->execute([$usuario_asignado_id]);
                $usuario_asignado = $stmt->fetch();

                if ($usuario_asignado && !empty($usuario_asignado['email'])) {
                    $nombre_asignado = $usuario_asignado['nombre'];
                    $email_destino = $usuario_asignado['email'];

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

                        // Si hay múltiples asignados, mencionarlo
                        $otros_asignados = '';
                        if (count($usuarios_asignados) > 1) {
                            $otros_asignados = '<p style="color:#666;"><em>Esta tarea fue asignada a ' . count($usuarios_asignados) . ' personas.</em></p>';
                        }

                        $mail->isHTML(true);
                        $mail->Subject = "Nueva tarea asignada: $titulo";
                        $mail->Body    = '
                        <html>
                        <body style="font-family: Arial, sans-serif; background: #f8f9fa; padding: 30px;">
                            <div style="max-width: 600px; margin: auto; background: white; padding: 40px; border-radius: 16px; text-align: center; box-shadow: 0 15px 35px rgba(0,0,0,0.1);">
                                <h2 style="color: #0d6efd;">Nueva Tarea Asignada</h2>
                                <p style="font-size: 18px;">Hola <strong>' . htmlspecialchars($nombre_asignado) . '</strong>,</p>
                                <p>Se te ha asignado una nueva tarea:</p>
                                <div style="background: #e3f2fd; padding: 20px; border-radius: 12px; margin: 20px 0;">
                                    <h3 style="margin: 0 0 10px 0; color: #0d6efd;">' . htmlspecialchars($titulo) . '</h3>
                                    <p><strong>Prioridad:</strong> ' . ucfirst($prioridad) . '</p>
                                    <p><strong>Fecha límite:</strong> ' . ($fecha_limite ? date('d/m/Y', strtotime($fecha_limite)) : 'Sin fecha') . '</p>
                                </div>
                                ' . $otros_asignados . '
                                <a href="' . (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME'], 2) . '/login.php" 
   style="background:#0d6efd;color:white;padding:18px 40px;text-decoration:none;border-radius:12px;font-size:18px;display:inline-block;margin:20px 0;">
    Iniciar sesión para ver la tarea
</a>
                                <p style="color:#666;">¡Éxito con tu trabajo!</p>
                                <hr style="margin:40px 0;border:none;border-top:1px solid #eee">
                                <small style="color:#999">Gestor de Tareas © 2025</small>
                            </div>
                        </body>
                        </html>';

                        $mail->send();
                        $emails_enviados++;
                    } catch (Exception $e) {
                        error_log("Error enviando notificación de tarea a $email_destino: " . $mail->ErrorInfo);
                    }
                }
            }

            $mensaje_exito = "Tarea creada correctamente";
            if ($emails_enviados > 0) {
                $mensaje_exito .= " y se enviaron $emails_enviados notificaciones";
            }
            
            header("Location: ../dashboard.php?success=" . urlencode($mensaje_exito));
            exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "Error al crear tarea: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nueva Tarea</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../css/styles.css">
    <style>
        body { background: linear-gradient(to bottom, #e3f2fd, #bbdefb); min-height: 100vh; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .card { max-width: 500px; margin: 2rem auto; border-radius: 12px; box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1); }
        .form-control, .form-select { border-radius: 8px; padding: 0.65rem 1rem; }
        .btn-primary { background-color: #0d6efd; border: none; border-radius: 8px; padding: 0.75rem; font-weight: 600; }
        .btn-secondary { border-radius: 8px; }
        
        /* Estilo para selector múltiple */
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
        .user-checkbox:hover {
            background: #e9ecef;
        }
        .user-checkbox input[type="checkbox"] {
            margin-right: 10px;
            cursor: pointer;
        }
        .user-checkbox label {
            cursor: pointer;
            margin: 0;
            display: flex;
            align-items: center;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="card-body p-4">
                <h3 class="text-center mb-4">Nueva Tarea</h3>

                <?php if (isset($error)): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>

                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Título *</label>
                        <input type="text" name="titulo" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Descripción</label>
                        <textarea name="descripcion" class="form-control" rows="3"></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Estado</label>
                            <select name="estado" class="form-select" required>
                                <option value="pendiente">Pendiente</option>
                                <option value="en_progreso">En Progreso</option>
                                
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Prioridad</label>
                            <select name="prioridad" class="form-select" required>
                                <option value="alta">Alta</option>
                                <option value="media" selected>Media</option>
                                <option value="baja">Baja</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Fecha Límite</label>
                        <input type="date" name="fecha_limite" class="form-control" 
                               min="<?php echo date('Y-m-d'); ?>">
                    </div>

                    <?php if ($is_admin): ?>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Asignar a (selecciona uno o más usuarios) *</label>
                            <div class="user-select-container">
                                <?php foreach ($users as $user): ?>
                                    <div class="user-checkbox">
                                        <label>
                                            <input type="checkbox" name="asignados[]" value="<?php echo $user['id']; ?>">
                                            <span><?php echo htmlspecialchars($user['nombre']); ?></span>
                                            <small class="text-muted ms-2">(<?php echo htmlspecialchars($user['email']); ?>)</small>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <small class="text-muted d-block mt-2">
                                <i class="bi bi-info-circle"></i> Puedes seleccionar múltiples usuarios
                            </small>
                        </div>
                    <?php else: ?>
                        <input type="hidden" name="asignados[]" value="<?php echo $user_id; ?>">
                        <small class="text-muted d-block mb-3">
                            La tarea se asignará a ti automáticamente.
                        </small>
                    <?php endif; ?>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill">Crear Tarea</button>
                        <a href="../dashboard.php" class="btn btn-secondary flex-fill">Cancelar</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Mostrar contador de usuarios seleccionados
        const checkboxes = document.querySelectorAll('input[name="asignados[]"]');
        const label = document.querySelector('.user-select-container').previousElementSibling;
        
        checkboxes.forEach(cb => {
            cb.addEventListener('change', () => {
                const checked = document.querySelectorAll('input[name="asignados[]"]:checked').length;
                if (checked > 0) {
                    label.innerHTML = `Asignar a (selecciona uno o más usuarios) * <span class="badge bg-primary">${checked} seleccionado${checked !== 1 ? 's' : ''}</span>`;
                } else {
                    label.innerHTML = 'Asignar a (selecciona uno o más usuarios) *';
                }
            });
        });
    </script>
</body>
</html>