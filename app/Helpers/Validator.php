<?php

declare(strict_types=1);

namespace App\Helpers;

class Validator
{
    public static function required(array $data, array $fields): array
    {
        $errors = [];
        foreach ($fields as $field) {
            if (!isset($data[$field]) || (is_string($data[$field]) && trim($data[$field]) === '')) {
                $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required.';
            }
        }
        return $errors;
    }

    public static function numeric(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    public static function money(mixed $value): float
    {
        return round(max(0.0, self::numeric($value)), 2);
    }

    public static function email(string $email): bool
    {
        return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
    }
}
