document.addEventListener("DOMContentLoaded", () => {

    const botonLogin = document.querySelector(".btn-login");
    if (botonLogin) {
        botonLogin.addEventListener("click", () => {
            window.location.href = "login.html";
        });
    }

    const botonRegistrar = document.querySelector(".btn-register");
    if (botonRegistrar) {
        botonRegistrar.addEventListener("click", () => {
            window.location.href = "registro.html";
        });
    }

    const botonCrear = document.querySelector(".btn-create");
    if (botonCrear) {
        botonCrear.addEventListener("click", (e) => {
            e.preventDefault();
            window.location.href = "crear-publicacion.html";
        });
    }

    const gameCards = document.querySelectorAll(".game-card");
    gameCards.forEach(card => {
        card.style.cursor = "pointer";
        card.addEventListener("click", () => {
            window.location.href = "juego.html";
        });
    });

    const posts = document.querySelectorAll(".post");
    posts.forEach(post => {
        const titleLink = post.querySelector("h3");
        if (titleLink) {
            titleLink.style.cursor = "pointer";
            titleLink.addEventListener("click", () => {
                window.location.href = "publicacion.html";
            });
        }
    });

});