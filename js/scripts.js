// Filtros para la tabla de tareas
document.addEventListener('DOMContentLoaded', function() {
    const filtroEstado = document.getElementById('filtro_estado');
    const filtroPrioridad = document.getElementById('filtro_prioridad');
    const tabla = document.getElementById('tabla_tareas');

    if (filtroEstado && filtroPrioridad && tabla) {
        const filas = tabla.querySelectorAll('tbody tr');

        function filtrarTabla() {
            const estado = filtroEstado.value.toLowerCase();
            const prioridad = filtroPrioridad.value.toLowerCase();

            filas.forEach(fila => {
                const filaEstado = fila.dataset.estado.toLowerCase();
                const filaPrioridad = fila.dataset.prioridad.toLowerCase();

                const muestraEstado = !estado || filaEstado === estado;
                const muestraPrioridad = !prioridad || filaPrioridad === prioridad;

                fila.style.display = (muestraEstado && muestraPrioridad) ? '' : 'none';
            });
        }

        filtroEstado.addEventListener('change', filtrarTabla);
        filtroPrioridad.addEventListener('change', filtrarTabla);
    }
});

// Validaciones básicas en formularios (ej. fecha futura)
function validarFormulario(form) {
    const fechaLimite = form.querySelector('[name="fecha_limite"]');
    if (fechaLimite && fechaLimite.value) {
        const fecha = new Date(fechaLimite.value);
        const hoy = new Date();
        hoy.setHours(0, 0, 0, 0); // Ignorar hora
        if (fecha < hoy) {
            alert('La fecha límite debe ser futura.');
            return false;
        }
    }

    const titulo = form.querySelector('[name="titulo"]');
    if (titulo && titulo.value.trim().length < 3) {
        alert('El título debe tener al menos 3 caracteres.');
        return false;
    }

    return true;
}