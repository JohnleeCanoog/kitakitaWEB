<?php
/**
 * Input validation. Collect every problem first, then call done() once so the
 * client gets all the messages in a single response:
 *
 *     $v = new InputValidator(json_body());
 *     $title = $v->text('title', 4, 100);
 *     $pay   = $v->number('pay_amount', 0.01, 1000000);
 *     $v->done();            // throws 422 with { fields: { title: "...", ... } } if anything failed
 */
final class InputValidator
{
    public array $errors = [];

    public function __construct(private array $in)
    {
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->in);
    }

    private function raw(string $key)
    {
        return $this->in[$key] ?? null;
    }

    private function err(string $key, string $message): void
    {
        $this->errors[$key] ??= $message;
    }

    private function blank($v): bool
    {
        return $v === null || (is_string($v) && trim($v) === '');
    }

    private function length(string $s): int
    {
        return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
    }

    /** Text with a length range. Blank optional text becomes null. */
    public function text(string $key, int $min, int $max, bool $required = true, bool $multiline = false): ?string
    {
        $v = $this->raw($key);
        if ($this->blank($v)) {
            if ($required) {
                $this->err($key, 'This field is required.');
            }
            return null;
        }
        if (!is_string($v)) {
            $this->err($key, 'Must be text.');
            return null;
        }
        $v = trim(str_replace("\r\n", "\n", $v));
        $forbidden = $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (preg_match($forbidden, $v)) {
            $this->err($key, $multiline ? 'Contains characters that are not allowed.' : 'Must be a single line of text.');
            return null;
        }
        $len = $this->length($v);
        if ($len < $min) {
            $this->err($key, "Must be at least $min characters.");
            return null;
        }
        if ($len > $max) {
            $this->err($key, "Must be at most $max characters.");
            return null;
        }
        return $v;
    }

    /** Valid email, lower-cased (the SQL header says to store emails in lowercase). */
    public function email(string $key = 'email'): ?string
    {
        $v = $this->raw($key);
        if (!is_string($v) || trim($v) === '') {
            $this->err($key, 'Please enter your email address.');
            return null;
        }
        $v = email_normalize($v);
        if ($v === null) {
            $this->err($key, EMAIL_MSG_INVALID);
            return null;
        }
        return $v;
    }

    /** Philippine mobile number, returned as +639XXXXXXXXX. */
    public function mobile(string $key = 'mobile_number'): ?string
    {
        $v = $this->raw($key);
        if ($this->blank($v)) {
            $this->err($key, 'Please enter your mobile number.');
            return null;
        }
        $n = mobile_normalize($v);
        if ($n === null) {
            $this->err($key, MOBILE_MSG_INVALID);
            return null;
        }
        return $n;
    }

    /** Password: 6+ characters (same as the web form). Max 72 bytes because bcrypt ignores the rest. */
    public function password(string $key = 'password'): ?string
    {
        $v = $this->raw($key);
        if (!is_string($v) || $v === '') {
            $this->err($key, 'Please enter a password.');
            return null;
        }
        // Strong password rule: at least 8 characters with a letter and a number.
        if (strlen($v) < 8 || !preg_match('/[A-Za-z]/', $v) || !preg_match('/\d/', $v)) {
            $this->err($key, 'Use at least 8 characters, with a letter and a number.');
            return null;
        }
        if (strlen($v) > 72) {
            $this->err($key, 'Must be at most 72 characters.');
            return null;
        }
        return $v;
    }

    /** Phone number like "0917 111 2222" or "+63 917 111 2222". */
    public function phone(string $key, bool $required): ?string
    {
        $v = $this->raw($key);
        if ($this->blank($v)) {
            if ($required) {
                $this->err($key, 'Please enter a contact number.');
            }
            return null;
        }
        if (!is_string($v) || !preg_match('/^[0-9 +\-]{7,20}$/', trim($v))) {
            $this->err($key, 'Please enter a valid contact number (digits, spaces, + and - only).');
            return null;
        }
        return trim($v);
    }

    /** Whole number in a range. Accepts 5 or "5". */
    public function int(string $key, int $min, int $max, bool $required = true, ?int $default = null): ?int
    {
        $v = $this->raw($key);
        if ($this->blank($v)) {
            if ($required && $default === null) {
                $this->err($key, 'This field is required.');
            }
            return $default;
        }
        if (is_string($v) && preg_match('/^-?\d+$/', trim($v))) {
            $v = (int) $v;
        }
        if (!is_int($v)) {
            $this->err($key, 'Must be a whole number.');
            return null;
        }
        if ($v < $min || $v > $max) {
            $this->err($key, "Must be between $min and $max.");
            return null;
        }
        return $v;
    }

    /** Decimal number (rounded to 2 places) in a range. */
    public function number(string $key, float $min, float $max, bool $required = true): ?float
    {
        $v = $this->raw($key);
        if ($this->blank($v)) {
            if ($required) {
                $this->err($key, 'This field is required.');
            }
            return null;
        }
        if (is_bool($v) || !is_numeric($v)) {
            $this->err($key, 'Must be a number.');
            return null;
        }
        $v = round((float) $v, 2);
        if ($v < $min || $v > $max) {
            $this->err($key, "Must be between $min and $max.");
            return null;
        }
        return $v;
    }

    /** Latitude/longitude style number with more decimal places. */
    public function coordinate(string $key, float $min, float $max): ?float
    {
        $v = $this->raw($key);
        if ($this->blank($v)) {
            return null;
        }
        if (is_bool($v) || !is_numeric($v) || (float) $v < $min || (float) $v > $max) {
            $this->err($key, "Must be a number between $min and $max.");
            return null;
        }
        return round((float) $v, 6);
    }

    /** One of a fixed list of values. */
    public function enum(string $key, array $allowed, bool $required = true, ?string $default = null): ?string
    {
        $v = $this->raw($key);
        if ($this->blank($v)) {
            if ($required && $default === null) {
                $this->err($key, 'This field is required.');
            }
            return $default;
        }
        if (!is_string($v) || !in_array($v, $allowed, true)) {
            $this->err($key, 'Must be one of: ' . implode(', ', $allowed) . '.');
            return null;
        }
        return $v;
    }

    /** A date/time such as "2026-11-05 08:00" or an ISO string. Returns "Y-m-d H:i:s" (Manila time). */
    public function datetime(string $key): ?string
    {
        $v = $this->raw($key);
        if ($this->blank($v)) {
            return null;
        }
        $ts = is_string($v) ? strtotime($v) : false;
        if ($ts === false) {
            $this->err($key, 'Please use a date like 2026-11-05 08:00.');
            return null;
        }
        return date('Y-m-d H:i:s', $ts);
    }

    /** A list of short strings. Accepts ["Excel","Canva"] or "Excel, Canva". */
    public function stringList(string $key, int $maxItems, int $maxLength): array
    {
        $v = $this->raw($key);
        if ($v === null || $v === '') {
            return [];
        }
        if (is_string($v)) {
            $v = explode(',', $v);
        }
        if (!is_array($v)) {
            $this->err($key, 'Must be a list of text values.');
            return [];
        }
        $out = [];
        foreach ($v as $item) {
            if (!is_string($item)) {
                $this->err($key, 'Every item must be text.');
                return [];
            }
            $item = trim(preg_replace('/\s+/u', ' ', $item) ?? '');
            if ($item === '') {
                continue;
            }
            if ($this->length($item) > $maxLength) {
                $this->err($key, "Each item must be at most $maxLength characters.");
                return [];
            }
            $out[mb_strtolower($item, 'UTF-8')] = $item;   // de-duplicate, ignoring case
        }
        if (count($out) > $maxItems) {
            $this->err($key, "At most $maxItems items.");
            return [];
        }
        return array_values($out);
    }

    /** Call once at the end. Sends a 422 with every problem found. */
    public function done(): void
    {
        if ($this->errors) {
            fail(422, 'Please fix the highlighted fields.', $this->errors);
        }
    }

}
