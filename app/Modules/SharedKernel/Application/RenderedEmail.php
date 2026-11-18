<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Application;

final readonly class RenderedEmail
{
    public function __construct(
        public string $subject,
        public string $body,
    ) {
    }
}
