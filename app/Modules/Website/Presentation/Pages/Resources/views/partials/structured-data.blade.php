@php
    $organization = [
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        'name' => 'PRO-NOO-BIOTICS Sp. z o.o.',
        'url' => config('hcds.canonical_base'),
        'telephone' => '+48531198828',
        'email' => 'sekretariat@pro-noo-biotics.com',
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => 'ul. Warszawska 39',
            'postalCode' => '35-205',
            'addressLocality' => 'Rzeszów',
            'addressCountry' => 'PL',
        ],
    ];
    $faq = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(static fn (array $item): array => [
            '@type' => 'Question',
            'name' => $item[0],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item[1]],
        ], require resource_path('content/pytania.php')),
    ];
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;
@endphp
<script type="application/ld+json">{!! json_encode($organization, $flags) !!}</script>
<script type="application/ld+json">{!! json_encode($faq, $flags) !!}</script>
