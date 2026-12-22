<?php

namespace App\Support;

class PersonNameTitle
{
    public static function format(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return mb_convert_case($value, MB_CASE_TITLE, 'UTF-8');
    }
}
