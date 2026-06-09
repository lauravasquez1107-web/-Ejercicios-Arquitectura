# 6. MVC — Ejercicio

## ¿Qué hace el código?

`index.php` implementa un CRUD completo de tareas (Model-View-Controller):

- **`TaskModel`** — gestiona un array de `Task(id, title, done)` con métodos: `all()`, `pending()`, `completed()`, `findById()`, `save()`, `update()`, `delete()`.
- **`TaskView`** — renderiza HTML con `renderList()` (muestra ✓ para completadas, ✗ para pendientes), `renderCreateForm()` (formulario separado de creación), `renderTask()` y `renderError()`.
- **`TaskController`** — orquesta los cuatro métodos del CRUD: `index()`, `store($data)`, `update($id, $data)`, `destroy($id)`. **Valida que `title` no esté vacío antes de llamar al modelo.**

---