<?php
// =============================================================
// EJERCICIO 3 — Arquitectura de Microservicios
// ApiGateway con enrutado, timeout y logging
// =============================================================

// ── Interfaz del cliente HTTP ─────────────────────────────────

interface HttpClientInterface {
    /**
     * Realiza una petición HTTP.
     *
     * @param string $method  GET | POST | PUT | DELETE
     * @param string $url     URL completa
     * @param array  $body    Cuerpo (para POST/PUT)
     * @param int    $timeout Segundos antes de lanzar TimeoutException
     * @return array          Respuesta decodificada
     * @throws TimeoutException
     * @throws HttpException
     */
    public function request(string $method, string $url, array $body = [], int $timeout = 3): array;
}

class TimeoutException extends RuntimeException {}
class HttpException    extends RuntimeException {}
class GatewayException extends RuntimeException {}

// ── Simulador HTTP (para poder ejecutar sin red) ──────────────

class FakeHttpClient implements HttpClientInterface {
    /** Mapa de URLs que deben simular timeout */
    private array $timeoutUrls = [];
    /** Mapa de URLs con respuesta fija */
    private array $responses   = [];
    /** Simula latencia base en milisegundos */
    private int   $latencyMs;

    public function __construct(int $latencyMs = 50) {
        $this->latencyMs = $latencyMs;
    }

    public function addResponse(string $url, array $response): self {
        $this->responses[$url] = $response;
        return $this;
    }

    public function addTimeout(string $url): self {
        $this->timeoutUrls[] = $url;
        return $this;
    }

    public function request(string $method, string $url, array $body = [], int $timeout = 3): array {
        usleep($this->latencyMs * 1000); // simula latencia

        if (in_array($url, $this->timeoutUrls, true)) {
            throw new TimeoutException("Timeout al conectar con {$url}");
        }
        if (isset($this->responses[$url])) {
            return $this->responses[$url];
        }
        throw new HttpException("404 Not Found: {$url}");
    }
}

// ── Logger simple ─────────────────────────────────────────────

class GatewayLogger {
    private array $log = [];

    public function record(string $method, string $service, float $elapsed, bool $success): void {
        $entry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'method'    => strtoupper($method),
            'service'   => $service,
            'elapsed_ms'=> round($elapsed * 1000, 2),
            'status'    => $success ? 'OK' : 'ERROR',
        ];
        $this->log[] = $entry;
        echo sprintf(
            "[LOG] %s | %-6s | %-10s | %7.2fms | %s\n",
            $entry['timestamp'],
            $entry['method'],
            $entry['service'],
            $entry['elapsed_ms'],
            $entry['status']
        );
    }

    public function getLog(): array {
        return $this->log;
    }
}

// ── ApiGateway ────────────────────────────────────────────────

class ApiGateway {
    /** Mapa servicio → URL base */
    private array $routes = [
        'users'    => 'http://user-service/api',
        'orders'   => 'http://order-service/api',
        'payments' => 'http://payment-service/api',
    ];

    private int $defaultTimeout = 3;

    public function __construct(
        private HttpClientInterface $http,
        private GatewayLogger       $logger
    ) {}

    /**
     * Enruta una petición al microservicio correspondiente.
     *
     * @param string $method  HTTP method
     * @param string $service Nombre del servicio ('users', 'orders', 'payments')
     * @param string $path    Ruta relativa, p.ej. '/users/42'
     * @param array  $body    Payload (POST/PUT)
     * @return array
     * @throws GatewayException si el servicio no existe o no responde
     */
    public function route(string $method, string $service, string $path = '', array $body = []): array {
        if (!isset($this->routes[$service])) {
            throw new GatewayException("Servicio desconocido: '{$service}'. Disponibles: " . implode(', ', array_keys($this->routes)));
        }

        $url   = $this->routes[$service] . $path;
        $start = microtime(true);

        try {
            $response = $this->http->request($method, $url, $body, $this->defaultTimeout);
            $elapsed  = microtime(true) - $start;
            $this->logger->record($method, $service, $elapsed, true);
            return $response;
        } catch (TimeoutException $e) {
            $elapsed = microtime(true) - $start;
            $this->logger->record($method, $service, $elapsed, false);
            return $this->errorResponse(504, "El servicio '{$service}' no respondió en {$this->defaultTimeout}s.");
        } catch (HttpException $e) {
            $elapsed = microtime(true) - $start;
            $this->logger->record($method, $service, $elapsed, false);
            return $this->errorResponse(502, $e->getMessage());
        }
    }

    private function errorResponse(int $code, string $message): array {
        return ['error' => true, 'code' => $code, 'message' => $message];
    }
}

// =============================================================
// Demo
// =============================================================

// Configurar el cliente HTTP falso con respuestas simuladas
$http = new FakeHttpClient(latencyMs: 40);

$http->addResponse('http://user-service/api/users/1',    ['id' => 1, 'name' => 'Ana Torres', 'active' => true]);
$http->addResponse('http://user-service/api/users',      [['id' => 1, 'name' => 'Ana'], ['id' => 2, 'name' => 'Luis']]);
$http->addResponse('http://order-service/api/orders',    [['id' => 'ord_001', 'total' => 120.50]]);
$http->addResponse('http://payment-service/api/charges', ['status' => 'approved', 'transaction' => 'txn_xyz']);
$http->addTimeout('http://payment-service/api/refunds'); // simula timeout

$logger  = new GatewayLogger();
$gateway = new ApiGateway($http, $logger);

echo "=== API Gateway — Demo ===\n\n";

echo "1) GET /users/1 → users\n";
$res = $gateway->route('GET', 'users', '/users/1');
echo "   Respuesta: " . json_encode($res) . "\n\n";

echo "2) GET /users → users\n";
$res = $gateway->route('GET', 'users', '/users');
echo "   Respuesta: " . json_encode($res) . "\n\n";

echo "3) GET /orders → orders\n";
$res = $gateway->route('GET', 'orders', '/orders');
echo "   Respuesta: " . json_encode($res) . "\n\n";

echo "4) POST /charges → payments\n";
$res = $gateway->route('POST', 'payments', '/charges', ['amount' => 50.00]);
echo "   Respuesta: " . json_encode($res) . "\n\n";

echo "5) POST /refunds → payments (timeout simulado)\n";
$res = $gateway->route('POST', 'payments', '/refunds', ['order_id' => 'ord_001']);
echo "   Respuesta: " . json_encode($res) . "\n\n";

echo "6) Servicio desconocido\n";
try {
    $gateway->route('GET', 'inventory', '/stock');
} catch (GatewayException $e) {
    echo "   GatewayException: {$e->getMessage()}\n\n";
}

echo "\n=== Log completo ===\n";
foreach ($logger->getLog() as $entry) {
    echo json_encode($entry) . "\n";
}
