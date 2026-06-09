<?php
// =============================================================
// EJERCICIO 5 — Arquitectura Hexagonal (Ports & Adapters)
// Puerto de notificaciones + SendWelcomeUseCase
// =============================================================

// ── Entidad del dominio ───────────────────────────────────────

class User {
    public function __construct(
        public readonly int    $id,
        public readonly string $email,
        public readonly string $name
    ) {}
}

// ── PUERTO (interfaz del dominio) ─────────────────────────────

/**
 * NotificationPort — el dominio solo conoce esta interfaz.
 * No sabe si las notificaciones se envían por email, SMS,
 * push, o si simplemente se descartan (NullNotification).
 */
interface NotificationPort {
    /**
     * Envía una notificación.
     *
     * @param string $to      Destinatario (email, teléfono, user_id…)
     * @param string $message Contenido del mensaje
     */
    public function send(string $to, string $message): void;
}

// ── ADAPTADORES (implementaciones del puerto) ─────────────────

/**
 * Adaptador Email — simula el envío por correo electrónico.
 * En producción usaría SendGrid, Mailgun, SES, etc.
 */
class EmailNotification implements NotificationPort {
    public function send(string $to, string $message): void {
        echo "📧 [EMAIL → {$to}]\n";
        echo "   Asunto: Notificación del sistema\n";
        echo "   Cuerpo: {$message}\n";
    }
}

/**
 * Adaptador SMS — simula el envío por mensaje de texto.
 * En producción usaría Twilio, AWS SNS, etc.
 */
class SmsNotification implements NotificationPort {
    public function send(string $to, string $message): void {
        // SMS tienen límite de 160 caracteres
        $sms = strlen($message) > 160 ? substr($message, 0, 157) . '...' : $message;
        echo "📱 [SMS → {$to}]\n";
        echo "   Mensaje ({$this->charCount($sms)}/160): {$sms}\n";
    }
    private function charCount(string $s): int { return strlen($s); }
}

/**
 * Adaptador Null — no hace nada.
 * Ideal para tests: evita efectos secundarios reales y es rápido.
 */
class NullNotification implements NotificationPort {
    /** Guarda los envíos para que los tests puedan inspeccionarlos. */
    private array $sent = [];

    public function send(string $to, string $message): void {
        $this->sent[] = compact('to', 'message');
        // Silencio intencional — no produce ningún efecto externo
    }

    /** @return array[] Registro de llamadas para aserciones en tests. */
    public function getSent(): array { return $this->sent; }
    public function count(): int     { return count($this->sent); }
}

// ── USE CASE (dominio puro) ───────────────────────────────────

/**
 * SendWelcomeUseCase — lógica de negocio 100% independiente
 * de la tecnología de notificación usada.
 */
class SendWelcomeUseCase {
    public function __construct(private NotificationPort $notifier) {}

    public function execute(User $user): void {
        $message = "¡Bienvenido/a, {$user->name}! "
                 . "Tu cuenta ha sido creada exitosamente. "
                 . "Accede en: https://app.example.com/login";

        $this->notifier->send($user->email, $message);
    }
}

// ── PUERTO DE REPOSITORIO (bonus — del ejemplo original) ──────

interface UserRepositoryPort {
    public function findById(int $id): ?User;
    public function save(User $user): void;
}

class InMemoryUserRepository implements UserRepositoryPort {
    private array $store = [];

    public function findById(int $id): ?User {
        return $this->store[$id] ?? null;
    }

    public function save(User $user): void {
        $this->store[$user->id] = $user;
    }
}

class RegisterUserUseCase {
    public function __construct(
        private UserRepositoryPort $repo,
        private NotificationPort   $notifier
    ) {}

    public function execute(string $email, string $name): User {
        $user = new User(rand(1, 9999), $email, $name);
        $this->repo->save($user);
        // Notifica sin acoplarse al medio de envío
        (new SendWelcomeUseCase($this->notifier))->execute($user);
        return $user;
    }
}

// =============================================================
// Demo — mismo use case, tres adaptadores distintos
// =============================================================

$users = [
    new User(1, 'ana@example.com',    'Ana Torres'),
    new User(2, '+573001234567',      'Luis Pérez'),
    new User(3, 'test@internal.test', 'Bot de Prueba'),
];

echo "=== Adaptador: EmailNotification ===\n";
$emailUseCase = new SendWelcomeUseCase(new EmailNotification());
$emailUseCase->execute($users[0]);

echo "\n=== Adaptador: SmsNotification ===\n";
$smsUseCase = new SendWelcomeUseCase(new SmsNotification());
$smsUseCase->execute($users[1]);

echo "\n=== Adaptador: NullNotification (para tests) ===\n";
$null = new NullNotification();
$nullUseCase = new SendWelcomeUseCase($null);
$nullUseCase->execute($users[2]);
echo "NullNotification capturó {$null->count()} envío(s).\n";
echo "Registro: " . json_encode($null->getSent()) . "\n";

echo "\n=== RegisterUserUseCase con Email (flujo completo) ===\n";
$repo         = new InMemoryUserRepository();
$registerUC   = new RegisterUserUseCase($repo, new EmailNotification());
$newUser      = $registerUC->execute('carlos@example.com', 'Carlos Gómez');
echo "Usuario registrado con id={$newUser->id}\n";

echo "\n=== RegisterUserUseCase con Null (entorno de test) ===\n";
$nullNotif    = new NullNotification();
$registerUCT  = new RegisterUserUseCase(new InMemoryUserRepository(), $nullNotif);
$registerUCT->execute('test1@example.com', 'Usuario Test 1');
$registerUCT->execute('test2@example.com', 'Usuario Test 2');
echo "Tests ejecutados sin efectos reales. Envíos capturados: {$nullNotif->count()}\n";

/*
 * CONCLUSIÓN HEXAGONAL
 * ---------------------
 * El dominio (RegisterUserUseCase, SendWelcomeUseCase) no importó
 * ninguna clase de infraestructura. Solo conoce NotificationPort y
 * UserRepositoryPort. Cambiar Email por SMS o por un servicio de
 * push notifications es un cambio de una sola línea en la composición.
 */
