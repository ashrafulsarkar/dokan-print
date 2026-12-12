@php
    $ld = [
        '@context' => 'https://schema.org',
        '@type' => 'LocalBusiness',
        'name' => $s['name'],
        'url' => $s['page_url'],
        'telephone' => $s['phone'],
        'address' => array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $s['address'],
            'addressLocality' => $s['upazila'],
            'addressRegion' => $s['district_name'],
            'addressCountry' => 'BD',
        ]),
    ];
    if ($s['latitude'] !== null) {
        $ld['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => $s['latitude'], 'longitude' => $s['longitude']];
    }
    if ($s['logo_url']) {
        $ld['image'] = $s['logo_url'];
    }
@endphp
<script type="application/ld+json">{!! json_encode(array_filter($ld, fn ($v) => $v !== null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
