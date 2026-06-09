# 3. Arquitectura de Microservicios — Ejercicio

## ¿Qué hace el código?

`index.php` implementa un `ApiGateway` que:

- Tiene una tabla de rutas interna: `users → http://user-service/api`, `orders → http://order-service/api`, `payments → http://payment-service/api`.
- El método `route($method, $service, $path, $body)` resuelve la URL final y delega al cliente HTTP.
- Si el servicio no responde antes de **3 segundos**, captura `TimeoutException` y devuelve una respuesta de error estándar con código 504.
- Cada petición queda registrada en `GatewayLogger` con: timestamp, método HTTP, servicio, tiempo de respuesta y estado (OK/ERROR).
- Se usa `FakeHttpClient` para simular respuestas sin red real.


