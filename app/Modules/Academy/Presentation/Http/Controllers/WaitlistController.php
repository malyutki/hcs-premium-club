<?php

declare(strict_types=1);

namespace App\Modules\Academy\Presentation\Http\Controllers;

use App\Modules\Academy\Application\JoinWaitlist;
use App\Modules\SharedKernel\Domain\EmailAddress;
use App\Modules\SharedKernel\Infrastructure\Http\FieldErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

// POST /api/lista-akademii: e-mail i opcjonalne miasto z resources/content/akademia.php. Te same zabezpieczenia co rejestracja.
final class WaitlistController
{
    public function __invoke(Request $request, JoinWaitlist $join): JsonResponse
    {
        $input = $request->json()->all();

        // Pułapka na boty: ta sama odpowiedź co przy sukcesie, nic nie zapisujemy.
        if (is_string($input['firma'] ?? null) && trim($input['firma']) !== '') {
            return new JsonResponse(['ok' => true]);
        }

        $akademia = require resource_path('content/akademia.php');
        $validator = Validator::make($input, [
            'email' => ['required', 'string', 'max:255', 'regex:' . EmailAddress::FORM_PATTERN, 'email:rfc'],
            'miasto' => ['nullable', 'string', Rule::in($akademia['miasta'])],
            'utm_source' => ['nullable', 'string', 'max:200'],
            'utm_medium' => ['nullable', 'string', 'max:200'],
            'utm_campaign' => ['nullable', 'string', 'max:200'],
            'utm_content' => ['nullable', 'string', 'max:200'],
        ]);

        if ($validator->fails()) {
            return FieldErrors::response($validator, ['email' => 'email', 'miasto' => 'select']);
        }

        $join->handle($validator->validated(), (string) $akademia['administrator_wersja']);

        return new JsonResponse(['ok' => true]);
    }
}
