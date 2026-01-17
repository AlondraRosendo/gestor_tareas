<?php
/**
 * SISTEMA DE NOTIFICACIONES AUTOMÁTICAS
 * 
 * Este archivo debe ejecutarse automáticamente cada día usando un cron job
 * Ejemplo de cron job (ejecutar todos los días a las 8:00 AM):
 * 0 8 * * * /usr/bin/php /ruta/a/tu/proyecto/enviar_notificaciones.php
 * 
 * O también puedes ejecutarlo manualmente visitando:
 * http://tudominio.com/enviar_notificaciones.php
 */

require_once 'includes/db.php';
require_once 'includes/config.php';  // ← NUEVO: Cargar configuración

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

// Configuración usando constantes de config.php
$dias_anticipacion = DIAS_ANTICIPACION_ALERTA;
$fecha_actual = date('Y-m-d');
$fecha_limite_alerta = date('Y-m-d', strtotime("+{$dias_anticipacion} days"));

echo "=== SISTEMA DE NOTIFICACIONES AUTOMÁTICAS ===\n";
echo "Fecha actual: $fecha_actual\n";
echo "Buscando tareas que vencen hasta: $fecha_limite_alerta\n\n";

// Obtener todas las tareas próximas a vencer (NO completadas y NO vencidas)
$stmt = $pdo->prepare("
    SELECT t.*, 
           u.nombre AS asignado_nombre, 
           u.email AS asignado_email,
           c.nombre AS creador_nombre
    FROM Tarea t 
    INNER JOIN Usuario u ON t.asignado_a = u.id 
    LEFT JOIN Usuario c ON t.creado_por = c.id 
    WHERE t.fecha_limite BETWEEN ? AND ?
    AND t.estado != 'completada'
    AND t.fecha_limite >= ?
    AND u.email IS NOT NULL
    AND u.email != ''
    ORDER BY t.fecha_limite ASC, u.id
");
$stmt->execute([$fecha_actual, $fecha_limite_alerta, $fecha_actual]);
$tareas = $stmt->fetchAll();

if (empty($tareas)) {
    echo "No hay tareas próximas a vencer. No se enviaron notificaciones.\n";
    exit;
}

echo "Encontradas " . count($tareas) . " tareas próximas a vencer.\n\n";

// Agrupar tareas por usuario
$tareas_por_usuario = [];
foreach ($tareas as $tarea) {
    $user_id = $tarea['asignado_a'];
    if (!isset($tareas_por_usuario[$user_id])) {
        $tareas_por_usuario[$user_id] = [
            'nombre' => $tarea['asignado_nombre'],
            'email' => $tarea['asignado_email'],
            'tareas' => []
        ];
    }
    $tareas_por_usuario[$user_id]['tareas'][] = $tarea;
}

// Enviar un email a cada usuario con todas sus tareas próximas a vencer
$emails_enviados = 0;
$emails_fallidos = 0;

foreach ($tareas_por_usuario as $user_id => $datos) {
    $nombre_usuario = $datos['nombre'];
    $email_usuario = $datos['email'];
    $tareas_usuario = $datos['tareas'];
    
    echo "Enviando notificación a: $nombre_usuario ($email_usuario)\n";
    echo "  - Tareas a notificar: " . count($tareas_usuario) . "\n";
    
    // Construir lista de tareas en HTML
    $lista_tareas_html = '';
    foreach ($tareas_usuario as $tarea) {
        $fecha_limite = new DateTime($tarea['fecha_limite']);
        $fecha_hoy = new DateTime();
        $fecha_hoy->setTime(0, 0, 0);
        $fecha_limite->setTime(0, 0, 0);
        $dias_restantes = $fecha_hoy->diff($fecha_limite)->days;
        
        // Determinar color y mensaje según urgencia
        if ($dias_restantes === 0) {
            $color_urgencia = '#dc2626';
            $texto_urgencia = '¡VENCE HOY!';
        } elseif ($dias_restantes === 1) {
            $color_urgencia = '#f59e0b';
            $texto_urgencia = 'Vence mañana';
        } else {
            $color_urgencia = '#3b82f6';
            $texto_urgencia = "Vence en $dias_restantes días";
        }
        
        // Color de prioridad
        $color_prioridad = $tarea['prioridad'] == 'alta' ? '#dc2626' : 
                          ($tarea['prioridad'] == 'media' ? '#f59e0b' : '#16a34a');
        
        $lista_tareas_html .= '
        <div style="background: white; padding: 20px; border-radius: 12px; margin-bottom: 15px; border-left: 5px solid ' . $color_urgencia . '; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
            <h3 style="margin: 0 0 10px 0; color: #1f2937; font-size: 18px;">' . htmlspecialchars($tarea['titulo']) . '</h3>
            <p style="margin: 0 0 10px 0; color: #6b7280; font-size: 14px;">' . 
                (strlen($tarea['descripcion']) > 150 ? htmlspecialchars(substr($tarea['descripcion'], 0, 150)) . '...' : htmlspecialchars($tarea['descripcion'])) . 
            '</p>
            <div style="display: flex; gap: 15px; flex-wrap: wrap; margin-top: 15px;">
                <span style="background: ' . $color_urgencia . '; color: white; padding: 8px 15px; border-radius: 20px; font-size: 13px; font-weight: bold;">
                    ⏰ ' . $texto_urgencia . '
                </span>
                <span style="background: ' . $color_prioridad . '; color: white; padding: 8px 15px; border-radius: 20px; font-size: 13px; font-weight: bold;">
                    🚩 Prioridad ' . ucfirst($tarea['prioridad']) . '
                </span>
                <span style="background: #e5e7eb; color: #374151; padding: 8px 15px; border-radius: 20px; font-size: 13px;">
                    📅 ' . date('d/m/Y', strtotime($tarea['fecha_limite'])) . '
                </span>
            </div>
        </div>';
    }
    
    // Crear y enviar email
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
        
        // Remitente y destinatario
        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME . ' - Recordatorio');
        $mail->addAddress($email_usuario, $nombre_usuario);
        $mail->addReplyTo(SMTP_REPLY_TO, 'Soporte');
        
        // Contenido del email
        $mail->isHTML(true);
        $mail->Subject = '⏰ Recordatorio: Tienes ' . count($tareas_usuario) . ' tarea' . (count($tareas_usuario) !== 1 ? 's' : '') . ' próxima' . (count($tareas_usuario) !== 1 ? 's' : '') . ' a vencer';
        
        $mail->Body = '
        <!DOCTYPE html>
        <html lang="es">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
        </head>
        <body style="font-family: Arial, sans-serif; background: #f3f4f6; padding: 0; margin: 0;">
            <div style="max-width: 650px; margin: 30px auto; background: white; border-radius: 20px; overflow: hidden; box-shadow: 0 10px 40px rgba(0,0,0,0.1);">
                <!-- Header -->
                <div style="background: linear-gradient(135deg, #f59e0b 0%, #ef4444 100%); padding: 40px 30px; text-align: center;">
                    <div style="font-size: 60px; margin-bottom: 10px;">⏰</div>
                    <h1 style="color: white; margin: 0; font-size: 28px; font-weight: bold;">Recordatorio de Tareas</h1>
                    <p style="color: rgba(255,255,255,0.9); margin: 10px 0 0 0; font-size: 16px;">Tienes tareas próximas a vencer</p>
                </div>
                
                <!-- Content -->
                <div style="padding: 40px 30px;">
                    <p style="font-size: 18px; color: #1f2937; margin: 0 0 10px 0;">Hola <strong>' . htmlspecialchars($nombre_usuario) . '</strong>,</p>
                    <p style="font-size: 16px; color: #6b7280; margin: 0 0 30px 0; line-height: 1.6;">
                        Te recordamos que tienes <strong style="color: #ef4444;">' . count($tareas_usuario) . ' tarea' . (count($tareas_usuario) !== 1 ? 's' : '') . '</strong> próxima' . (count($tareas_usuario) !== 1 ? 's' : '') . ' a vencer en los próximos días. ¡No dejes que se te pasen!
                    </p>
                    
                    <!-- Lista de tareas -->
                    <div style="background: #f9fafb; padding: 20px; border-radius: 12px; margin-bottom: 30px;">
                        ' . $lista_tareas_html . '
                    </div>
                    
                    <!-- Call to Action -->
                    <div style="text-align: center; margin: 30px 0;">
                        <a href="' . APP_URL . '/login.php" 
                           style="background: linear-gradient(135deg, #3b82f6, #1d4ed8); 
                                  color: white; 
                                  padding: 18px 40px; 
                                  text-decoration: none; 
                                  border-radius: 12px; 
                                  font-size: 18px; 
                                  font-weight: bold;
                                  display: inline-block;
                                  box-shadow: 0 4px 15px rgba(59, 130, 246, 0.4);">
                            🚀 Ver mis tareas
                        </a>
                    </div>
                    
                    <p style="color: #9ca3af; font-size: 14px; margin: 30px 0 0 0; text-align: center; line-height: 1.6;">
                        💡 <strong>Consejo:</strong> Revisa regularmente tus tareas para mantener todo bajo control.
                    </p>
                </div>
                
                <!-- Footer -->
                <div style="background: #f9fafb; padding: 30px; text-align: center; border-top: 1px solid #e5e7eb;">
                    <p style="color: #6b7280; font-size: 14px; margin: 0 0 10px 0;">
                        Este es un recordatorio automático de ' . APP_NAME . '
                    </p>
                    <p style="color: #9ca3af; font-size: 12px; margin: 0;">
                        ' . APP_NAME . ' © ' . date('Y') . ' | Todos los derechos reservados
                    </p>
                </div>
            </div>
        </body>
        </html>';
        
        // Enviar
        $mail->send();
        echo "  ✓ Email enviado exitosamente\n\n";
        $emails_enviados++;
        
        // Registrar en base de datos (opcional - crear tabla de logs)
        try {
            $stmt_log = $pdo->prepare("
                INSERT INTO notificaciones_log (usuario_id, tipo, fecha_envio, tareas_notificadas) 
                VALUES (?, 'email_recordatorio', NOW(), ?)
            ");
            $stmt_log->execute([$user_id, count($tareas_usuario)]);
        } catch (PDOException $e) {
            // Si la tabla no existe, simplemente continuamos
            echo "  ⚠ No se pudo registrar en log (tabla no existe)\n";
        }
        
    } catch (Exception $e) {
        echo "  ✗ Error al enviar email: {$mail->ErrorInfo}\n\n";
        $emails_fallidos++;
    }
}

// Resumen final
echo "\n=== RESUMEN ===\n";
echo "Total de usuarios notificados: " . count($tareas_por_usuario) . "\n";
echo "Emails enviados exitosamente: $emails_enviados\n";
echo "Emails fallidos: $emails_fallidos\n";
echo "Fecha de ejecución: " . date('Y-m-d H:i:s') . "\n";
echo "================\n";
?>