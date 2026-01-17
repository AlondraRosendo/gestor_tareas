<?php
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestor de Tareas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="css/styles.css">
</head>
<body>
    <!-- Sidebar -->
    <div class="d-flex">
        <div class="bg-dark text-white vh-100 p-3 position-fixed" style="width: 280px;">
            <div class="text-center mb-4">
                <img src="images/default-avatar.png" alt="Avatar" class="rounded-circle mb-2" width="80" height="80">
                <h5 class="mb-0"><?php echo htmlspecialchars($_SESSION['nombre']); ?></h5>
                <small class="text-muted"><?php echo htmlspecialchars($_SESSION['email'] ?? ''); ?></small>
            </div>
            <hr class="bg-light">
            <ul class="nav nav-pills flex-column">
                <li class="nav-item">
                    <a href="dashboard.php" class="nav-link text-white active">
                        <i class="bi bi-list-task"></i> Mis Tareas
                    </a>
                </li>
            </ul>
            <div class="mt-auto">
                <hr class="bg-light">
                <a href="logout.php" class="btn btn-outline-light w-100">
                    <i class="bi bi-box-arrow-right"></i> Cerrar Sesión
                </a>
            </div>
        </div>
        <!-- Contenido principal -->
        <div class="flex-grow-1" style="margin-left: 280px;">
            <div class="container-fluid p-4">