# 1. Arquitectura Monolítica — Ejercicio

## ¿Qué hace el código?

`index.php` extiende la clase `BlogApp` del ejemplo original agregando:

- **`createPost(string $title, string $body): int`** — Inserta un post en la DB. Valida que el título no esté vacío y tenga menos de 100 caracteres antes de ejecutar el INSERT.
- **`deletePost(int $id): void`** — Elimina un post por su ID y lanza `RuntimeException` si no existe.
- **Validación integrada** — Las reglas viven dentro de `BlogApp`, junto con la UI, la lógica de negocio y el acceso a datos.

Se usa **SQLite en memoria** para poder ejecutar el ejemplo sin necesidad de MySQL.

---

## Respuesta a la pregunta de reflexión

> ¿Qué pasa si necesitas la misma validación en otro módulo?

En el monolito, la validación del título (no vacío, < 100 caracteres) está **dentro de `BlogApp::createPost()`**. Si un segundo módulo, por ejemplo un módulo de "Páginas estáticas" o "Noticias", necesita la misma regla, tiene dos opciones, ambas malas:

1. **Duplicar el código** → si la regla cambia (p. ej. el límite pasa a 80 chars), hay que actualizar el código en N lugares, lo que genera bugs y deuda técnica.
2. **Llamar a `BlogApp` desde otro módulo** → crea acoplamiento cruzado. El módulo de Páginas ahora depende del módulo de Blog, lo que rompe la independencia.

La solución correcta, visible en las arquitecturas siguientes (Capas, Hexagonal), es extraer las reglas a una **capa de Dominio compartida** donde viven independientemente de cualquier módulo.

---

