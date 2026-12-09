    document.addEventListener('DOMContentLoaded', () => {
        const formFiltros = document.getElementById('bsFormFiltros');
        if (!formFiltros) return;

        formFiltros.querySelectorAll('input[type="radio"], input[type="checkbox"]').forEach((el) => {
            el.addEventListener('change', () => {
                formFiltros.submit();
            });
        });
    });