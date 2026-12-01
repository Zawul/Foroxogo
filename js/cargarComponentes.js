document.addEventListener("DOMContentLoaded", () => {
    const siteHeader = document.getElementById("site-header");
    if (siteHeader) {
        const rutaActual = window.location.pathname;

        const esPaginaConBuscador = rutaActual.includes("juegos.html") || rutaActual.includes("publicaciones.html");

        const buscadorHeaderHTML = esPaginaConBuscador 
            ? `<div class="nav-search" style="flex: 1; max-width: 400px; margin: 0 30px;">
                    <input type="text" id="global-search" placeholder="Buscar..." style="width: 100%; background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 8px 12px; color: #E2E8F0; font-size: 0.9rem;">
               </div>`
            : `<div style="flex: 1;"></div>`;

        siteHeader.innerHTML = `
            <header class="navbar" style="background-color: #1A1D2B; border-bottom: 1px solid #2D3348; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center;">
                <div class="nav-brand" style="display: flex; align-items: center; gap: 20px;">
                    <a href="index.html" style="color: #06B6D4; font-size: 1.5rem; font-weight: 700; text-decoration: none;">ForoXogo</a>
                    <nav style="display: flex; gap: 15px;">
                        <a href="index.html" style="color: #E2E8F0; text-decoration: none;">Inicio</a>
                        <a href="juegos.html" style="color: #94A3B8; text-decoration: none;">Juegos</a>
                        <a href="publicaciones.html" style="color: #94A3B8; text-decoration: none;">Publicaciones</a>
                    </nav>
                </div>
                
                ${buscadorHeaderHTML}

                <div class="nav-auth" style="display: flex; gap: 10px; align-items: center;" id="nav-auth-container">
                </div>
            </header>
        `;

        const authContainer = document.getElementById("nav-auth-container");
        const usuarioActivo = JSON.parse(localStorage.getItem("usuario_activo"));

        if (usuarioActivo) {
            authContainer.innerHTML = `
                <a href="crear-publicacion.html" style="background-color: #8B5CF6; color: white; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-size: 0.9rem; font-weight: 600;">+ Publicar</a>
                <a href="perfil.html" style="color: #E2E8F0; text-decoration: none; font-weight: 600; margin-left: 5px;">👤 ${usuarioActivo.usuario}</a>
                <button id="btn-cerrar-sesion" style="background-color: transparent; border: 1px solid #ef4444; color: #ef4444; padding: 6px 12px; border-radius: 6px; cursor: pointer; font-size: 0.85rem; font-weight: 600; margin-left: 8px;">Cerrar sesión</button>
            `;

            const btnCerrarSesion = document.getElementById("btn-cerrar-sesion");
            if (btnCerrarSesion) {
                btnCerrarSesion.addEventListener("click", () => {
                    localStorage.removeItem("usuario_activo");
                    window.location.href = "index.html";
                });
            }
        } else {
            authContainer.innerHTML = `
                <a href="login.html" style="color: #E2E8F0; text-decoration: none; padding: 8px 14px;">Iniciar Sesión</a>
                <a href="registro.html" style="background-color: #8B5CF6; color: white; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-weight: 600;">Registrarse</a>
            `;
        }
    }

    const siteFooter = document.getElementById("site-footer");
    if (siteFooter) {
        siteFooter.innerHTML = `
            <footer style="text-align: center; padding: 20px; color: #94A3B8; border-top: 1px solid #2D3348; margin-top: 50px; font-size: 0.9rem;">
                <p>&copy; 2026 ForoXogo. Comunidad de videojuegos.</p>
            </footer>
        `;
    }
});