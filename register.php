<?php
require_once 'includes/db.php';

$mensaje = '';
$tipo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim($_POST['nombre']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];

    if (empty($nombre) || empty($email) || empty($password)) {
        $mensaje = "Todos los campos son obligatorios.";
        $tipo = "danger";
    } elseif ($password !== $confirm) {
        $mensaje = "Las contraseñas no coinciden.";
        $tipo = "danger";
    } elseif (strlen($password) < 6) {
        $mensaje = "La contraseña debe tener al menos 6 caracteres.";
        $tipo = "danger";
    } else {
        $stmt = $pdo->prepare("SELECT id FROM Usuario WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $mensaje = "Este email ya está registrado.";
            $tipo = "danger";
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO Usuario (nombre, email, password, rol) VALUES (?, ?, ?, 'user')");
            $stmt->execute([$nombre, $email, $hashed]);
            $mensaje = "¡Registro exitoso! Ya puedes iniciar sesión.";
            $tipo = "success";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(to bottom, #e3f2fd, #bbdefb); min-height: 100vh; display: flex; align-items: center; }
        .card { max-width: 420px; margin: auto; border-radius: 12px; box-shadow: 0 8px 25px rgba(0,0,0,0.1); }
        .btn-primary { background-color: #0d6efd; border-radius: 8px; padding: 0.75rem; font-weight: 600; }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="card-body p-5">
                <h3 class="text-center mb-4">Crear Cuenta</h3>
                <?php if ($mensaje): ?>
                    <div class="alert alert-<?php echo $tipo; ?>"><?php echo $mensaje; ?></div>
                <?php endif; ?>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Nombre</label>
                        <input type="text" name="nombre" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Contraseña</label>
                        <input type="password" name="password" class="form-control" required minlength="6">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirmar contraseña</label>
                        <input type="password" name="confirm_password" class="form-control" required minlength="6">
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Registrarse</button>
                </form>
                <div class="text-center mt-3">
                    <small>¿Ya tienes cuenta? <a href="login.php">Inicia sesión</a></small>
                </div>
            </div>
        </div>
    </div>
</body>
</html>