document.addEventListener("DOMContentLoaded", () => {
    
    async function inicializarUsuarios() {
        try {
            if (!localStorage.getItem("usuarios_foroxogo")) {
                const response = await fetch("usuarios.json");
                if (!response.ok) throw new Error("No se pudo cargar el archivo de usuarios.");
                
                const usuarios = await response.json();
                localStorage.setItem("usuarios_foroxogo", JSON.stringify(usuarios));
            }
        } catch (error) {
            console.error("Error al cargar los usuarios:", error);
        }
    }

    inicializarUsuarios();

    async function inicializarComentarios() {
        try {
            if (!localStorage.getItem("comentarios_foroxogo")) {
                const response = await fetch("comentarios.json");
                if (!response.ok) throw new Error("No se pudo cargar el archivo de comentarios.json");
                
                const comentarios = await response.json();
                localStorage.setItem("comentarios_foroxogo", JSON.stringify(comentarios));
            }
        } catch (error) {
            console.error("Error al cargar los comentarios:", error);
        }
    }

    inicializarComentarios();

    async function inicializarPublicaciones() {
        try {
            if (!localStorage.getItem("publicaciones_foroxogo")) {
                const response = await fetch("publicaciones.json");
                if (!response.ok) throw new Error("No se pudo cargar el archivo de publicaciones.json");
                
                const publicaciones = await response.json();
                localStorage.setItem("publicaciones_foroxogo", JSON.stringify(publicaciones));
            }
        } catch (error) {
            console.error("Error al cargar las publicaciones:", error);
        }
    }

    inicializarPublicaciones();

    if (!localStorage.getItem("votos_foroxogo")) {
        localStorage.setItem("votos_foroxogo", JSON.stringify([]));
    }

    const loginForm = document.querySelector("form.auth-form");
    if (loginForm && window.location.pathname.includes("login.html")) {
        loginForm.addEventListener("submit", (e) => {
            e.preventDefault();

            const inputs = loginForm.querySelectorAll("input");
            const inputIdentificador = inputs[0].value.trim();
            const inputPassword = inputs[1].value.trim();

            const usuariosGuardados = JSON.parse(localStorage.getItem("usuarios_foroxogo")) || [];

            const usuarioEncontrado = usuariosGuardados.find(u => 
                (u.correo === inputIdentificador || u.usuario === inputIdentificador) && u.password === inputPassword
            );

            if (usuarioEncontrado) {
                localStorage.setItem("usuario_activo", JSON.stringify(usuarioEncontrado));
                window.location.href = "index.html";
            } else {
                window.location.href = "login.html?error=1";
            }
        });
    }

    const registroForm = document.querySelector("form.auth-form");
    if (registroForm && window.location.pathname.includes("registro.html")) {
        registroForm.addEventListener("submit", (e) => {
            e.preventDefault();

            const inputs = registroForm.querySelectorAll("input");
            const nuevoUsuario = inputs[0].value.trim();
            const nuevoCorreo = inputs[1].value.trim();
            const nuevaPassword = inputs[2].value.trim();
            const confirmarPassword = inputs[3] ? inputs[3].value.trim() : nuevaPassword;

            if (nuevaPassword !== confirmarPassword) {
                return;
            }

            let usuariosGuardados = JSON.parse(localStorage.getItem("usuarios_foroxogo")) || [];

            const existe = usuariosGuardados.some(u => u.correo === nuevoCorreo || u.usuario === nuevoUsuario);
            if (existe) {
                return;
            }

            const nuevoRegistro = {
                id: usuariosGuardados.length + 1,
                usuario: nuevoUsuario,
                correo: nuevoCorreo,
                password: nuevaPassword
            };

            usuariosGuardados.push(nuevoRegistro);
            localStorage.setItem("usuarios_foroxogo", JSON.stringify(usuariosGuardados));

            localStorage.setItem("usuario_activo", JSON.stringify(nuevoRegistro));
            window.location.href = "index.html";
        });
    }

    if (window.location.pathname.includes("crear-publicacion.html")) {
        const usuarioActivo = JSON.parse(localStorage.getItem("usuario_activo"));
        
        if (!usuarioActivo) {
            window.location.href = "login.html";
        } else {
            const selectGame = document.getElementById("post-game");

            async function cargarJuegosParaSelect() {
                try {
                    const response = await fetch("juegos.json");
                    if (!response.ok) throw new Error("No se pudo cargar juegos.json");
                    const juegos = await response.json();

                    if (selectGame) {
                        selectGame.innerHTML = '<option value="" disabled selected>Elige un juego...</option>';
                        juegos.forEach(juego => {
                            const option = document.createElement("option");
                            option.value = juego.id;
                            option.textContent = juego.titulo;
                            option.dataset.nombre = juego.titulo;
                            selectGame.appendChild(option);
                        });
                    }
                } catch (error) {
                    console.error("Error al cargar selector de juegos:", error);
                }
            }

            cargarJuegosParaSelect();

            const createPostForm = document.getElementById("create-post-form");
            if (createPostForm) {
                createPostForm.addEventListener("submit", (e) => {
                    e.preventDefault();

                    const juegoId = selectGame.value;
                    const selectedOption = selectGame.options[selectGame.selectedIndex];
                    const juegoNombre = selectedOption ? selectedOption.dataset.nombre : "Juego";
                    const titulo = document.getElementById("post-title").value.trim();
                    const contenido = document.getElementById("post-content").value.trim();

                    if (!juegoId || !titulo || !contenido) {
                        return;
                    }

                    let publicacionesGuardadas = JSON.parse(localStorage.getItem("publicaciones_foroxogo")) || [];

                    const nuevaPublicacion = {
                        id: publicacionesGuardadas.length > 0 ? Math.max(...publicacionesGuardadas.map(p => p.id)) + 1 : 1,
                        juegoId: juegoId,
                        juegoNombre: juegoNombre,
                        autor: usuarioActivo.usuario,
                        tiempo: "hace un momento",
                        titulo: titulo,
                        contenido: contenido,
                        votos: 1
                    };

                    publicacionesGuardadas.unshift(nuevaPublicacion);
                    localStorage.setItem("publicaciones_foroxogo", JSON.stringify(publicacionesGuardadas));

                    window.location.href = "publicaciones.html";
                });
            }
        }
    }


    function renderizarArticuloPublicacion(post, contenedorDestino, callbackRecargar = null) {
        const postArticle = document.createElement("article");
        postArticle.className = "post";

        const usuarioActivo = JSON.parse(localStorage.getItem("usuario_activo"));
        const listaVotos = JSON.parse(localStorage.getItem("votos_foroxogo")) || [];
        
        let votoUsuario = null;
        if (usuarioActivo) {
            const registroVoto = listaVotos.find(v => v.publicacionId === post.id && v.usuario === usuarioActivo.usuario);
            if (registroVoto) votoUsuario = registroVoto.tipo;
        }

        const styleUp = votoUsuario === 1 ? 'background-color: #8B5CF6; color: white; border-color: #8B5CF6;' : '';
        const styleDown = votoUsuario === -1 ? 'background-color: #ef4444; color: white; border-color: #ef4444;' : '';

        const votosDelPost = listaVotos.filter(v => v.publicacionId === post.id);
        const totalVotosCalculados = votosDelPost.reduce((acc, curr) => acc + curr.tipo, 0);

        let botonEliminarHTML = '';
        if (usuarioActivo && usuarioActivo.usuario === post.autor) {
            botonEliminarHTML = `<a class="btn-delete-post" style="color: #ef4444; cursor: pointer; margin-left: auto;">🗑️ Eliminar</a>`;
        }

        postArticle.innerHTML = `
            <div class="post-votes">
                <button class="btn-upvote" style="${styleUp}">▲</button>
                <span>${totalVotosCalculados}</span>
                <button class="btn-downvote" style="${styleDown}">▼</button>
            </div>
            <div class="post-content">
                <div class="post-meta">
                    <span class="game-tag">${post.juegoNombre}</span>
                    <span>Publicado por <a href="ver-perfil.html?usuario=${encodeURIComponent(post.autor)}" style="color: #06B6D4; text-decoration: none; font-weight: 600;">${post.autor}</a></span>
                    <span>• ${post.tiempo}</span>
                    ${botonEliminarHTML}
                </div>
                <h3><a href="publicacion.html?id=${post.id}" style="color: inherit; text-decoration: none;">${post.titulo}</a></h3>
                <p>${post.contenido}</p>
                <div class="post-actions">
                    <a href="publicacion.html?id=${post.id}">💬 Comentarios</a>
                    <a style="cursor: pointer;">Compartir</a>
                </div>
            </div>
        `;

        const btnUp = postArticle.querySelector(".btn-upvote");
        const btnDown = postArticle.querySelector(".btn-downvote");

        const manejarVoto = (tipoNuevo) => {
            const userCheck = JSON.parse(localStorage.getItem("usuario_activo"));
            if (!userCheck) {
                window.location.href = "login.html";
                return;
            }

            let votos = JSON.parse(localStorage.getItem("votos_foroxogo")) || [];
            const indexExistente = votos.findIndex(v => v.publicacionId === post.id && v.usuario === userCheck.usuario);

            if (indexExistente !== -1) {
                if (votos[indexExistente].tipo === tipoNuevo) {
                    votos.splice(indexExistente, 1);
                } else {
                    votos[indexExistente].tipo = tipoNuevo;
                }
            } else {
                votos.push({ publicacionId: post.id, usuario: userCheck.usuario, tipo: tipoNuevo });
            }

            localStorage.setItem("votos_foroxogo", JSON.stringify(votos));

            let publicaciones = JSON.parse(localStorage.getItem("publicaciones_foroxogo")) || [];
            const postRef = publicaciones.find(p => p.id === post.id);
            if (postRef) {
                postRef.votos = votos.filter(v => v.publicacionId === post.id).reduce((acc, curr) => acc + curr.tipo, 0);
                localStorage.setItem("publicaciones_foroxogo", JSON.stringify(publicaciones));
            }

            if (callbackRecargar) callbackRecargar();
        };

        btnUp.addEventListener("click", () => manejarVoto(1));
        btnDown.addEventListener("click", () => manejarVoto(-1));

        const btnDelete = postArticle.querySelector(".btn-delete-post");
        if (btnDelete) {
            btnDelete.addEventListener("click", (e) => {
                e.preventDefault();
                let publicaciones = JSON.parse(localStorage.getItem("publicaciones_foroxogo")) || [];
                publicaciones = publicaciones.filter(p => p.id !== post.id);
                localStorage.setItem("publicaciones_foroxogo", JSON.stringify(publicaciones));

                let comentarios = JSON.parse(localStorage.getItem("comentarios_foroxogo")) || [];
                comentarios = comentarios.filter(c => c.publicacionId !== post.id);
                localStorage.setItem("comentarios_foroxogo", JSON.stringify(comentarios));

                let votos = JSON.parse(localStorage.getItem("votos_foroxogo")) || [];
                votos = votos.filter(v => v.publicacionId !== post.id);
                localStorage.setItem("votos_foroxogo", JSON.stringify(votos));

                if (callbackRecargar) callbackRecargar();
            });
        }

        contenedorDestino.appendChild(postArticle);
    }

    if (window.location.pathname.includes("publicacion.html")) {
        const urlParams = new URLSearchParams(window.location.search);
        const postId = parseInt(urlParams.get("id"));

        async function cargarDetallePublicacion() {
            try {
                let publicaciones = JSON.parse(localStorage.getItem("publicaciones_foroxogo"));
                if (!publicaciones) {
                    const response = await fetch("publicaciones.json");
                    publicaciones = await response.json();
                    localStorage.setItem("publicaciones_foroxogo", JSON.stringify(publicaciones));
                }

                const postActual = publicaciones.find(p => p.id === postId);
                const postContainer = document.getElementById("post-detail-container");

                if (postActual) {
                    document.title = `${postActual.titulo} - ForoXogo`;
                    postContainer.innerHTML = "";
                    
                    renderizarArticuloPublicacion(postActual, postContainer, cargarDetallePublicacion);
                    cargarComentariosDePost(postId, postActual.autor);
                } else {
                    if (postContainer) {
                        postContainer.innerHTML = "<p style='color: #ef4444;'>Publicación no encontrada.</p>";
                    }
                }
            } catch (error) {
                console.error("Error al cargar la publicación:", error);
            }
        }

        async function cargarComentariosDePost(idPost, autorPost) {
            let comentariosGuardados = JSON.parse(localStorage.getItem("comentarios_foroxogo"));
            
            if (!comentariosGuardados) {
                try {
                    const response = await fetch("comentarios.json");
                    comentariosGuardados = await response.json();
                    localStorage.setItem("comentarios_foroxogo", JSON.stringify(comentariosGuardados));
                } catch (e) {
                    comentariosGuardados = [];
                }
            }

            const comentariosDelPost = comentariosGuardados.filter(c => c.publicacionId === idPost);

            const commentsList = document.getElementById("comments-list");
            const commentsTitle = document.getElementById("comments-title");

            if (commentsTitle) commentsTitle.textContent = `Comentarios (${comentariosDelPost.length})`;

            if (commentsList) {
                commentsList.innerHTML = "";

                if (comentariosDelPost.length === 0) {
                    commentsList.innerHTML = "<p style='color: #94A3B8; font-size: 0.95rem;'>No hay comentarios todavía. ¡Sé el primero en opinar!</p>";
                } else {
                    const comentariosPrincipales = comentariosDelPost.filter(c => !c.parentCommentId);
                    
                    comentariosPrincipales.forEach(comentario => {
                        const commentCard = crearElementoComentario(comentario, comentariosDelPost, autorPost);
                        commentsList.appendChild(commentCard);
                    });
                }
            }
        }

        function crearElementoComentario(comentario, listaTodosComentarios, autorPost) {
            const contenedor = document.createElement("div");
            contenedor.className = "comment-wrapper";
            contenedor.style.cssText = "display: flex; flex-direction: column; gap: 10px;";

            const usuarioActivo = JSON.parse(localStorage.getItem("usuario_activo"));
            const esAutorPost = comentario.autor === autorPost;
            const esPropietarioComentario = usuarioActivo && usuarioActivo.usuario === comentario.autor;

            const insigniaAutor = esAutorPost 
                ? `<span style="background-color: rgba(6, 182, 212, 0.2); color: #06B6D4; border: 1px solid #06B6D4; font-size: 0.7rem; font-weight: 700; padding: 2px 6px; border-radius: 4px; margin-left: 6px;">Autor</span>` 
                : '';

            const botonEliminarComentarioHTML = esPropietarioComentario 
                ? `<button class="btn-delete-comment" style="background: transparent; border: none; color: #ef4444; font-size: 0.8rem; font-weight: 600; cursor: pointer; margin-right: auto;">🗑️ Eliminar</button>` 
                : '';

            const commentEl = document.createElement("div");
            commentEl.style.cssText = "background-color: #0F111A; border: 1px solid #2D3348; border-radius: 8px; padding: 15px; display: flex; flex-direction: column; gap: 8px;";

            commentEl.innerHTML = `
                <div style="display: flex; justify-content: space-between; align-items: center; font-size: 0.85rem; color: #94A3B8;">
                    <div>
                        <a href="ver-perfil.html?usuario=${encodeURIComponent(comentario.autor)}" style="color: #E2E8F0; font-weight: 600; text-decoration: none;">${comentario.autor}</a>
                        ${insigniaAutor}
                    </div>
                    <span>${comentario.tiempo}</span>
                </div>
                <p style="color: #E2E8F0; font-size: 0.95rem; line-height: 1.4; margin: 0;">${comentario.contenido}</p>
                <div style="display: flex; justify-content: flex-end; align-items: center; gap: 10px;">
                    ${botonEliminarComentarioHTML}
                    <button class="btn-reply" data-id="${comentario.id}" style="background: transparent; border: none; color: #8B5CF6; font-size: 0.8rem; font-weight: 600; cursor: pointer;">↩ Responder</button>
                </div>
                <div class="reply-form-container" id="reply-form-${comentario.id}" style="display: none; margin-top: 10px;"></div>
            `;

            const btnDeleteComment = commentEl.querySelector(".btn-delete-comment");
            if (btnDeleteComment) {
                btnDeleteComment.addEventListener("click", () => {
                    let comentariosGuardados = JSON.parse(localStorage.getItem("comentarios_foroxogo")) || [];
                    
                    const eliminarConHijos = (idTarget, arrComentarios) => {
                        let idsAEliminar = [idTarget];
                        let encontrados = [];
                        
                        do {
                            encontrados = arrComentarios
                                .filter(c => idsAEliminar.includes(c.parentCommentId) && !idsAEliminar.includes(c.id))
                                .map(c => c.id);
                            
                            if (encontrados.length > 0) {
                                idsAEliminar = idsAEliminar.concat(encontrados);
                            }
                        } while (encontrados.length > 0);

                        return arrComentarios.filter(c => !idsAEliminar.includes(c.id));
                    };

                    comentariosGuardados = eliminarConHijos(comentario.id, comentariosGuardados);
                    localStorage.setItem("comentarios_foroxogo", JSON.stringify(comentariosGuardados));
                    cargarDetallePublicacion();
                });
            }

            const btnReply = commentEl.querySelector(".btn-reply");
            const replyContainer = commentEl.querySelector(`.reply-form-container`);

            btnReply.addEventListener("click", () => {
                const userCheck = JSON.parse(localStorage.getItem("usuario_activo"));
                if (!userCheck) {
                    window.location.href = "login.html";
                    return;
                }

                if (replyContainer.style.display === "none") {
                    replyContainer.style.display = "block";
                    replyContainer.innerHTML = `
                        <form class="reply-form" style="display: flex; gap: 8px;">
                            <input type="text" placeholder="Escribe tu respuesta..." required style="flex: 1; background-color: #1A1D2B; border: 1px solid #2D3348; border-radius: 6px; padding: 8px 12px; color: #E2E8F0; font-size: 0.85rem;">
                            <button type="submit" style="background-color: #8B5CF6; color: white; border: none; padding: 8px 12px; border-radius: 6px; font-weight: 600; font-size: 0.85rem; cursor: pointer;">Responder</button>
                        </form>
                    `;

                    const replyForm = replyContainer.querySelector("form");
                    replyForm.addEventListener("submit", (e) => {
                        e.preventDefault();
                        const textInput = replyForm.querySelector("input");
                        const respuestaTexto = textInput.value.trim();

                        if (respuestaTexto !== "") {
                            guardarNuevoComentario(postId, respuestaTexto, comentario.id);
                        }
                    });
                } else {
                    replyContainer.style.display = "none";
                    replyContainer.innerHTML = "";
                }
            });

            contenedor.appendChild(commentEl);

            const respuestas = listaTodosComentarios.filter(c => c.parentCommentId === comentario.id);
            if (respuestas.length > 0) {
                const subContainer = document.createElement("div");
                subContainer.style.cssText = "margin-left: 25px; border-left: 2px solid #2D3348; padding-left: 15px; display: flex; flex-direction: column; gap: 10px;";

                respuestas.forEach(resp => {
                    const subCard = crearElementoComentario(resp, listaTodosComentarios, autorPost);
                    subContainer.appendChild(subCard);
                });

                contenedor.appendChild(subContainer);
            }

            return contenedor;
        }

        function guardarNuevoComentario(idPost, texto, parentId = null) {
            const usuarioActivo = JSON.parse(localStorage.getItem("usuario_activo"));
            if (!usuarioActivo) {
                window.location.href = "login.html";
                return;
            }

            let comentariosGuardados = JSON.parse(localStorage.getItem("comentarios_foroxogo")) || [];

            const nuevoComentario = {
                id: comentariosGuardados.length > 0 ? Math.max(...comentariosGuardados.map(c => c.id)) + 1 : 1,
                publicacionId: idPost,
                parentCommentId: parentId,
                autor: usuarioActivo.usuario,
                tiempo: "hace un momento",
                contenido: texto
            };

            comentariosGuardados.push(nuevoComentario);
            localStorage.setItem("comentarios_foroxogo", JSON.stringify(comentariosGuardados));

            cargarDetallePublicacion();
        }

        const commentForm = document.getElementById("comment-form");
        if (commentForm) {
            commentForm.addEventListener("submit", (e) => {
                e.preventDefault();

                const usuarioActivo = JSON.parse(localStorage.getItem("usuario_activo"));
                if (!usuarioActivo) {
                    window.location.href = "login.html";
                    return;
                }

                const textarea = commentForm.querySelector("textarea");
                const textoComentario = textarea.value.trim();

                if (textoComentario !== "") {
                    guardarNuevoComentario(postId, textoComentario, null);
                    textarea.value = "";
                }
            });
        }

        cargarDetallePublicacion();
    }

    if (window.location.pathname.includes("perfil.html") || window.location.pathname.includes("ver-perfil.html")) {
        const esPerfilPublico = window.location.pathname.includes("ver-perfil.html");
        const urlParams = new URLSearchParams(window.location.search);
        const usuarioObjetivo = esPerfilPublico ? urlParams.get("usuario") : null;

        const usuarioActivo = JSON.parse(localStorage.getItem("usuario_activo"));

        if (!esPerfilPublico && !usuarioActivo) {
            window.location.href = "login.html";
            return;
        }

        const nombreUsuarioFinal = esPerfilPublico ? usuarioObjetivo : (usuarioActivo ? usuarioActivo.usuario : null);

        if (!nombreUsuarioFinal) {
            document.body.innerHTML = "<h2 style='color: white; text-align: center; margin-top: 50px;'>Usuario no especificado.</h2>";
        } else {
            const usernameEl = document.getElementById(esPerfilPublico ? "public-profile-username" : "profile-username");
            const emailEl = document.getElementById("profile-email");
            const avatarEl = document.getElementById(esPerfilPublico ? "public-profile-avatar" : "profile-avatar");
            const postsCountEl = document.getElementById(esPerfilPublico ? "public-user-posts-count" : "user-posts-count");
            const commentsCountEl = document.getElementById(esPerfilPublico ? "public-user-comments-count" : "user-comments-count");
            const likesCountEl = document.getElementById(esPerfilPublico ? "public-user-likes-count" : "user-likes-count");
            const userPostsContainer = document.getElementById(esPerfilPublico ? "public-user-posts-container" : "user-posts-container");
            const postsTitleEl = document.getElementById("public-posts-title");

            if (usernameEl) usernameEl.textContent = nombreUsuarioFinal;
            if (emailEl) emailEl.textContent = usuarioActivo ? usuarioActivo.correo : "";
            
            if (avatarEl) {
                avatarEl.textContent = nombreUsuarioFinal.charAt(0).toUpperCase();
            }

            if (postsTitleEl && esPerfilPublico) {
                postsTitleEl.textContent = `Publicaciones de ${nombreUsuarioFinal}`;
            }

            async function cargarDatosPerfil() {
                try {
                    let publicaciones = JSON.parse(localStorage.getItem("publicaciones_foroxogo"));
                    if (!publicaciones) {
                        const resPosts = await fetch("publicaciones.json");
                        publicaciones = await resPosts.json();
                        localStorage.setItem("publicaciones_foroxogo", JSON.stringify(publicaciones));
                    }

                    const comentariosGuardados = JSON.parse(localStorage.getItem("comentarios_foroxogo")) || [];
                    const votosGuardados = JSON.parse(localStorage.getItem("votos_foroxogo")) || [];

                    const misPublicaciones = publicaciones.filter(p => p.autor === nombreUsuarioFinal);
                    const misComentarios = comentariosGuardados.filter(c => c.autor === nombreUsuarioFinal);

                    let totalLikesRecibidos = 0;
                    misPublicaciones.forEach(post => {
                        const votosDelPost = votosGuardados.filter(v => v.publicacionId === post.id);
                        const sumaPost = votosDelPost.reduce((acc, curr) => acc + curr.tipo, 0);
                        totalLikesRecibidos += sumaPost;
                    });

                    if (postsCountEl) postsCountEl.textContent = misPublicaciones.length;
                    if (commentsCountEl) commentsCountEl.textContent = misComentarios.length;
                    if (likesCountEl) likesCountEl.textContent = totalLikesRecibidos;

                    if (userPostsContainer) {
                        userPostsContainer.innerHTML = "";

                        if (misPublicaciones.length === 0) {
                            userPostsContainer.innerHTML = `<p style='color: #94A3B8;'>${nombreUsuarioFinal} aún no ha creado ninguna publicación.</p>`;
                        } else {
                            misPublicaciones.forEach(post => {
                                renderizarArticuloPublicacion(post, userPostsContainer, cargarDatosPerfil);
                            });
                        }
                    }
                } catch (error) {
                    console.error("Error al cargar los datos del perfil:", error);
                }
            }

            cargarDatosPerfil();
        }
    }

    const contenedorJuegos = document.getElementById("juegos-container");
    const contenedorJuegosPopular = document.getElementById("popular-games-container");

    if (contenedorJuegos || contenedorJuegosPopular || window.location.pathname.includes("juegos.html")) {
        async function cargarJuegosConFiltro(filtroTexto = "") {
            try {
                let publicaciones = JSON.parse(localStorage.getItem("publicaciones_foroxogo"));
                if (!publicaciones) {
                    const resPosts = await fetch("publicaciones.json");
                    publicaciones = await resPosts.json();
                    localStorage.setItem("publicaciones_foroxogo", JSON.stringify(publicaciones));
                }

                const resJuegos = await fetch("juegos.json");
                if (!resJuegos.ok) throw new Error("No se pudo cargar juegos.json");
                const juegos = await resJuegos.json();

                const texto = filtroTexto.toLowerCase().trim();
                const juegosFiltrados = juegos.filter(j => 
                    j.titulo.toLowerCase().includes(texto) ||
                    j.categoria.toLowerCase().includes(texto) ||
                    j.descripcion.toLowerCase().includes(texto)
                );

                function renderizarCard(juego, contenedor) {
                    const totalPublicaciones = publicaciones.filter(p => p.juegoId === juego.id).length;

                    const gameCard = document.createElement("article");
                    gameCard.className = "game-card";
                    gameCard.style.cursor = "pointer";

                    gameCard.innerHTML = `
                        <div class="game-image" style="background-color: #1A1D2B; display: flex; align-items: center; justify-content: center;">
                            <img src="${juego.imagen}" alt="${juego.titulo}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 8px 8px 0 0;">
                        </div>
                        <div class="game-info" style="padding: 15px;">
                            <span style="font-size: 0.8rem; color: #06B6D4; font-weight: 600;">${juego.categoria}</span>
                            <h3 style="margin: 5px 0; color: #E2E8F0;">${juego.titulo}</h3>
                            <p style="font-size: 0.85rem; color: #94A3B8; margin-bottom: 8px;">${juego.descripcion}</p>
                            <span style="font-size: 0.8rem; color: #8B5CF6; font-weight: 600;">${totalPublicaciones} publicaciones</span>
                        </div>
                    `;

                    gameCard.addEventListener("click", () => {
                        window.location.href = `juego.html?id=${juego.id}`;
                    });

                    contenedor.appendChild(gameCard);
                }

                if (contenedorJuegos) {
                    contenedorJuegos.innerHTML = "";
                    if (juegosFiltrados.length === 0) {
                        contenedorJuegos.innerHTML = "<p style='color: #94A3B8; grid-column: 1 / -1; text-align: center; padding: 20px;'>No se encontraron juegos que coincidan con la búsqueda.</p>";
                    } else {
                        juegosFiltrados.forEach(juego => renderizarCard(juego, contenedorJuegos));
                    }
                }

                if (contenedorJuegosPopular) {
                    contenedorJuegosPopular.innerHTML = "";
                    
                    const juegosOrdenadosPorPopularidad = [...juegos].sort((a, b) => {
                        const countA = publicaciones.filter(p => p.juegoId === a.id).length;
                        const countB = publicaciones.filter(p => p.juegoId === b.id).length;
                        return countB - countA;
                    });

                    juegosOrdenadosPorPopularidad.slice(0, 4).forEach(juego => renderizarCard(juego, contenedorJuegosPopular));
                }

            } catch (error) {
                console.error("Error al cargar juegos:", error);
            }
        }

        cargarJuegosConFiltro();

        if (window.location.pathname.includes("juegos.html")) {
            const globalSearchInput = document.getElementById("global-search");
            if (globalSearchInput) {
                globalSearchInput.addEventListener("input", (e) => {
                    cargarJuegosConFiltro(e.target.value);
                });
            }
        }
    }


    if (window.location.pathname.includes("juego.html")) {
        const urlParams = new URLSearchParams(window.location.search);
        const gameId = urlParams.get("id");

        async function cargarPaginaJuego() {
            try {
                let publicaciones = JSON.parse(localStorage.getItem("publicaciones_foroxogo"));
                if (!publicaciones) {
                    const resPosts = await fetch("publicaciones.json");
                    publicaciones = await resPosts.json();
                    localStorage.setItem("publicaciones_foroxogo", JSON.stringify(publicaciones));
                }

                const resJuegos = await fetch("juegos.json");
                if (!resJuegos.ok) throw new Error("No se pudo cargar juegos.json");
                const juegos = await resJuegos.json();
                const juegoActual = juegos.find(j => j.id === gameId);

                const titleEl = document.getElementById("game-title");
                const descEl = document.getElementById("game-description");
                const catEl = document.getElementById("game-category");
                const countEl = document.getElementById("game-posts-count");

                const publicacionesFiltradas = publicaciones.filter(p => p.juegoId === gameId);

                if (juegoActual) {
                    if (titleEl) titleEl.textContent = juegoActual.titulo;
                    if (descEl) descEl.textContent = juegoActual.descripcion;
                    if (catEl) catEl.textContent = juegoActual.categoria;
                    if (countEl) countEl.textContent = `${publicacionesFiltradas.length} publicaciones`;
                    document.title = `${juegoActual.titulo} - ForoXogo`;
                } else {
                    if (titleEl) titleEl.textContent = "Juego no encontrado";
                    if (descEl) descEl.textContent = "Lo sentimos, el juego que buscas no existe o la URL es incorrecta.";
                    if (catEl) catEl.textContent = "Error";
                    if (countEl) countEl.textContent = "";
                    return;
                }

                const postsContainer = document.getElementById("game-posts-container");

                if (postsContainer) {
                    postsContainer.innerHTML = "";

                    if (publicacionesFiltradas.length === 0) {
                        postsContainer.innerHTML = "<p style='color: #94A3B8;'>Aún no hay publicaciones para este juego. ¡Sé el primero en crear una!</p>";
                    } else {
                        publicacionesFiltradas.forEach(post => {
                            renderizarArticuloPublicacion(post, postsContainer, cargarPaginaJuego);
                        });
                    }
                }

            } catch (error) {
                console.error("Error al cargar la página del juego:", error);
            }
        }

        cargarPaginaJuego();
    }

    const contenedorPublicaciones = document.getElementById("publicaciones-container");

    if (contenedorPublicaciones && (window.location.pathname.includes("publicaciones.html") || window.location.pathname.includes("index.html") || window.location.pathname === "/" || window.location.pathname.endsWith("index.html"))) {
        
        async function cargarYFiltrarPublicaciones(filtroTexto = "") {
            try {
                let publicaciones = JSON.parse(localStorage.getItem("publicaciones_foroxogo"));
                if (!publicaciones) {
                    const response = await fetch("publicaciones.json");
                    publicaciones = await response.json();
                    localStorage.setItem("publicaciones_foroxogo", JSON.stringify(publicaciones));
                }

                const textoBusqueda = filtroTexto.toLowerCase().trim();
                
                const publicacionesFiltradas = publicaciones.filter(post => 
                    post.titulo.toLowerCase().includes(textoBusqueda) ||
                    post.contenido.toLowerCase().includes(textoBusqueda) ||
                    post.juegoNombre.toLowerCase().includes(textoBusqueda) ||
                    post.autor.toLowerCase().includes(textoBusqueda)
                );
                
                contenedorPublicaciones.innerHTML = "";

                const esIndex = window.location.pathname.includes("index.html") || window.location.pathname === "/" || window.location.pathname.endsWith("index.html");
                const listaMostrar = esIndex ? publicacionesFiltradas.slice(0, 3) : publicacionesFiltradas;

                if (listaMostrar.length === 0) {
                    contenedorPublicaciones.innerHTML = "<p style='color: #94A3B8; text-align: center; padding: 20px;'>No se encontraron publicaciones que coincidan con tu búsqueda.</p>";
                    return;
                }

                listaMostrar.forEach(post => {
                    renderizarArticuloPublicacion(post, contenedorPublicaciones, () => cargarYFiltrarPublicaciones(filtroTexto));
                });
            } catch (error) {
                console.error("Error al cargar publicaciones:", error);
            }
        }

        cargarYFiltrarPublicaciones();

        if (window.location.pathname.includes("publicaciones.html")) {
            const globalSearchInput = document.getElementById("global-search");
            if (globalSearchInput) {
                globalSearchInput.addEventListener("input", (e) => {
                    cargarYFiltrarPublicaciones(e.target.value);
                });
            }
        }
    }

});