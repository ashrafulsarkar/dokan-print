<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Setting;
use App\Support\Money;
use App\Support\SiteInfo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public pages: home, features, FAQ, about, contact and the legal pages (Vue/Inertia).
 * The words live in lang/{bn,en}/site.php and arrive as props, already filled in.
 */
class SiteController extends Controller
{
    /** Pages besides home, in footer order. */
    public const PAGES = ['features', 'faq', 'about', 'contact', 'privacy', 'terms', 'refund'];

    private const LEGAL = ['privacy', 'terms', 'refund'];

    /** Index of the "pricing and payment" group in site.faq.groups. */
    private const PRICING_FAQ = 3;

    public function home(): Response
    {
        $locale = app()->getLocale();
        $plans = Plan::query()->with('features')->where('is_active', true)->where('is_visible', true)
            ->orderBy('sort_order')->get()
            ->map(fn (Plan $p) => [
                'slug' => $p->slug,
                'name' => $p->name[$locale] ?? $p->slug,
                'price' => Money::short($p->monthly_price),
                'orders' => self::count($p->limit('orders_per_month'), 'site.home.orders', 'site.home.orders_unlimited'),
                'devices' => self::count($p->limit('devices'), 'site.home.devices', 'site.home.orders_unlimited'),
                'popular' => (bool) $p->is_popular,
            ]);

        $shared = self::shared('home');
        // These are templates for the plan lines above, not page text.
        unset($shared['content']['orders'], $shared['content']['orders_unlimited'], $shared['content']['devices']);

        return Inertia::render('site/Home', [
            ...$shared,
            'plans' => $plans,
            'faq' => collect(__('site.faq.groups', self::replacements()))->take(2)
                ->flatMap(fn ($g) => array_slice($g['items'], 0, 2))->values(),
        ]);
    }

    public function show(string $page): Response
    {
        $component = in_array($page, self::LEGAL, true) ? 'site/Legal' : 'site/'.ucfirst($page);

        return Inertia::render($component, self::shared($page));
    }

    /** Header, footer and the page's own words; also used by the pricing page. */
    public static function shared(string $page): array
    {
        $r = self::replacements();
        $content = $page === 'pricing' ? ['faq' => __('site.faq.groups', $r)[self::PRICING_FAQ]] : __("site.{$page}", $r);

        // Without a business name in the settings, "DokanPrint (operated by DokanPrint)" reads oddly.
        if (is_array($content) && array_key_exists('lead_plain', $content)) {
            if (! Setting::get('legal_name')) {
                $content['lead'] = $content['lead_plain'];
            }
            unset($content['lead_plain']);
        }

        return [
            'page' => $page,
            // The pricing page (its own controller) shows the "pricing and payment" questions.
            'content' => $content,
            'site' => [
                'nav' => __('site.nav'),
                'footer' => __('site.footer'),
                'cta' => __('site.cta', $r),
                'legal' => __('site.legal', ['date' => __('site.legal.date')]),
                'contact' => SiteInfo::contact(),
                'contactLabels' => __('site.contact.labels'),
                'contactNone' => __('site.contact.none'),
                'legalName' => SiteInfo::legalName(),
                'year' => SiteInfo::digits(date('Y')),
                'otherLocale' => app()->getLocale() === 'bn' ? 'en' : 'bn',
            ],
        ];
    }

    private static function replacements(): array
    {
        return [
            'app' => config('app.name'),
            'legal' => SiteInfo::legalName(),
            'retention' => SiteInfo::digits(SiteInfo::retentionHours()),
            'days' => SiteInfo::digits(SiteInfo::trialDays()),
        ];
    }

    private static function count(?int $value, string $key, string $unlimited): ?string
    {
        if ($value === null) {
            return null;
        }

        return $value < 0 ? __($unlimited) : __($key, ['count' => SiteInfo::digits($value)]);
    }
}
