<?php
// =============================================================
// EJERCICIO 4 — Arquitectura Orientada a Eventos
// EventBus con unsubscribe y subscribeOnce
// =============================================================

class EventBus {
    /**
     * Estructura interna:
     * [
     *   'event.name' => [
     *     ['handler' => callable, 'once' => bool],
     *     ...
     *   ]
     * ]
     */
    private array $listeners = [];

    // ── Suscripción normal ────────────────────────────────────

    public function subscribe(string $event, callable $handler): void {
        $this->listeners[$event][] = ['handler' => $handler, 'once' => false];
    }

    // ── Suscripción de un solo uso ────────────────────────────

    /**
     * Registra un handler que se ejecutará UNA sola vez y luego
     * se eliminará automáticamente del bus.
     */
    public function subscribeOnce(string $event, callable $handler): void {
        $this->listeners[$event][] = ['handler' => $handler, 'once' => true];
    }

    // ── Desuscripción ─────────────────────────────────────────

    /**
     * Elimina la primera ocurrencia del handler para ese evento.
     * Usa comparación de referencia para closures guardadas en variable.
     */
    public function unsubscribe(string $event, callable $handler): void {
        if (!isset($this->listeners[$event])) return;

        $this->listeners[$event] = array_values(
            array_filter(
                $this->listeners[$event],
                fn($entry) => $entry['handler'] !== $handler
            )
        );
    }

    // ── Publicación ───────────────────────────────────────────

    public function publish(string $event, array $payload): void {
        if (empty($this->listeners[$event])) {
            echo "[BUS] Evento '{$event}' publicado pero sin listeners.\n";
            return;
        }

        $remaining = [];
        foreach ($this->listeners[$event] as $entry) {
            ($entry['handler'])($payload);
            if (!$entry['once']) {
                $remaining[] = $entry; // conservar listeners permanentes
            }
            // Los once se descartan automáticamente
        }
        $this->listeners[$event] = $remaining;
    }

    /** Devuelve cuántos listeners hay registrados para un evento. */
    public function countListeners(string $event): int {
        return count($this->listeners[$event] ?? []);
    }
}

// =============================================================
// Listeners para 'order.created'
// =============================================================
$bus = new EventBus();

$bus->subscribe('order.created', function(array $order) {
    echo "💳 Pagos: procesando orden {$order['id']} por \${$order['total']}\n";
});

$bus->subscribe('order.created', function(array $order) {
    echo "📧 Email: enviando confirmación a {$order['user_email']}\n";
});

// =============================================================
// Listeners para 'user.registered'
// =============================================================

// Listener 1: email de bienvenida
$welcomeEmail = function(array $user) {
    echo "📨 Email: bienvenida enviada a {$user['email']} (nombre: {$user['name']})\n";
};

// Listener 2: crear perfil en la DB
$createProfile = function(array $user) {
    echo "🗄️  DB: perfil creado para usuario id={$user['id']}, email={$user['email']}\n";
};

// Listener 3: registrar en analytics
$analytics = function(array $user) {
    echo "📊 Analytics: nuevo usuario registrado id={$user['id']}\n";
};

$bus->subscribe('user.registered', $welcomeEmail);
$bus->subscribe('user.registered', $createProfile);
$bus->subscribe('user.registered', $analytics);

// =============================================================
// Demo — order.created
// =============================================================
echo "=== Publicar order.created ===\n";
$bus->publish('order.created', [
    'id'         => 'order_abc',
    'user_email' => 'user@example.com',
    'total'      => 99.90,
]);

// =============================================================
// Demo — user.registered
// =============================================================
echo "\n=== Publicar user.registered ===\n";
$bus->publish('user.registered', [
    'id'    => 42,
    'email' => 'nuevo@example.com',
    'name'  => 'Carlos López',
]);

// =============================================================
// Demo — unsubscribe: quitamos analytics
// =============================================================
echo "\n=== Desuscribir analytics de user.registered ===\n";
$bus->unsubscribe('user.registered', $analytics);
echo "Listeners restantes para user.registered: " . $bus->countListeners('user.registered') . "\n";

echo "\n=== Publicar user.registered de nuevo (sin analytics) ===\n";
$bus->publish('user.registered', [
    'id'    => 43,
    'email' => 'otro@example.com',
    'name'  => 'María Gómez',
]);

// =============================================================
// Demo — subscribeOnce
// =============================================================
echo "\n=== subscribeOnce: auditoria que solo registra la primera orden ===\n";
$bus->subscribeOnce('order.created', function(array $order) {
    echo "🔍 Auditoría (once): primera orden del día registrada: {$order['id']}\n";
});

echo "Listeners para order.created antes: " . $bus->countListeners('order.created') . "\n";

$bus->publish('order.created', [
    'id'         => 'order_xyz',
    'user_email' => 'otro@example.com',
    'total'      => 150.00,
]);

echo "Listeners para order.created después del once: " . $bus->countListeners('order.created') . "\n";

echo "\n=== Segunda publicación de order.created (el once ya no existe) ===\n";
$bus->publish('order.created', [
    'id'         => 'order_pqr',
    'user_email' => 'tercero@example.com',
    'total'      => 30.00,
]);

// =============================================================
// Demo — evento sin listeners
// =============================================================
echo "\n=== Evento sin listeners ===\n";
$bus->publish('inventory.updated', ['product_id' => 99, 'stock' => 5]);
