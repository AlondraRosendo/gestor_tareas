<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || !isset($_GET['id'])) {
    header("Location: ../dashboard.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$task_id = (int)$_GET['id'];
$is_admin = ($_SESSION['rol'] ?? 'user') === 'admin';

// Verificar que la tarea exista
$stmt = $pdo->prepare("SELECT creado_por FROM Tarea WHERE id = ?");
$stmt->execute([$task_id]);
$tarea = $stmt->fetch();

if (!$tarea) {
    $return_to = $_GET['return_to'] ?? 'dashboard';
    $redirect = ($return_to === 'tareas_personales') ? '../tareas_personales.php' : '../dashboard.php';
    header("Location: $redirect?error=Tarea no encontrada");
    exit;
}

// REGLA FINAL: Admin puede borrar todo, usuario normal solo si es el creador
if ($is_admin || $tarea['creado_por'] == $user_id) {
    $stmt = $pdo->prepare("DELETE FROM Tarea WHERE id = ?");
    $stmt->execute([$task_id]);

    // Redirigir a la página de origen
    $return_to = $_GET['return_to'] ?? 'dashboard';
    $redirect = ($return_to === 'tareas_personales') ? '../tareas_personales.php' : '../dashboard.php';
    header("Location: $redirect?success=Tarea eliminada");
    exit;
} else {
    $return_to = $_GET['return_to'] ?? 'dashboard';
    $redirect = ($return_to === 'tareas_personales') ? '../tareas_personales.php' : '../dashboard.php';
    header("Location: $redirect?error=No tienes permiso para eliminar esta tarea");
    exit;
}