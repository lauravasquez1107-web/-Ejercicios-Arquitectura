<?php
// =============================================================
// EJERCICIO 1 — Arquitectura Monolítica
// Extender el monolito con createPost, deletePost y validación
// =============================================================

class BlogApp {
    private PDO $db;

    public function __construct() {
        // Usamos SQLite en memoria para poder ejecutar el ejemplo sin MySQL
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->initDb();
    }

    // ── Inicialización (solo para demo con SQLite) ────────────
    private function initDb(): void {
        $this->db->exec("
            CREATE TABLE posts (
                id     INTEGER PRIMARY KEY AUTOINCREMENT,
                title  TEXT    NOT NULL,
                body   TEXT    NOT NULL,
                status TEXT    NOT NULL DEFAULT 'published'
            )
        ");
        // Datos de ejemplo
        $this->db->exec("INSERT INTO posts (title, body, status) VALUES
            ('Primer post',   'Contenido del primer post',   'published'),
            ('Borrador oculto','Este no se muestra',          'draft'),
            ('Segundo post',  'Contenido del segundo post',  'published')
        ");
    }

    // ── UI: renderiza HTML ────────────────────────────────────
    public function render(array $posts): void {
        echo "<h1>Blog Monolítico</h1>\n";
        if (empty($posts)) {
            echo "<p>No hay posts publicados.</p>\n";
            return;
        }
        foreach ($posts as $post) {
            echo "<article>\n";
            echo "  <h2>[{$post['id']}] {$post['title']}</h2>\n";
            echo "  <p>{$post['body']}</p>\n";
            echo "</article>\n";
        }
    }

    // ── Lógica de negocio ─────────────────────────────────────
    public function getPublishedPosts(): array {
        $posts = $this->fetchFromDb();
        return array_values(array_filter($posts, fn($p) => $p['status'] === 'published'));
    }

    /**
     * Crea un nuevo post.
     *
     * Reflexión: la validación del título está aquí dentro del monolito.
     * Si otro módulo (p. ej. un módulo de "páginas estáticas") necesita
     * la misma regla, tendría que duplicar el código o llamar a este
     * método, creando acoplamiento. En una arquitectura en capas o
     * hexagonal ese código viviría en el dominio y sería reutilizable.
     *
     * @throws InvalidArgumentException si el título está vacío o supera 100 chars.
     */
    public function createPost(string $title, string $body): int {
        // ── Validación ────────────────────────────────────────
        $title = trim($title);
        if ($title === '') {
            throw new InvalidArgumentException('El título no puede estar vacío.');
        }
        if (strlen($title) >= 100) {
            throw new InvalidArgumentException('El título debe tener menos de 100 caracteres.');
        }

        // ── Acceso a datos ────────────────────────────────────
        $stmt = $this->db->prepare(
            "INSERT INTO posts (title, body, status) VALUES (:title, :body, 'published')"
        );
        $stmt->execute([':title' => $title, ':body' => $body]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Elimina un post por su ID.
     *
     * @throws RuntimeException si el post no existe.
     */
    public function deletePost(int $id): void {
        $stmt = $this->db->prepare("DELETE FROM posts WHERE id = :id");
        $stmt->execute([':id' => $id]);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException("No existe ningún post con id={$id}.");
        }
    }

    // ── Acceso a datos ────────────────────────────────────────
    private function fetchFromDb(): array {
        return $this->db->query('SELECT * FROM posts')->fetchAll(PDO::FETCH_ASSOC);
    }
}

// =============================================================
// Demo / prueba del ejercicio
// =============================================================
$app = new BlogApp();

echo "=== Posts publicados iniciales ===\n";
$app->render($app->getPublishedPosts());

echo "\n=== Creando un nuevo post ===\n";
$newId = $app->createPost('Tercer post', 'Cuerpo del tercer post creado desde createPost()');
echo "Post creado con id={$newId}\n";

echo "\n=== Posts publicados tras la creación ===\n";
$app->render($app->getPublishedPosts());

echo "\n=== Eliminando el post con id=1 ===\n";
$app->deletePost(1);
echo "Post id=1 eliminado.\n";

echo "\n=== Posts publicados tras la eliminación ===\n";
$app->render($app->getPublishedPosts());

echo "\n=== Prueba de validación: título vacío ===\n";
try {
    $app->createPost('', 'Cuerpo sin título');
} catch (InvalidArgumentException $e) {
    echo "Error esperado: {$e->getMessage()}\n";
}

echo "\n=== Prueba de validación: título demasiado largo ===\n";
try {
    $app->createPost(str_repeat('a', 100), 'Cuerpo con título muy largo');
} catch (InvalidArgumentException $e) {
    echo "Error esperado: {$e->getMessage()}\n";
}

echo "\n=== Prueba de eliminación: id inexistente ===\n";
try {
    $app->deletePost(999);
} catch (RuntimeException $e) {
    echo "Error esperado: {$e->getMessage()}\n";
}

/*
 * REFLEXIÓN — ¿Qué pasa si necesitas la misma validación en otro módulo?
 * -----------------------------------------------------------------------
 * En el monolito la validación está dentro de BlogApp::createPost().
 * Si un módulo "Páginas" o "Noticias" necesita la misma regla
 * (título no vacío, < 100 chars) tiene dos opciones malas:
 *   1. Duplicar el código → deuda técnica, bugs en N lugares.
 *   2. Llamar a BlogApp → acoplamiento cruzado entre módulos.
 *
 * La solución correcta, que veremos en arquitectura en Capas y Hexagonal,
 * es extraer las reglas de validación a una capa de Dominio compartida.
 */
