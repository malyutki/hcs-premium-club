<?php

declare(strict_types=1);

return [
    App\Modules\SharedKernel\Infrastructure\Laravel\SharedKernelServiceProvider::class,
    App\Modules\Partners\Infrastructure\Laravel\PartnersServiceProvider::class,
    App\Modules\Office\Infrastructure\Laravel\OfficeServiceProvider::class,
    App\Modules\Academy\Infrastructure\Laravel\AcademyServiceProvider::class,
    App\Modules\Knowledge\Infrastructure\Laravel\KnowledgeServiceProvider::class,
    App\Modules\Programme\Infrastructure\Laravel\ProgrammeServiceProvider::class,
    App\Modules\Website\Infrastructure\Laravel\WebsiteServiceProvider::class,
];
