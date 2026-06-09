# 2. Arquitectura en Capas — Ejercicio

## ¿Qué hace el código?

`index.php` implementa cuatro capas bien diferenciadas para gestionar Productos:

| Capa | Clases |
|---|---|
| **Dominio** | `Product`, `NotFoundException`, `ValidationException` |
| **Infraestructura** | `ProductRepositoryInterface`, `InMemoryProductRepository`, `FileProductRepository` |
| **Aplicación** | `CreateProductUseCase`, `ListProductsUseCase` |
| **Presentación** | `ProductController` |

El flujo de dependencias es siempre **hacia abajo**: Presentación → Aplicación → Dominio ← Infraestructura.

---

## Respuesta a la pregunta de reflexión

> ¿Qué cambiaría si necesitas guardar en un archivo en vez de una DB?

**Absolutamente nada** en el UseCase ni en el Controller.  
Solo se crea `FileProductRepository` que implementa la misma interfaz `ProductRepositoryInterface`, y se inyecta al construir el controlador:

```php
// Antes (DB):
$controller = new ProductController(new InMemoryProductRepository());

// Después (archivo):
$controller = new ProductController(new FileProductRepository('/ruta/products.json'));
```

Esto es el **Principio de Inversión de Dependencias (DIP)**: las capas superiores dependen de abstracciones (interfaces), no de implementaciones concretas.

---
