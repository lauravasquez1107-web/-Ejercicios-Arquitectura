# 5. Arquitectura Hexagonal — Ejercicio

## ¿Qué hace el código?

`index.php` define un **puerto** `NotificationPort` con el método `send(string $to, string $message)` e implementa tres adaptadores:

| Adaptador | Comportamiento |
|---|---|
| `EmailNotification` | Simula envío por email con `echo` |
| `SmsNotification` | Simula envío por SMS (con límite de 160 chars) |
| `NullNotification` | No hace nada; guarda los envíos para inspeccionarlos en tests |

El `SendWelcomeUseCase` solo conoce el puerto. Se prueba con los tres adaptadores sin cambiar ninguna línea del use case.

**Ventaja clave**: en tests se usa `NullNotification` → sin llamadas reales a SendGrid/Twilio, tests rápidos y sin efectos secundarios.

---

