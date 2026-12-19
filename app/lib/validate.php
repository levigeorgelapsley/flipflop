<?php
declare(strict_types=1);

/**
 * Validate input against rules and return the cleaned values.
 * Throws UserError with one plain-language message per field.
 *
 * Rules: required, email, phone, int, money, decimal, date, time, not_future, not_past,
 *        max:N (characters), min:N (characters), min_value:N, max_value:N, in:a,b,c,
 *        exists:table.column, password, same:field
 * A field without "required" may be empty; it is then returned as null.
 *
 * @param array<string, array{0:string, 1:string|array}> $rules  field => [label, rules]
 */
function validate(array $input, array $rules): array
{
    $clean = [];
    $errors = [];
    foreach ($rules as $field => [$label, $spec]) {
        $ruleList = is_array($spec) ? $spec : array_filter(explode('|', $spec));
        $raw = $input[$field] ?? null;
        $value = is_string($raw) ? trim($raw) : $raw;
        $required = in_array('required', $ruleList, true);

        if ($value === null || $value === '' || $value === []) {
            if ($required) {
                $errors[$field] = "Enter the $label.";
                if (preg_match('/_id$/', $field) || in_array($field, ['role', 'status', 'gender', 'record_type', 'pet_type_id'], true)) {
                    $errors[$field] = "Choose the $label.";
                }
            }
            $clean[$field] = null;
            continue;
        }
        if (is_array($value)) {
            $errors[$field] = "The $label is not valid.";
            continue;
        }
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;   // ids passed from code rather than from a form
        }

        $error = null;
        foreach ($ruleList as $rule) {
            [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
            $error = check_rule($name, $arg, $value, $label, $input);
            if ($error !== null) {
                break;
            }
            $value = normalise_value($name, $value);
        }
        if ($error !== null) {
            $errors[$field] = $error;
        }
        $clean[$field] = $value;
    }
    if ($errors) {
        throw new UserError('Please fix the highlighted fields.', $errors);
    }
    return $clean;
}

function check_rule(string $name, ?string $arg, string $value, string $label, array $input): ?string
{
    $len = mb_strlen($value);
    return match ($name) {
        'required' => null,
        'max' => $len > (int) $arg ? "Keep the $label to $arg characters or fewer (now $len)." : null,
        'min' => $len < (int) $arg ? "The $label needs at least $arg characters." : null,
        'email' => filter_var($value, FILTER_VALIDATE_EMAIL) && mb_strlen($value) <= 100 ? null : "Enter an email address like name@example.com.",
        'phone' => preg_match('/^\+?[0-9][0-9 \-()]{6,18}$/', $value) ? null : "Enter a phone number using digits, like 0917 123 4567.",
        'int' => preg_match('/^-?\d{1,9}$/', $value) ? null : "Enter the $label as a whole number.",
        'money', 'decimal' => preg_match('/^\d{1,8}(\.\d{1,2})?$/', str_replace(',', '', $value)) ? null : "Enter the $label as a number, like 250 or 250.50.",
        'date' => valid_date($value) ? null : "Enter the $label as a real date.",
        'time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d(:00)?$/', $value) ? null : "Enter the $label as a time, like 09:30.",
        'not_future' => $value > date('Y-m-d') ? "The $label cannot be in the future." : null,
        'not_past' => $value < date('Y-m-d') ? "The $label cannot be in the past." : null,
        'min_value' => (float) str_replace(',', '', $value) < (float) $arg ? "The $label must be at least $arg." : null,
        'max_value' => (float) str_replace(',', '', $value) > (float) $arg ? "The $label must be $arg or less." : null,
        'in' => in_array($value, explode(',', (string) $arg), true) ? null : "Choose one of the listed options for the $label.",
        'exists' => exists_check((string) $arg, $value) ? null : "Choose the $label from the list.",
        'password' => ($p = password_problem($value)) ? "Password: $p" : null,
        'same' => $value === trim((string) ($input[$arg] ?? '')) ? null : "The two passwords do not match.",
        default => throw new InvalidArgumentException("Unknown rule $name"),
    };
}

function normalise_value(string $rule, string $value): string
{
    return match ($rule) {
        'email' => mb_strtolower($value),
        'money', 'decimal' => number_format((float) str_replace(',', '', $value), 2, '.', ''),
        'time' => substr($value, 0, 5),
        default => $value,
    };
}

function valid_time(string $value): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d(:00)?$/', $value);
}

function valid_date(string $value): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value && $value >= '1900-01-01' && $value <= '2100-12-31';
}

/** exists:table.column[,extra=value]; identifiers are checked against a pattern, values are bound. */
function exists_check(string $arg, string $value): bool
{
    $parts = explode(',', $arg);
    [$table, $column] = explode('.', array_shift($parts));
    if (!preg_match('/^[a-z_]+$/', $table . $column)) {
        throw new InvalidArgumentException('Bad exists rule');
    }
    $sql = "SELECT 1 FROM $table WHERE $column = ?";
    $params = [$value];
    foreach ($parts as $cond) {
        [$c, $v] = explode('=', $cond, 2);
        if (!preg_match('/^[a-z_]+$/', $c)) {
            throw new InvalidArgumentException('Bad exists rule');
        }
        $sql .= " AND $c = ?";
        $params[] = $v;
    }
    return q_value($sql . ' LIMIT 1', $params) !== null;
}

/** Field error message for a form, from the last UserError. */
function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<p class="invalid-feedback d-block field-error" id="' . e($field) . '-error">' . e($errors[$field]) . '</p>' : '';
}
