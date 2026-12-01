<?php
/** Lists every API route and the middleware that protects it:  php bin/routes.php */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../routes/api.php';

$routes = App\Core\Route::all();
foreach ($routes as $r) {
    printf("%-7s %-42s %-48s %s\n", $r->method, $r->path, str_replace('App\\Controllers\\', '', $r->action[0]) . '@' . $r->action[1], implode(' ', $r->middleware));
}
echo PHP_EOL, count($routes), " routes", PHP_EOL;
