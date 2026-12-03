document.addEventListener("DOMContentLoaded", () => {
    const wrap = document.getElementById("fxUserMenuWrap");
    const btn = document.getElementById("fxUserPillBtn");
    const dropdown = document.getElementById("fxUserDropdown");

    if (!wrap || !btn || !dropdown) return;

    function abrirMenu() {
        dropdown.hidden = false;
        wrap.classList.add("open");
        btn.setAttribute("aria-expanded", "true");
    }

    function cerrarMenu(devolverFoco = false) {
        if (dropdown.hidden) return;
        dropdown.hidden = true;
        wrap.classList.remove("open");
        btn.setAttribute("aria-expanded", "false");
        if (devolverFoco) {
            btn.focus();
        }
    }

    btn.addEventListener("click", (event) => {
        event.stopPropagation();
        if (dropdown.hidden) {
            abrirMenu();
        } else {
            cerrarMenu(false);
        }
    });

    document.addEventListener("click", (event) => {
        if (!wrap.contains(event.target)) {
            cerrarMenu(false);
        }
    });

    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape" && !dropdown.hidden) {
            cerrarMenu(true);
        }
    });
});