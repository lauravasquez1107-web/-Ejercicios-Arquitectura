<?php
// =============================================================
// EJERCICIO 2 — Arquitectura en Capas (N-Tier)
// Entidad Product + Repository + UseCase + Controller
// =============================================================

// ── CAPA DE DOMINIO ──────────────────────────────────────────

class Product {
    public function __construct(
        public readonly int    $id,
        public readonly string $name,
        public readonly float  $price
    ) {}
}

class NotFoundException extends RuntimeException {}
class ValidationException extends RuntimeException {}

// ── CAPA DE INFRAESTRUCTURA ──────────────────────────────────

/**
 * Interfaz del repositorio (contrato entre capas).
 *
 * Reflexión: si necesitas guardar en un archivo en vez de una DB
 * solo debes crear FileProductRepository que implemente esta misma
 * interfaz. El UseCase y el Controller no cambian en absoluto.
 */
interface ProductRepositoryInterface {
    /** @return Product[] */
    public function findAll(): array;
    public function save(Product $product): Product;
}

/**
 * Adaptador en memoria — simula una base de datos.
 * En producción reemplazarías esto por MySqlProductRepository.
 */
class InMemoryProductRepository implements ProductRepositoryInterface {
    private array $store   = [];
    private int   $nextId  = 1;

    public function findAll(): array {
        return array_values($this->store);
    }

    public function save(Product $product): Product {
        // Si id === 0 es un producto nuevo → asignar id auto-incremental
        if ($product->id === 0) {
            $product = new Product($this->nextId++, $product->name, $product->price);
        }
        $this->store[$product->id] = $product;
        return $product;
    }
}

/**
 * Adaptador en archivo — alternativa sin DB.
 *
 * Reflexión: este es el cambio que pide el ejercicio.
 * Gracias a la interfaz, el UseCase no sabe si persiste en DB o archivo.
 */
class FileProductRepository implements ProductRepositoryInterface {
    private string $filePath;
    private int    $nextId = 1;

    public function __construct(string $filePath = '/tmp/products.json') {
        $this->filePath = $filePath;
    }

    public function findAll(): array {
        if (!file_exists($this->filePath)) return [];
        $data = json_decode(file_get_contents($this->filePath), true) ?? [];
        return array_map(fn($r) => new Product($r['id'], $r['name'], $r['price']), $data);
    }

    public function save(Product $product): Product {
        $all = $this->findAll();
        if ($product->id === 0) {
            $maxId   = empty($all) ? 0 : max(array_column(
                array_map(fn($p) => ['id' => $p->id], $all), 'id'
            ));
            $product = new Product($maxId + 1, $product->name, $product->price);
        }
        // Reemplaza o agrega
        $filtered   = array_filter($all, fn($p) => $p->id !== $product->id);
        $filtered[] = $product;
        file_put_contents(
            $this->filePath,
            json_encode(array_map(
                fn($p) => ['id' => $p->id, 'name' => $p->name, 'price' => $p->price],
                array_values($filtered)
            ), JSON_PRETTY_PRINT)
        );
        return $product;
    }
}

// ── CAPA DE APLICACIÓN ────────────────────────────────────────

class CreateProductUseCase {
    public function __construct(private ProductRepositoryInterface $repo) {}

    /**
     * @throws ValidationException si el precio no es mayor a 0.
     */
    public function execute(string $name, float $price): Product {
        $name = trim($name);
        if ($name === '') {
            throw new ValidationException('El nombre del producto no puede estar vacío.');
        }
        if ($price <= 0) {
            throw new ValidationException('El precio debe ser mayor a 0.');
        }
        // id = 0 indica que el repositorio asignará uno nuevo
        $product = new Product(0, $name, $price);
        return $this->repo->save($product);
    }
}

class ListProductsUseCase {
    public function __construct(private ProductRepositoryInterface $repo) {}

    /** @return Product[] */
    public function execute(): array {
        return $this->repo->findAll();
    }
}

// ── CAPA DE PRESENTACIÓN ──────────────────────────────────────

class ProductController {
    private CreateProductUseCase $createUseCase;
    private ListProductsUseCase  $listUseCase;

    public function __construct(ProductRepositoryInterface $repo) {
        $this->createUseCase = new CreateProductUseCase($repo);
        $this->listUseCase   = new ListProductsUseCase($repo);
    }

    /**
     * Almacena un producto nuevo.
     * @param array{name: string, price: mixed} $data
     * @return array Respuesta JSON-friendly
     */
    public function store(array $data): array {
        try {
            $product = $this->createUseCase->execute(
                (string) ($data['name']  ?? ''),
                (float)  ($data['price'] ?? 0)
            );
            return [
                'success' => true,
                'product' => ['id' => $product->id, 'name' => $product->name, 'price' => $product->price],
            ];
        } catch (ValidationException $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /** Devuelve todos los productos. */
    public function index(): array {
        return array_map(
            fn($p) => ['id' => $p->id, 'name' => $p->name, 'price' => $p->price],
            $this->listUseCase->execute()
        );
    }
}

// =============================================================
// Demo
// =============================================================
echo "=== Repositorio en memoria ===\n";
$repo       = new InMemoryProductRepository();
$controller = new ProductController($repo);

$r1 = $controller->store(['name' => 'Teclado Mecánico', 'price' => 149.99]);
$r2 = $controller->store(['name' => 'Monitor 27"',      'price' => 399.00]);
$r3 = $controller->store(['name' => '',                  'price' => 10.00]);   // falla
$r4 = $controller->store(['name' => 'Producto gratis',   'price' => 0]);       // falla

echo "Crear 'Teclado':   " . json_encode($r1) . "\n";
echo "Crear 'Monitor':   " . json_encode($r2) . "\n";
echo "Crear '':          " . json_encode($r3) . "\n";
echo "Crear price=0:     " . json_encode($r4) . "\n";

echo "\nProductos guardados:\n";
foreach ($controller->index() as $p) {
    echo "  [{$p['id']}] {$p['name']} — \${$p['price']}\n";
}

echo "\n=== Repositorio en archivo (FileProductRepository) ===\n";
$fileRepo   = new FileProductRepository('/tmp/products_demo.json');
$controller2 = new ProductController($fileRepo);
$controller2->store(['name' => 'Mouse inalámbrico', 'price' => 29.99]);
$controller2->store(['name' => 'Webcam HD',         'price' => 59.99]);

foreach ($controller2->index() as $p) {
    echo "  [{$p['id']}] {$p['name']} — \${$p['price']}\n";
}
echo "(Datos persistidos en /tmp/products_demo.json)\n";

/*
 * REFLEXIÓN — ¿Qué cambiaría si necesitas guardar en un archivo?
 * ---------------------------------------------------------------
 * Gracias a la interfaz ProductRepositoryInterface, NADA cambia en
 * el UseCase ni en el Controller. Solo se crea FileProductRepository
 * y se inyecta en el constructor. Esto es el principio de Inversión
 * de Dependencias (DIP) aplicado en la arquitectura en capas.
 */
