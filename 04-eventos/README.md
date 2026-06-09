# 4. Arquitectura Orientada a Eventos — Ejercicio

## ¿Qué hace el código?

`index.php` extiende el `EventBus` del ejemplo original con:

- **Evento `user.registered`** con payload `{id, email, name}` y tres listeners: envío de email de bienvenida, creación de perfil en DB, y registro en analytics.
- **`unsubscribe($event, $handler)`** — elimina un listener específico usando comparación de referencia. Se demuestra quitando el listener de analytics.
- **`subscribeOnce($event, $handler)`** — el listener se ejecuta solo en la primera publicación del evento y luego se elimina automáticamente del bus.

---
