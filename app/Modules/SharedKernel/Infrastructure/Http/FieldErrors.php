<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Infrastructure\Http;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\JsonResponse;

// Błędy pól w kształcie {"errors": {"pole": "kod"}}; app.js zamienia kody na komunikaty z v1 (MESSAGES).
final class FieldErrors
{
    public const string REQUIRED = 'required';

    /**
     * @param  array<string, string>  $codes  kod pola przy błędnej wartości, np. ['email' => 'email']
     * @param  list<string>  $codeWhenMissing  pola, które także przy braku wartości dostają swój kod (lista wyboru, zgody), jak w v1
     */
    public static function response(Validator $validator, array $codes, array $codeWhenMissing = []): JsonResponse
    {
        $errors = [];
        foreach ($validator->failed() as $field => $rules) {
            $missing = array_key_exists('Required', $rules);
            $code = $codes[$field] ?? self::REQUIRED;
            $errors[$field] = $missing && ! in_array($field, $codeWhenMissing, true) ? self::REQUIRED : $code;
        }

        return new JsonResponse(['errors' => $errors], 422);
    }
}
