<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Setting;
use App\Services\Agents\SitePages;
use App\Support\Channels;
use App\Support\Money;
use App\Support\SiteInfo;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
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

    public function home(Request $request): Response|HttpResponse
    {
        return self::respond($request, 'home', 'site/Home', $this->homeProps());
    }

    public function show(Request $request, string $page): Response|HttpResponse
    {
        $component = in_array($page, self::LEGAL, true) ? 'site/Legal' : 'site/'.ucfirst($page);

        return self::respond($request, $page, $component, self::shared($page));
    }

    /** The page for people, or the same words as Markdown for a client that asks for it. */
    public static function respond(Request $request, string $page, string $component, array $props): Response|HttpResponse
    {
        $pages = app(SitePages::class);

        if (SitePages::wantsMarkdown($request)) {
            return response($pages->markdown($page, $props), 200, ['Content-Type' => 'text/markdown; charset=UTF-8', 'Vary' => 'Accept']);
        }

        $response = Inertia::render($component, $props);

        // Visits inside the app get JSON, without a head or a body to fill.
        return $request->inertia() ? $response : $response->withViewData($pages->viewData($page, $props));
    }

    /** @return array<string, mixed> */
    public function homeProps(): array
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

        return [
            ...$shared,
            'plans' => $plans,
            'faq' => collect(__('site.faq.groups', self::replacements()))->take(2)
                ->flatMap(fn ($g) => array_slice($g['items'], 0, 2))->values(),
        ];
    }

    /** Header, footer and the page's own words; also used by the pricing page. */
    public static function shared(string $page): array
    {
        $r = self::replacements();
        $content = $page === 'pricing' ? ['faq' => __('site.faq.groups', $r)[self::PRICING_FAQ]] : __("site.{$page}", $r);

        if (in_array($page, ['home', 'features'], true)) {
            $content = self::withChannels($page, $content);
        }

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
            'site' => self::site(__("site.{$page}.title", $r), __("site.{$page}.description", $r), SitePages::url($page)),
        ];
    }

    /** Head tags, header and footer of any public page, the shop directory included. */
    public static function site(string $title, string $description, string $canonical, bool $noindex = false): array
    {
        return [
            'meta' => ['title' => $title, 'description' => $description, 'canonical' => $canonical, 'noindex' => $noindex],
            'nav' => __('site.nav'),
            'footer' => __('site.footer'),
            'cta' => __('site.cta', self::replacements()),
            'legal' => __('site.legal', ['date' => __('site.legal.date')]),
            'contact' => SiteInfo::contact(),
            'contactLabels' => __('site.contact.labels'),
            'contactNone' => __('site.contact.none'),
            'legalName' => SiteInfo::legalName(),
            'year' => SiteInfo::digits(date('Y')),
            'otherLocale' => app()->getLocale() === 'bn' ? 'en' : 'bn',
        ];
    }

    public static function replacements(): array
    {
        $all = Channels::names();
        $inbound = Channels::names(['telegram', 'whatsapp']);

        return [
            'app' => config('app.name'),
            'legal' => SiteInfo::legalName(),
            'retention' => SiteInfo::digits(SiteInfo::retentionHours()),
            'days' => SiteInfo::digits(SiteInfo::trialDays()),
            // Only the channels that are switched on are named anywhere.
            'channels_title' => implode(', ', $all),
            'channels_body' => trim(($inbound ? __('site.channels.inbound', ['list' => Channels::list($inbound, 'or')]).' ' : '')
                .($all ? __('site.channels.ready', ['list' => Channels::list($all, 'or')]) : '')),
            'channels_inline' => $all ? implode('/', $all).', ' : '',
            'channels_and' => Channels::list($all, 'and'),
            'channels_or' => Channels::list($all, 'or'),
            'notify' => $all ? __('site.channels.notify', ['list' => Channels::list($all, 'or')]) : '',
        ];
    }

    /** Drop or trim the Telegram/WhatsApp/SMS parts of a page while those channels are off. */
    private static function withChannels(string $page, array $content): array
    {
        $on = Channels::enabled();

        if ($page === 'home' && ! in_array(true, $on, true)) {
            $content['features'] = array_map(
                fn ($f) => $f['icon'] === 'chat' ? __('site.channels.fallback') : $f,
                $content['features'],
            );
        }

        if ($page === 'features') {
            $content['sections'] = array_values(array_filter(array_map(function ($section) use ($on) {
                if ($section['id'] !== 'channels') {
                    return $section;
                }
                if (! in_array(true, $on, true)) {
                    return null;
                }
                if (! $on['telegram'] && ! $on['whatsapp']) {
                    $section['body'] = $section['body_ready'];
                }
                unset($section['body_ready']);
                $section['points'] = array_values(array_filter(
                    $section['points'],
                    fn ($key) => $key === 'ready' || $on[$key],
                    ARRAY_FILTER_USE_KEY,
                ));

                return $section;
            }, $content['sections'])));
        }

        return $content;
    }

    private static function count(?int $value, string $key, string $unlimited): ?string
    {
        if ($value === null) {
            return null;
        }

        return $value < 0 ? __($unlimited) : __($key, ['count' => SiteInfo::digits($value)]);
    }
}
