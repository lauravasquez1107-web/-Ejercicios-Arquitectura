# 7. CQRS — Ejercicio

## ¿Qué hace el código?

`index.php` implementa un `CommandBus` genérico que:

- **`register(string $commandClass, callable $handler)`** — asocia una clase de comando con su handler usando el nombre de clase como clave.
- **`dispatch(object $command)`** — busca el handler por `get_class($command)` y lo ejecuta. Lanza `NoHandlerException` si no hay handler registrado.
- Se añadió **`UpdateProductCommand`** con su `UpdateProductHandler` que modifica nombre y precio en la Write DB y publica el evento `product.updated`.
- Un `SimpleEventBus` sincroniza la Read DB cada vez que se crea, actualiza o elimina un producto en la Write DB.

---
