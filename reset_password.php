<?php
require_once 'includes/db.php';

$token = $_GET['token'] ?? '';
$mensaje = '';
$tipo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];
    $token = $_POST['token'];

    if ($password !== $confirm) {
        $mensaje = "Las contraseñas no coinciden.";
        $tipo = "danger";
    } elseif (strlen($password) < 6) {
        $mensaje = "La contraseña debe tener al menos 6 caracteres.";
        $tipo = "danger";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE token = ? AND used = 0 AND expires_at > NOW()");
        $stmt->execute([$token]);
        $reset = $stmt->fetch();

        if ($reset) {
            $email = $reset['email'];
            $hashed = password_hash($password, PASSWORD_DEFAULT);

            // Actualizar contraseña
            $upd = $pdo->prepare("UPDATE Usuario SET password = ? WHERE email = ?");
            $upd->execute([$hashed, $email]);

            // Marcar token como usado
            $pdo->prepare("UPDATE password_resets SET used = 1 WHERE token = ?")->execute([$token]);

            $mensaje = "¡Contraseña actualizada! Ya puedes iniciar sesión.";
            $tipo = "success";
            $token = ''; // para ocultar el form
        } else {
            $mensaje = "Enlace inválido o expirado.";
            $tipo = "danger";
        }
    }
} else {
    // Verificar token al cargar
    if ($token) {
        $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE token = ? AND used = 0 AND expires_at > NOW()");
        $stmt->execute([$token]);
        if (!$stmt->fetch()) {
            $mensaje = "Enlace inválido o expirado.";
            $tipo = "danger";
            $token = '';
        }
    } else {
        header("Location: login.php");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Restablecer Contraseña</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(to bottom, #e3f2fd, #bbdefb); min-height: 100vh; display: flex; align-items: center; }
        .card { max-width: 420px; margin: auto; border-radius: 12px; box-shadow: 0 8px 25px rgba(0,0,0,0.1); }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="card-body p-5">
                <h3 class="text-center mb-4">Nueva Contraseña</h3>
                <?php if ($mensaje): ?>
                    <div class="alert alert-<?php echo $tipo; ?> text-center"><?php echo $mensaje; ?></div>
                <?php endif; ?>

                <?php if ($token && $tipo !== 'success'): ?>
                <form method="POST">
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                    <div class="mb-3">
                        <label class="form-label">Nueva contraseña</label>
                        <input type="password" name="password" class="form-control" required minlength="6">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirmar contraseña</label>
                        <input type="password" name="confirm_password" class="form-control" required minlength="6">
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Cambiar Contraseña</button>
                </form>
                <?php elseif ($tipo === 'success'): ?>
                    <div class="text-center">
                        <a href="login.php" class="btn btn-success">Ir al Login</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>