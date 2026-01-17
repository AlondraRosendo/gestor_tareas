<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || !isset($_GET['id'])) {
    header("Location: ../dashboard.php");
    exit;
}

$task_id = (int)$_GET['id'];
$user_id = $_SESSION['user_id'];

// Verificar que el usuario esté asignado a la tarea
$stmt = $pdo->prepare("SELECT estado FROM Tarea WHERE id = ? AND asignado_a = ?");
$stmt->execute([$task_id, $user_id]);
$tarea = $stmt->fetch();

if ($tarea && $tarea['estado'] != 'completada') {
    $update = $pdo->prepare("UPDATE Tarea SET estado = 'completada' WHERE id = ?");
    $update->execute([$task_id]);
}

// Redirigir a la página de origen
$return_to = $_GET['return_to'] ?? 'dashboard';
$redirect = ($return_to === 'tareas_personales') ? '../tareas_personales.php' : '../dashboard.php';
header("Location: $redirect?success=Tarea marcada como completada");
exit;
?>