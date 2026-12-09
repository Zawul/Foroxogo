# ForoXogo

Plataforma web social especializada en videojuegos que permite descubrir títulos mediante integración con **RAWG API**, crear y moderar comunidades temáticas (`f/slug`), publicar contenido multimedia con votación y comentarios anidados, y gestionar perfiles con opciones de privacidad y panel de superadministración.

---

## Requisitos previos

* **XAMPP** (con **Apache**, **PHP 8.0+** y **MariaDB / MySQL**).
* **Git** instalado en el sistema.
* **Navegador web moderno** (Chrome, Firefox, Edge).
* **Conexión a Internet** (necesaria para consultar portadas y metadatos desde la API pública de RAWG).

---

## 1. Instalación y arranque de XAMPP

1. Descarga el instalador de **XAMPP** para Windows desde [apachefriends.org](https://www.apachefriends.org/).
2. Ejecuta el instalador y selecciona al menos los componentes **Apache**, **MySQL**, **PHP** y **phpMyAdmin** (ruta recomendada: `C:\xampp`).
3. Abre el **XAMPP Control Panel** y pulsa **Start** en los módulos:
   * **Apache** (puerto `80` / `443`)
   * **MySQL** (puerto `3306`)
4. Verifica que ambos servicios aparecen marcados en verde.

*(Opcional)* Si vas a importar juegos masivamente desde la API externa, comprueba en `C:\xampp\php\php.ini` que están habilitadas las extensiones `pdo_mysql`, `curl`, `mbstring`, `openssl` y `gd` (sin `;` delante).

---

## 2. Descargar el código desde GitHub

1. Abre **PowerShell**, **CMD** o **Git Bash** y sitúate en la carpeta pública de XAMPP:
   ```bash
   cd C:\xampp\htdocs
   ```
2. Clona el repositorio en la carpeta `foroxogo`:
   ```bash
   git clone https://github.com/Zawul/Foroxogo.git foroxogo
   ```
3. Entra en el directorio del proyecto y asegúrate de estar en la rama principal:
   ```bash
   cd foroxogo
   git checkout main
   ```

---

## 3. Crear y lanzar la base de datos

El archivo `init.sql` (ubicado en la raíz del proyecto) crea automáticamente la base de datos `foroxogo`, sus 15 tablas relacionales, claves foráneas, un usuario administrador y un catálogo inicial de juegos.

### Opción A: Mediante phpMyAdmin (interfaz gráfica)

1. Abre [http://localhost/phpmyadmin](http://localhost/phpmyadmin) en tu navegador.
2. Haz clic en la pestaña **Importar** en el menú superior.
3. Pulsa **Seleccionar archivo** y elige `C:\xampp\htdocs\foroxogo\init.sql`.
4. Baja hasta el final y pulsa **Importar** (o **Continuar**).

### Opción B: Mediante consola de MySQL (XAMPP)

Ejecuta el siguiente comando en PowerShell o CMD:

```bash
C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\foroxogo\init.sql
```

### Verificar conexión en PHP

Revisa el archivo `api/config/db.php` para confirmar que coincide con la configuración por defecto de XAMPP (usuario `root` sin contraseña):

```php
$host = 'localhost';
$db   = 'foroxogo';
$user = 'root';
$pass = '';
```

---

## 4. Lanzar la aplicación y acceder

1. Asegúrate de que existen las carpetas de almacenamiento multimedia dentro de `C:\xampp\htdocs\foroxogo\img\`:
   * `img/avatars/`
   * `img/comentarios/`
   * `img/comunidades/`
   * `img/juegos/`
   * `img/publicaciones/`
2. Abre tu navegador y entra en:
   ```text
   http://localhost/foroxogo/
   ```

### Credenciales de acceso iniciales

El script `init.sql` incluye una cuenta de administrador lista para probar el sistema y el panel de gestión (`admin.php`):

* **Usuario / Correo:** `admin` o `admin@foroxogo.local`
* **Contraseña:** `admin123`

*(También puedes registrar cuentas nuevas desde `http://localhost/foroxogo/registro.php`).*


## 5. Estructura principal del proyecto

```text
foroxogo/
├── api/
│   ├── auth/              # Login, registro y cierre de sesión
│   ├── comentarios/       # Creación, listado y borrado de comentarios
│   ├── comunidades/       # Gestión de foros, miembros, solicitudes y moderación
│   ├── config/db.php      # Conexión PDO a MySQL
│   ├── juegos/            # Sincronización con RAWG API y seguimiento de juegos
│   ├── publicaciones/     # Endpoints de publicaciones
│   ├── usuarios/          # Edición de perfil y privacidad
│   ├── votos/             # Sistema de votos positivos y negativos
│   └── buscar-sugerencias.php
├── css/                   # Hojas de estilo modulares por vista
├── img/                   # Archivos multimedia subidos (avatares, juegos, foros, posts)
├── includes/              # Header, footer, subida multimedia y funciones de seguridad
├── js/                    # Lógica JavaScript desacoplada (RAWG, reproductor, moderación)
├── admin.php              # Panel global de superadministración
├── buscar.php             # Buscador global unificado
├── crear-comunidad.php    # Creación de nuevos foros
├── crear-publicacion.php  # Creación de publicaciones multimedia
├── editar-perfil.php      # Configuración de cuenta y privacidad
├── foro.php               # Vista de comunidad y sus publicaciones
├── foros.php              # Explorador de comunidades
├── index.php              # Portada principal
├── juego.php              # Ficha detallada de videojuego
├── juegos.php             # Catálogo de videojuegos
├── login.php              # Inicio de sesión
├── moderacion.php         # Panel de moderación de comunidad
├── perfil.php             # Perfil público y privado de usuario
├── publicacion.php        # Detalle de publicación y comentarios anidados
├── publicaciones.php      # Listado general de publicaciones
├── registro.php           # Registro de nuevos usuarios
└── init.sql               # Script de creación e inicialización de la BD
```