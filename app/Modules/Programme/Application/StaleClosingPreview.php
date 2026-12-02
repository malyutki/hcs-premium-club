<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use InvalidArgumentException;

// Biuro potwierdziło podgląd, który przestał być aktualny: zastosowanie wymaga ponownego sprawdzenia.
final class StaleClosingPreview extends InvalidArgumentException
{
}
