<?php
// =============================================================
// EJERCICIO 6 — MVC
// CRUD completo de Tareas (TaskModel + TaskView + TaskController)
// =============================================================

// ── MODEL ─────────────────────────────────────────────────────

class Task {
    public function __construct(
        public readonly int    $id,
        public string          $title,
        public bool            $done = false
    ) {}
}

class TaskModel {
    private array $tasks  = [];
    private int   $nextId = 1;

    public function __construct() {
        // Datos iniciales de ejemplo
        $this->tasks[1] = new Task(1, 'Comprar pan',       true);
        $this->tasks[2] = new Task(2, 'Estudiar MVC',      false);
        $this->tasks[3] = new Task(3, 'Hacer ejercicio',   false);
        $this->nextId   = 4;
    }

    /** @return Task[] */
    public function all(): array {
        return array_values($this->tasks);
    }

    /** @return Task[] Solo las tareas pendientes */
    public function pending(): array {
        return array_values(array_filter($this->tasks, fn($t) => !$t->done));
    }

    /** @return Task[] Solo las tareas completadas */
    public function completed(): array {
        return array_values(array_filter($this->tasks, fn($t) => $t->done));
    }

    public function findById(int $id): ?Task {
        return $this->tasks[$id] ?? null;
    }

    public function save(string $title): Task {
        $task                      = new Task($this->nextId++, $title);
        $this->tasks[$task->id]    = $task;
        return $task;
    }

    public function update(int $id, string $title, bool $done): Task {
        $task = $this->tasks[$id] ?? null;
        if (!$task) throw new RuntimeException("Tarea {$id} no encontrada.");
        $task->title = $title;
        $task->done  = $done;
        return $task;
    }

    public function delete(int $id): void {
        if (!isset($this->tasks[$id])) {
            throw new RuntimeException("Tarea {$id} no encontrada.");
        }
        unset($this->tasks[$id]);
    }
}

// ── VIEW ──────────────────────────────────────────────────────

class TaskView {
    /** Renderiza la lista completa de tareas con indicador ✓/✗ */
    public function renderList(array $tasks): string {
        if (empty($tasks)) {
            return "<p>No hay tareas.</p>\n";
        }
        $html = "<ul class=\"task-list\">\n";
        foreach ($tasks as $task) {
            $icon  = $task->done ? '✓' : '✗';
            $class = $task->done ? 'done' : 'pending';
            $html .= "  <li class=\"{$class}\">[{$icon}] [{$task->id}] {$task->title}</li>\n";
        }
        return $html . "</ul>\n";
    }

    /** Vista separada: formulario de creación de tarea */
    public function renderCreateForm(string $error = ''): string {
        $errorHtml = $error
            ? "<p class=\"error\">⚠️  {$error}</p>\n"
            : '';
        return $errorHtml
             . "<form method=\"POST\" action=\"/tasks\">\n"
             . "  <label for=\"title\">Nueva tarea:</label>\n"
             . "  <input type=\"text\" id=\"title\" name=\"title\" placeholder=\"Título de la tarea\" required />\n"
             . "  <button type=\"submit\">Agregar tarea</button>\n"
             . "</form>\n";
    }

    /** Vista de una tarea individual */
    public function renderTask(Task $task): string {
        $icon = $task->done ? '✓ Completada' : '✗ Pendiente';
        return "<div class=\"task\">\n"
             . "  <h3>[{$task->id}] {$task->title}</h3>\n"
             . "  <span class=\"status\">{$icon}</span>\n"
             . "</div>\n";
    }

    /** Respuesta de error genérica */
    public function renderError(string $message): string {
        return "<p class=\"error\">Error: {$message}</p>\n";
    }
}

// ── CONTROLLER ────────────────────────────────────────────────

class TaskController {
    private TaskModel $model;
    private TaskView  $view;

    public function __construct() {
        $this->model = new TaskModel();
        $this->view  = new TaskView();
    }

    /** GET /tasks — Lista todas las tareas */
    public function index(): string {
        $tasks = $this->model->all();
        return "<h1>Lista de Tareas</h1>\n"
             . $this->view->renderList($tasks)
             . $this->view->renderCreateForm();
    }

    /**
     * POST /tasks — Crea una nueva tarea.
     * Valida que title no esté vacío ANTES de llamar al modelo.
     *
     * @param array{title: mixed} $data
     */
    public function store(array $data): string {
        $title = trim((string) ($data['title'] ?? ''));

        // ── Validación en el Controlador ──────────────────────
        if ($title === '') {
            return $this->view->renderCreateForm('El título no puede estar vacío.');
        }

        $task = $this->model->save($title);
        return "<p>✅ Tarea creada: [{$task->id}] {$task->title}</p>\n"
             . $this->view->renderList($this->model->all());
    }

    /**
     * PUT /tasks/{id} — Actualiza título y estado de una tarea.
     *
     * @param array{title?: mixed, done?: mixed} $data
     */
    public function update(int $id, array $data): string {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            return $this->view->renderError('El título no puede estar vacío.');
        }
        $done = filter_var($data['done'] ?? false, FILTER_VALIDATE_BOOLEAN);

        try {
            $task = $this->model->update($id, $title, $done);
            return "<p>✏️  Tarea actualizada.</p>\n" . $this->view->renderTask($task);
        } catch (RuntimeException $e) {
            return $this->view->renderError($e->getMessage());
        }
    }

    /** DELETE /tasks/{id} — Elimina una tarea. */
    public function destroy(int $id): string {
        try {
            $this->model->delete($id);
            return "<p>🗑️  Tarea {$id} eliminada.</p>\n"
                 . $this->view->renderList($this->model->all());
        } catch (RuntimeException $e) {
            return $this->view->renderError($e->getMessage());
        }
    }
}

// =============================================================
// Demo (salida en texto plano, simula las respuestas HTTP)
// =============================================================

$ctrl = new TaskController();

echo "=== GET /tasks (index) ===\n";
echo $ctrl->index();

echo "\n=== POST /tasks {title: 'Aprender PHP'} ===\n";
echo $ctrl->store(['title' => 'Aprender PHP']);

echo "\n=== POST /tasks {title: ''} — validación ===\n";
echo $ctrl->store(['title' => '   ']);

echo "\n=== PUT /tasks/2 {title: 'Estudiar MVC ✓', done: true} ===\n";
echo $ctrl->update(2, ['title' => 'Estudiar MVC ✓', 'done' => true]);

echo "\n=== PUT /tasks/99 — id inexistente ===\n";
echo $ctrl->update(99, ['title' => 'No existe', 'done' => false]);

echo "\n=== DELETE /tasks/1 ===\n";
echo $ctrl->destroy(1);

echo "\n=== DELETE /tasks/999 — id inexistente ===\n";
echo $ctrl->destroy(999);
