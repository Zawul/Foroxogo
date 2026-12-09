document.addEventListener('DOMContentLoaded', () => {
    const checkAll = document.getElementById('admCheckAll');
    const rowChecks = Array.from(document.querySelectorAll('.adm-row-check'));
    const bulkForm = document.getElementById('admBulkForm');
    const bulkCount = document.getElementById('admBulkCount');
    const bulkIdsBox = document.getElementById('admBulkHiddenIds');
    const bulkSubAcc = document.getElementById('admBulkSubAcc');
    const bulkRol = document.getElementById('admBulkRol');
    const selectRolMasivo = document.getElementById('admSelectRolMasivo');
    const btnBulkClear = document.getElementById('admBulkClear');

    if (!bulkForm || !rowChecks.length) return;

    function syncBulkBar() {
        const sel = rowChecks.filter((c) => c.checked).map((c) => c.value);
        if (bulkCount) bulkCount.textContent = String(sel.length);
        bulkForm.hidden = sel.length === 0;
        if (bulkIdsBox) {
            bulkIdsBox.innerHTML = '';
            sel.forEach((id) => {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = 'usuario_ids[]';
                inp.value = id;
                bulkIdsBox.appendChild(inp);
            });
        }
    }

    if (checkAll) {
        checkAll.addEventListener('change', () => {
            rowChecks.forEach((c) => { c.checked = checkAll.checked; });
            syncBulkBar();
        });
    }

    rowChecks.forEach((c) => c.addEventListener('change', syncBulkBar));

    document.querySelectorAll('[data-bulk]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (bulkSubAcc) bulkSubAcc.value = btn.dataset.bulk;
            bulkForm.submit();
        });
    });

    if (selectRolMasivo) {
        selectRolMasivo.addEventListener('change', () => {
            if (!selectRolMasivo.value) return;
            if (bulkSubAcc) bulkSubAcc.value = 'rol';
            if (bulkRol) bulkRol.value = selectRolMasivo.value;
            bulkForm.submit();
        });
    }

    if (btnBulkClear) {
        btnBulkClear.addEventListener('click', () => {
            if (checkAll) checkAll.checked = false;
            rowChecks.forEach((c) => { c.checked = false; });
            syncBulkBar();
        });
    }
});