<?php
/**
 * HTTP helpers: JSON in, JSON out, errors, and basic request protection.
 *
 * Every response looks like one of these:
 *   { "ok": true,  "data": ... }
 *   { "ok": false, "error": { "message": "...", "fields": { "email": "..." } } }
 */

/** An error we want the client to see. Throw it with fail(). */
final class ApiError extends RuntimeException
{
    public function __construct(public int $status, string $message, public array $fields = [])
    {
        parent::__construct($message);
    }
}

/** Stops the request with an error response. Usage: fail(404, 'Job not found.'); */
function fail(int $status, string $message, array $fields = [])
{
    throw new ApiError($status, $message, $fields);
}

/** Lets a handler pick a non-200 success code: response_status(201); */
function response_status(?int $set = null): int
{
    static $status = 200;
    if ($set !== null) {
        $status = $set;
    }
    return $status;
}

/** Reads ?limit= and ?offset= from the URL with safe bounds. */
function paging(int $defaultLimit = 50, int $maxLimit = 200): array
{
    $limit = filter_var($_GET['limit'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $maxLimit]]);
    $offset = filter_var($_GET['offset'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    return [$limit === false || $limit === null ? $defaultLimit : $limit, $offset === false || $offset === null ? 0 : $offset];
}

/** A query-string value as trimmed text ('' when missing). */
function query_text(string $name): string
{
    $v = $_GET[$name] ?? '';
    return is_string($v) ? trim($v) : '';
}
