<?php

namespace App\Services\Agents;

use App\Http\Controllers\Site\SiteController;
use App\Models\Plan;
use App\Models\Setting;

/** schema.org JSON-LD for the public pages. Only facts from the settings and the plans. */
class StructuredData
{
    public function graph(string $page, array $props): array
    {
        $home = route('home');
        $url = $props['site']['meta']['canonical'];
        $graph = [$this->organization($home), $this->webSite($home), $this->webPage($page, $props, $home)];

        if (in_array($page, ['home', 'features', 'pricing'], true)) {
            $graph[] = $this->software($home);
        }

        $questions = match ($page) {
            'home' => collect($props['faq']),
            'faq' => collect($props['content']['groups'])->flatMap(fn ($g) => $g['items']),
            'pricing' => collect($props['content']['faq']['items']),
            default => collect(),
        };
        if ($questions->isNotEmpty()) {
            $graph[] = [
                '@type' => 'FAQPage',
                '@id' => "{$url}#faq",
                'mainEntity' => $questions->map(fn ($q) => [
                    '@type' => 'Question',
                    'name' => $q['q'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q['a']],
                ])->values()->all(),
            ];
        }

        foreach ($props['shops'] ?? (isset($props['shop']) ? [$props['shop']] : []) as $shop) {
            $graph[] = $this->shop($shop);
        }

        return ['@context' => 'https://schema.org', '@graph' => $graph];
    }

    private function organization(string $home): array
    {
        $phone = Setting::get('contact_phone');
        $email = Setting::get('contact_email');
        $address = Setting::get('contact_address');

        return array_filter([
            '@type' => 'Organization',
            '@id' => "{$home}#organization",
            'name' => config('app.name'),
            'legalName' => Setting::get('legal_name'),
            'url' => $home,
            'logo' => url('/icons/icon-512.png'),
            'description' => __('site.footer.blurb'),
            'telephone' => $phone ? "+88{$phone}" : null,
            'email' => $email,
            'address' => $address ? ['@type' => 'PostalAddress', 'streetAddress' => $address, 'addressCountry' => 'BD'] : null,
            'areaServed' => ['@type' => 'Country', 'name' => 'Bangladesh'],
            'contactPoint' => $phone || $email ? array_filter([
                '@type' => 'ContactPoint',
                'contactType' => 'customer support',
                'telephone' => $phone ? "+88{$phone}" : null,
                'email' => $email,
                'url' => route('site.contact'),
                'availableLanguage' => ['bn', 'en'],
            ]) : null,
            // Only profiles the admin entered; nothing is guessed.
            'sameAs' => array_values(array_filter([Setting::get('contact_facebook')])),
        ]);
    }

    /** A shop in the directory, with only what its page shows. */
    private function shop(array $s): array
    {
        return array_filter([
            '@type' => 'LocalBusiness',
            '@id' => $s['page_url'],
            'name' => $s['name'],
            'url' => $s['page_url'],
            'telephone' => $s['phone'],
            'image' => $s['logo_url'],
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $s['address'],
                'addressLocality' => $s['upazila'],
                'addressRegion' => $s['district_name'],
                'addressCountry' => 'BD',
            ]),
            'geo' => $s['latitude'] !== null
                ? ['@type' => 'GeoCoordinates', 'latitude' => $s['latitude'], 'longitude' => $s['longitude']]
                : null,
        ]);
    }

    private function webSite(string $home): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => "{$home}#website",
            'name' => config('app.name'),
            'url' => $home,
            'inLanguage' => ['bn', 'en'],
            'publisher' => ['@id' => "{$home}#organization"],
        ];
    }

    private function webPage(string $page, array $props, string $home): array
    {
        $meta = $props['site']['meta'];

        return [
            '@type' => match ($page) {
                'about' => 'AboutPage',
                'contact' => 'ContactPage',
                default => 'WebPage',
            },
            '@id' => $meta['canonical'],
            'url' => $meta['canonical'],
            'name' => $meta['title'],
            'description' => $meta['description'],
            'inLanguage' => app()->getLocale(),
            'isPartOf' => ['@id' => "{$home}#website"],
            'about' => ['@id' => "{$home}#organization"],
        ];
    }

    private function software(string $home): array
    {
        $locale = app()->getLocale();

        return [
            '@type' => 'SoftwareApplication',
            '@id' => "{$home}#software",
            'name' => config('app.name'),
            'url' => $home,
            'description' => __('site.home.description', SiteController::replacements()),
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web, Windows',
            'publisher' => ['@id' => "{$home}#organization"],
            'offers' => Plan::query()->where('is_active', true)->where('is_visible', true)->orderBy('sort_order')->get()
                ->map(fn (Plan $p) => [
                    '@type' => 'Offer',
                    'name' => $p->name[$locale] ?? $p->slug,
                    'url' => route('pricing'),
                    'price' => number_format($p->monthly_price / 100, 2, '.', ''),
                    'priceCurrency' => 'BDT',
                    'priceSpecification' => [
                        '@type' => 'UnitPriceSpecification',
                        'price' => number_format($p->monthly_price / 100, 2, '.', ''),
                        'priceCurrency' => 'BDT',
                        'unitCode' => 'MON',
                    ],
                ])->all(),
        ];
    }
}
