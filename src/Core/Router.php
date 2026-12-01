<?php

namespace App\Core;

/**
 * A small router. routes/api.php lists every endpoint:
 *
 *   Route::get('/jobs/{id}', [JobController::class, 'jobGet'])->middleware(['auth', 'role']);
 *
 * Middleware names:
 *   auth                     must be logged in
 *   role                     logged in, any role (suspended accounts and unverified mobiles are stopped)
 *   role:admin               logged in with that role; several roles: role:student,employer
 *   role:...,+suspended      also lets a suspended account through (account standing, appeals)
 */
final class Route
{
    /** @var RouteEntry[] */
    private static array $routes = [];
    private static array $patterns = [];
    private static string $prefix = '';
    private static array $groupMiddleware = [];

    public static function get(string $uri, array $action): RouteEntry
    {
        return self::add('GET', $uri, $action);
    }

    public static function post(string $uri, array $action): RouteEntry
    {
        return self::add('POST', $uri, $action);
    }

    public static function put(string $uri, array $action): RouteEntry
    {
        return self::add('PUT', $uri, $action);
    }

    public static function delete(string $uri, array $action): RouteEntry
    {
        return self::add('DELETE', $uri, $action);
    }

    /** A rule for a {name} in every route, e.g. Route::pattern('id', '[0-9]{1,10}'). */
    public static function pattern(string $name, string $regex): void
    {
        self::$patterns[$name] = $regex;
    }

    /** Routes that share a URL prefix and middleware. */
    public static function group(string $prefix, array $middleware, \Closure $routes): void
    {
        [$oldPrefix, $oldMiddleware] = [self::$prefix, self::$groupMiddleware];
        self::$prefix .= '/' . trim($prefix, '/');
        self::$groupMiddleware = array_merge(self::$groupMiddleware, $middleware);
        $routes();
        [self::$prefix, self::$groupMiddleware] = [$oldPrefix, $oldMiddleware];
    }

    private static function add(string $method, string $uri, array $action): RouteEntry
    {
        $path = rtrim(self::$prefix . '/' . trim($uri, '/'), '/') ?: '/';
        $entry = new RouteEntry($method, $path, $action, self::$groupMiddleware);
        self::$routes[] = $entry;
        return $entry;
    }

    /**
     * Finds the route for this request.
     * Returns [RouteEntry, params] or [null, allowedMethods] when nothing matches.
     */
    public static function match(string $method, string $path): array
    {
        $allowed = [];
        foreach (self::$routes as $route) {
            $params = $route->matches($path, self::$patterns);
            if ($params === null) {
                continue;
            }
            if ($route->method === $method || ($method === 'HEAD' && $route->method === 'GET')) {
                return [$route, $params];
            }
            $allowed[] = $route->method;
        }
        return [null, array_values(array_unique($allowed))];
    }

    /** Every route (used by bin/routes.php). */
    public static function all(): array
    {
        return self::$routes;
    }
}

final class RouteEntry
{
    public array $middleware;
    private array $wheres = [];

    public function __construct(public string $method, public string $path, public array $action, array $middleware)
    {
        $this->middleware = $middleware;
    }

    public function middleware(array|string $names): self
    {
        $this->middleware = array_merge($this->middleware, (array) $names);
        return $this;
    }

    public function where(string $name, string $regex): self
    {
        $this->wheres[$name] = $regex;
        return $this;
    }

    /** The {name} values when $path fits this route, otherwise null. */
    public function matches(string $path, array $patterns): ?array
    {
        $names = [];
        $regex = preg_replace_callback('/\\\\\{([a-zA-Z_]+)\\\\\}/', function ($m) use (&$names, $patterns) {
            $names[] = $m[1];
            return '(' . ($this->wheres[$m[1]] ?? $patterns[$m[1]] ?? '[^/]+') . ')';
        }, preg_quote($this->path, '#'));
        if (!preg_match('#^' . $regex . '$#', $path, $m)) {
            return null;
        }
        return array_combine($names, array_map('rawurldecode', array_slice($m, 1))) ?: [];
    }
}

/** What a controller receives: the HTTP method, the path and the {name} values from the URL. */
final class Request
{
    public function __construct(public string $method, public string $path, private array $params = [])
    {
    }

    public function params(): array
    {
        return $this->params;
    }

    public function param(string $name, $default = null)
    {
        return $this->params[$name] ?? $default;
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        if ($key === 'HTTP_CONTENT_TYPE') {
            return $_SERVER['CONTENT_TYPE'] ?? $_SERVER[$key] ?? null;
        }
        return $_SERVER[$key] ?? null;
    }

    public function isMethodSafe(): bool
    {
        return in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true);
    }
}

/** A controller returns this to send a file (a document, a profile picture) instead of JSON. */
final class FileResponse
{
    public function __construct(public string $path, public array $headers = [])
    {
    }

    public function send(): void
    {
        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }
        header('Content-Length: ' . filesize($this->path));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            readfile($this->path);
        }
    }
}
