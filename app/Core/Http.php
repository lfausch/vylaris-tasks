<?php
declare(strict_types=1);

namespace VT\Core;

final class Request
{
    public string $method;
    public string $path;
    public array $query;
    public array $body = [];
    public array $files;
    public array $params = [];

    public function __construct()
    {
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $uri = rawurldecode($uri);
        $base = base_path();
        if ($base !== '' && str_starts_with($uri, $base)) $uri = substr($uri, strlen($base));
        if (str_starts_with($uri, '/index.php')) $uri = substr($uri, 10);
        $this->path = '/' . trim($uri, '/');
        $this->query = $_GET;
        $this->files = $_FILES;
        $ct = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains($ct, 'application/json')) {
            $raw = file_get_contents('php://input', false, null, 0, 4 * 1024 * 1024);
            $j = json_decode($raw ?: '', true);
            $this->body = is_array($j) ? $j : [];
        } else {
            $this->body = $_POST;
        }
    }

    public function input(string $k, mixed $d = null): mixed
    {
        return $this->body[$k] ?? $this->query[$k] ?? $d;
    }

    public function str(string $k, string $d = ''): string
    {
        $v = $this->input($k, $d);
        return is_scalar($v) ? trim((string)$v) : $d;
    }

    public function int(string $k, ?int $d = null): ?int
    {
        $v = $this->input($k);
        return is_numeric($v) ? (int)$v : $d;
    }

    public function header(string $name): string
    {
        $k = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return (string)($_SERVER[$k] ?? '');
    }

    public function isApi(): bool
    {
        return str_starts_with($this->path, '/api/');
    }
}

final class HttpError extends \RuntimeException
{
    public function __construct(public int $status, string $message, public string $errorCode = 'error', public array $extra = [])
    {
        parent::__construct($message);
    }
}

final class Router
{
    private array $routes = [];

    public function add(string $method, string $pattern, callable|array $handler, array $opts = []): void
    {
        $re = preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern);
        $this->routes[] = [$method, '#^' . $re . '$#', $handler, $opts];
    }

    public function get(string $p, callable|array $h, array $o = []): void { $this->add('GET', $p, $h, $o); }
    public function post(string $p, callable|array $h, array $o = []): void { $this->add('POST', $p, $h, $o); }
    public function put(string $p, callable|array $h, array $o = []): void { $this->add('PUT', $p, $h, $o); }
    public function patch(string $p, callable|array $h, array $o = []): void { $this->add('PATCH', $p, $h, $o); }
    public function delete(string $p, callable|array $h, array $o = []): void { $this->add('DELETE', $p, $h, $o); }

    /** @return array{0:callable|array,1:array,2:array}|null */
    public function match(Request $r): ?array
    {
        $pathMatched = false;
        foreach ($this->routes as [$m, $re, $h, $o]) {
            if (preg_match($re, $r->path, $mm)) {
                $pathMatched = true;
                if ($m !== $r->method) continue;
                $params = array_filter($mm, 'is_string', ARRAY_FILTER_USE_KEY);
                return [$h, $params, $o];
            }
        }
        if ($pathMatched) throw new HttpError(405, t('err.method'), 'method_not_allowed');
        return null;
    }
}
