<?php
/**
 * Small database helpers. The connection and q(), row(), rows(), val() are in kk_core.php.
 */

/** "?, ?, ?" for an IN (...) list. */
function placeholders(array $items): string
{
    return implode(',', array_fill(0, count($items), '?'));
}

/** True when a PDOException is MySQL's "duplicate entry" error (unique key violated). */
function is_duplicate(PDOException $e): bool
{
    return (int) ($e->errorInfo[1] ?? 0) === 1062;
}

