<?php
require_once 'includes/db.php';
require_once 'includes/config.php';  // ← NUEVO: Cargar configuración

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

$mensaje = '';
$tipo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL);
    
    if (!$email) {
        $mensaje = "Ingresa un email válido.";
        $tipo = "danger";
    } else {
        $stmt = $pdo->prepare("SELECT id FROM Usuario WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            $token = bin2hex(random_bytes(32));
            $expires = date("Y-m-d H:i:s", time() + 900);

            $stmt = $pdo->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)");
            $stmt->execute([$email, $token, $expires]);

            $link = "http://$_SERVER[HTTP_HOST]" . dirname($_SERVER['SCRIPT_NAME']);
            $link = rtrim($link, '/') . '/reset_password.php?token=' . $token;

            $mail = new PHPMailer(true);
            
            try {
                // ✅ CONFIGURACIÓN SMTP DESDE config.php
                $mail->isSMTP();
                $mail->Host = SMTP_HOST;
                $mail->SMTPAuth = true;
                $mail->Username = SMTP_USERNAME;
                $mail->Password = SMTP_PASSWORD;
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port = SMTP_PORT;
                $mail->CharSet = 'UTF-8';
                
                $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
                $mail->addAddress($email);
                $mail->addReplyTo(SMTP_REPLY_TO, 'Soporte');

                $mail->isHTML(true);
                $mail->Subject = 'Recuperar contraseña - ' . APP_NAME;
                $mail->Body = '
                <html>
                <body style="font-family: Arial, sans-serif; background: #f8f9fa; padding: 30px;">
                    <div style="max-width: 600px; margin: auto; background: white; padding: 40px; border-radius: 16px; text-align: center; box-shadow: 0 15px 35px rgba(0,0,0,0.1);">
                        <h2 style="color: #0d6efd;">🔐 ' . APP_NAME . '</h2>
                        <h3>Recuperar Contraseña</h3>
                        <p style="font-size: 16px; color: #333;">Alguien solicitó cambiar tu contraseña. Si fuiste tú, haz clic en el botón:</p>
                        <a href="'.$link.'" style="background:#0d6efd;color:white;padding:18px 40px;text-decoration:none;border-radius:12px;font-size:18px;display:inline-block;margin:30px 0;">
                            🔑 Cambiar contraseña
                        </a>
                        <p style="color:#666;font-size:15px;">⏱️ Este enlace expira en <strong>15 minutos</strong></p>
                        <p style="color:#999;font-size:14px;">Si no solicitaste esto, ignora este correo.</p>
                        <hr style="margin:40px 0;border:none;border-top:1px solid #eee">
                        <small style="color:#999">© ' . date('Y') . ' ' . APP_NAME . '</small>
                    </div>
                </body>
                </html>';

                $mail->send();
                $mensaje = "✅ ¡Correo enviado! Revisa tu bandeja de entrada.";
                $tipo = "success";
                
            } catch (Exception $e) {
                $mensaje = "⚠️ Error al enviar el correo. Intenta de nuevo.";
                $tipo = "danger";
            }
            
        } else {
            $mensaje = "Si el correo está registrado, recibirás un enlace.";
            $tipo = "info";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar Contraseña</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(to bottom, #e3f2fd, #bbdefb); min-height: 100vh; display: flex; align-items: center; justify-content: center; }
        .card { max-width: 420px; width: 100%; border-radius: 16px; box-shadow: 0 10px 30px rgba(0,0,0,0.15); overflow: hidden; }
        .card-header { background: #0d6efd; color: white; padding: 1.5rem; text-align: center; }
        .btn-primary { background: #0d6efd; border: none; border-radius: 8px; padding: 0.8rem; font-weight: 600; }
    </style>
</head>
<body>
    <div class="card">
        <div class="card-header">
            <h4 class="mb-0">Recuperar Contraseña</h4>
        </div>
        <div class="card-body p-4">
            <?php if ($mensaje): ?>
                <div class="alert alert-<?php echo $tipo; ?> text-center">
                    <?php echo $mensaje; ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <label class="form-label">Correo Electrónico</label>
                    <input type="email" name="email" class="form-control form-control-lg" required 
                           placeholder="tucorreo@gmail.com" value="<?php echo $_POST['email'] ?? ''; ?>">
                </div>
                <button type="submit" class="btn btn-primary w-100">Enviar enlace</button>
            </form>

            <div class="text-center mt-4">
                <a href="login.php" class="text-decoration-none">Volver al login</a>
            </div>
        </div>
    </div>
</body>
</html>