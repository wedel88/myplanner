<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class BcryptPassword implements ValidationRule
{
    /**
     * Verhindert Eingaben, die bcrypt nicht sicher verarbeiten kann.
     */
    public function validate(
        string $attribute,
        mixed $value,
        Closure $fail
    ): void {
        if (! is_string($value)) {
            return;
        }

        // bcrypt verarbeitet maximal 72 Bytes, nicht 72 Zeichen.
        if (strlen($value) > 72) {
            $fail(
                'Das Passwort darf maximal 72 UTF-8-Bytes enthalten.'
            );

            return;
        }

        // Nullbytes können bei der Passwortverarbeitung Fehler verursachen.
        if (str_contains($value, "\0")) {
            $fail('Das Passwort enthält unzulässige Zeichen.');
        }
    }
}
