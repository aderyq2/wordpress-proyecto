(function() {
    function init(section) {
        if (!section || section.dataset.ruanaReady === '1') return;
        section.dataset.ruanaReady = '1';

        // Coloca aquí la lógica de inicialización para cada sección
    }

    // Ejecuta init en los elementos cuando el DOM esté listo
    document.addEventListener('DOMContentLoaded', function() {
        var sections = document.querySelectorAll('.tu-clase-de-seccion');
        sections.forEach(init);
    });
})();