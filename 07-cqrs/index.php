<?php
// =============================================================
// EJERCICIO 7 — CQRS
// CommandBus genérico + UpdateProductCommand
// =============================================================

// ── Excepciones ───────────────────────────────────────────────

class NoHandlerException extends RuntimeException {}
class ValidationException extends RuntimeException {}

// ── Entidad (Write side) ─────────────────────────────────────

class Product {
    public function __construct(
        public readonly string $id,
        public string          $name,
        public float           $price
    ) {}
}

// ── Read DB simulada ──────────────────────────────────────────

/**
 * Simula una base de datos desnormalizada de lectura.
 * En producción sería una tabla/vista optimizada para queries.
 */
class ReadDb {
    private array $rows = [];

    public function upsert(string $id, array $row): void {
        $this->rows[$id] = $row;
    }

    public function delete(string $id): void {
        unset($this->rows[$id]);
    }

    public function query(int $limit = 20): array {
        return array_values(array_slice($this->rows, 0, $limit));
    }
}

// ── Write DB simulada ─────────────────────────────────────────

class WriteDb {
    private array $store = [];

    public function save(Product $product): void {
        $this->store[$product->id] = $product;
    }

    public function find(string $id): ?Product {
        return $this->store[$id] ?? null;
    }

    public function delete(string $id): void {
        unset($this->store[$id]);
    }
}

// ── Event Bus mínimo (para sincronización async write→read) ──

class SimpleEventBus {
    private array $listeners = [];

    public function subscribe(string $event, callable $fn): void {
        $this->listeners[$event][] = $fn;
    }

    public function publish(string $event, mixed $payload): void {
        foreach ($this->listeners[$event] ?? [] as $fn) {
            $fn($payload);
        }
    }
}

// ── COMMAND SIDE ─────────────────────────────────────────────

final class CreateProductCommand {
    public function __construct(
        public readonly string $name,
        public readonly float  $price
    ) {}
}

final class UpdateProductCommand {
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly float  $price
    ) {}
}

final class DeleteProductCommand {
    public function __construct(public readonly string $id) {}
}

// ── COMMAND HANDLERS ─────────────────────────────────────────

class CreateProductHandler {
    public function __construct(
        private WriteDb        $writeDb,
        private SimpleEventBus $bus
    ) {}

    public function handle(CreateProductCommand $cmd): Product {
        if (trim($cmd->name) === '') {
            throw new ValidationException('El nombre no puede estar vacío.');
        }
        if ($cmd->price <= 0) {
            throw new ValidationException('El precio debe ser mayor a 0.');
        }
        $product = new Product(uniqid('prod_'), $cmd->name, $cmd->price);
        $this->writeDb->save($product);
        $this->bus->publish('product.created', $product);
        echo "  [Handler] CreateProductHandler ejecutado → id={$product->id}\n";
        return $product;
    }
}

class UpdateProductHandler {
    public function __construct(
        private WriteDb        $writeDb,
        private SimpleEventBus $bus
    ) {}

    public function handle(UpdateProductCommand $cmd): Product {
        $product = $this->writeDb->find($cmd->id);
        if (!$product) {
            throw new RuntimeException("Producto '{$cmd->id}' no encontrado.");
        }
        if (trim($cmd->name) === '') {
            throw new ValidationException('El nombre no puede estar vacío.');
        }
        if ($cmd->price <= 0) {
            throw new ValidationException('El precio debe ser mayor a 0.');
        }
        $product->name  = $cmd->name;
        $product->price = $cmd->price;
        $this->writeDb->save($product);
        $this->bus->publish('product.updated', $product);
        echo "  [Handler] UpdateProductHandler ejecutado → id={$product->id}\n";
        return $product;
    }
}

class DeleteProductHandler {
    public function __construct(
        private WriteDb        $writeDb,
        private SimpleEventBus $bus
    ) {}

    public function handle(DeleteProductCommand $cmd): void {
        $product = $this->writeDb->find($cmd->id);
        if (!$product) {
            throw new RuntimeException("Producto '{$cmd->id}' no encontrado.");
        }
        $this->writeDb->delete($cmd->id);
        $this->bus->publish('product.deleted', $cmd->id);
        echo "  [Handler] DeleteProductHandler ejecutado → id={$cmd->id}\n";
    }
}

// ── QUERY SIDE ────────────────────────────────────────────────

final class GetProductsQuery {
    public function __construct(public readonly int $limit = 20) {}
}

class GetProductsHandler {
    public function __construct(private ReadDb $readDb) {}

    public function handle(GetProductsQuery $query): array {
        return $this->readDb->query($query->limit);
    }
}

// ── COMMAND BUS genérico ──────────────────────────────────────

/**
 * CommandBus — despacha comandos/queries a sus handlers.
 *
 * - Registra handlers con register(string $class, callable $handler)
 * - Despacha con dispatch(object $command) → resultado del handler
 * - Lanza NoHandlerException si no hay handler para la clase
 */
class CommandBus {
    /** @var array<class-string, callable> */
    private array $handlers = [];

    /**
     * Asocia una clase de comando con su handler.
     *
     * @param string   $commandClass Nombre completo de la clase (usa ::class)
     * @param callable $handler      Función o invocable que procesa el comando
     */
    public function register(string $commandClass, callable $handler): void {
        $this->handlers[$commandClass] = $handler;
    }

    /**
     * Despacha el comando al handler correspondiente.
     *
     * @throws NoHandlerException si no hay handler registrado para la clase
     */
    public function dispatch(object $command): mixed {
        $class = get_class($command);
        if (!isset($this->handlers[$class])) {
            throw new NoHandlerException(
                "No hay handler registrado para '{$class}'. "
                . "Handlers disponibles: " . implode(', ', array_keys($this->handlers))
            );
        }
        return ($this->handlers[$class])($command);
    }
}

// =============================================================
// Composición (Dependency Injection manual)
// =============================================================

$writeDb = new WriteDb();
$readDb  = new ReadDb();
$bus     = new SimpleEventBus();

// Sincronización Read DB cuando se producen eventos en la Write DB
$bus->subscribe('product.created', function(Product $p) use ($readDb) {
    $readDb->upsert($p->id, ['id' => $p->id, 'name' => $p->name, 'price' => $p->price]);
    echo "  [Sync] Read DB actualizada (created): {$p->id}\n";
});
$bus->subscribe('product.updated', function(Product $p) use ($readDb) {
    $readDb->upsert($p->id, ['id' => $p->id, 'name' => $p->name, 'price' => $p->price]);
    echo "  [Sync] Read DB actualizada (updated): {$p->id}\n";
});
$bus->subscribe('product.deleted', function(string $id) use ($readDb) {
    $readDb->delete($id);
    echo "  [Sync] Read DB actualizada (deleted): {$id}\n";
});

$createHandler = new CreateProductHandler($writeDb, $bus);
$updateHandler = new UpdateProductHandler($writeDb, $bus);
$deleteHandler = new DeleteProductHandler($writeDb, $bus);
$queryHandler  = new GetProductsHandler($readDb);

// Registrar en el CommandBus
$commandBus = new CommandBus();
$commandBus->register(CreateProductCommand::class, fn($cmd) => $createHandler->handle($cmd));
$commandBus->register(UpdateProductCommand::class, fn($cmd) => $updateHandler->handle($cmd));
$commandBus->register(DeleteProductCommand::class, fn($cmd) => $deleteHandler->handle($cmd));
$commandBus->register(GetProductsQuery::class,     fn($cmd) => $queryHandler->handle($cmd));

// =============================================================
// Demo
// =============================================================

echo "=== Crear productos ===\n";
$p1 = $commandBus->dispatch(new CreateProductCommand('Teclado Mecánico', 149.99));
$p2 = $commandBus->dispatch(new CreateProductCommand('Monitor 27"',     399.00));
$p3 = $commandBus->dispatch(new CreateProductCommand('Mouse Inalámbrico', 29.99));

echo "\n=== Query: listar productos ===\n";
$products = $commandBus->dispatch(new GetProductsQuery(10));
foreach ($products as $p) {
    echo "  [{$p['id']}] {$p['name']} — \${$p['price']}\n";
}

echo "\n=== Actualizar Monitor ===\n";
$commandBus->dispatch(new UpdateProductCommand($p2->id, 'Monitor 4K 32"', 549.00));

echo "\n=== Query tras actualización ===\n";
$products = $commandBus->dispatch(new GetProductsQuery(10));
foreach ($products as $p) {
    echo "  [{$p['id']}] {$p['name']} — \${$p['price']}\n";
}

echo "\n=== Eliminar Mouse ===\n";
$commandBus->dispatch(new DeleteProductCommand($p3->id));

echo "\n=== Query final ===\n";
$products = $commandBus->dispatch(new GetProductsQuery(10));
foreach ($products as $p) {
    echo "  [{$p['id']}] {$p['name']} — \${$p['price']}\n";
}

echo "\n=== Validación: precio inválido ===\n";
try {
    $commandBus->dispatch(new CreateProductCommand('Producto gratis', 0));
} catch (ValidationException $e) {
    echo "  ValidationException: {$e->getMessage()}\n";
}

echo "\n=== Sin handler registrado ===\n";
try {
    $commandBus->dispatch(new class {}); // clase anónima sin handler
} catch (NoHandlerException $e) {
    echo "  NoHandlerException: {$e->getMessage()}\n";
}
