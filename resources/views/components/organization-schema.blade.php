@php
    $organization = [
        '@type' => 'Organization',
        '@id' => \App\Support\PublicSeo::ORIGIN.'/#organization',
        'name' => 'Famewoven',
        'url' => \App\Support\PublicSeo::ORIGIN.'/',
        'logo' => [
            '@type' => 'ImageObject',
            '@id' => \App\Support\PublicSeo::ORIGIN.'/#logo',
            'url' => \App\Support\PublicSeo::ORIGIN.'/images/icon.png',
            'contentUrl' => \App\Support\PublicSeo::ORIGIN.'/images/icon.png',
            'width' => 512,
            'height' => 512,
            'caption' => 'Famewoven logo',
        ],
        'image' => \App\Support\PublicSeo::ORIGIN.'/images/icon.png',
        'description' => 'Famewoven helps AI, SaaS, and technology brands build measurable creator marketing campaigns through strategy, creator selection, content, and performance reporting.',
        'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Dhaka', 'addressCountry' => 'BD'],
        'sameAs' => ['https://x.com/famewoven', 'https://www.linkedin.com/company/famewoven'],
    ];
    foreach (config('site.leadership') as $leader) {
        if ($leader['role'] === 'Founder') {
            $organization['founder'] = [
                '@type' => 'Person',
                '@id' => \App\Support\PublicSeo::ORIGIN.'/#founder',
                'name' => $leader['name'],
                'jobTitle' => $leader['role'],
            ];
        }
    }
@endphp
<script type="application/ld+json">
{!! \Illuminate\Support\Js::encode([
    '@context' => 'https://schema.org',
    '@graph' => [$organization, ...$pageNodes],
]) !!}
</script>
