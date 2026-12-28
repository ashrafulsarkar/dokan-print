<?php

namespace App\Http\Controllers\Directory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Site\SiteController;
use App\Models\Shop;
use App\Services\Agents\McpServer;
use App\Services\Agents\SitePages;
use App\Services\Directory\ShopDirectory;
use App\Support\Areas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Inertia\Response;

/**
 * "কাছের দোকান খুঁজুন" (§5.6): public pages like the others, readable without JavaScript —
 * /shops, /shops/{district}, /shops/{district}/{upazila}, /shop/{slug} and sitemap.xml.
 */
class DirectoryController extends Controller
{
    public function __construct(private ShopDirectory $directory) {}

    public function index(Request $request): Response|HttpResponse
    {
        $data = $request->validate([
            'district' => ['nullable', 'string', 'max:40'],
            'upazila' => ['nullable', 'string', 'max:60'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ]);
        $district = Areas::normalizeDistrict($data['district'] ?? null);
        $near = isset($data['lat'], $data['lng']);
        $shops = $near || $district ? $this->directory->search([
            'district' => $district,
            'upazila' => $data['upazila'] ?? null,
            'lat' => $near ? (float) $data['lat'] : null,
            'lng' => $near ? (float) $data['lng'] : null,
        ]) : null;

        return SiteController::respond($request, 'shops', 'site/Shops', [
            ...$this->list($shops, $near ? __('directory.none_near', ['km' => ShopDirectory::RADIUS_KM]) : __('directory.none')),
            // The customer's position is only used for this search; tell robots not to index it.
            'site' => SiteController::site(__('directory.title'), __('directory.intro'), route('directory.index'), $near),
            'districts' => collect(Areas::districts())->map(fn ($d, $slug) => ['slug' => $slug, 'name' => Areas::districtName($slug)])->values(),
            'areas' => $this->directory->areas()->map(fn ($area, $slug) => [
                'slug' => $slug,
                'name' => $area['name'],
                'count' => $area['count'],
                'url' => route('directory.district', $slug),
                'upazilas' => self::upazilas($area['upazilas'], $slug),
            ])->values(),
            'district' => $district,
            'upazila' => $data['upazila'] ?? null,
        ]);
    }

    public function district(Request $request, string $district): Response|HttpResponse
    {
        abort_unless(isset(Areas::districts()[$district]), 404);

        return $this->area(
            $request,
            Areas::districtName($district),
            route('directory.district', $district),
            $this->directory->search(['district' => $district]),
            self::upazilas($this->directory->areas()[$district]['upazilas'] ?? [], $district),
        );
    }

    public function upazila(Request $request, string $district, string $upazila): Response|HttpResponse
    {
        abort_unless(isset(Areas::districts()[$district]), 404);
        $shops = $this->directory->search(['district' => $district, 'upazila' => $upazila]);
        abort_if($shops->isEmpty(), 404);

        return $this->area(
            $request,
            $shops->first()['upazila'].', '.Areas::districtName($district),
            route('directory.upazila', [$district, $upazila]),
            $shops,
            crumbs: [['label' => Areas::districtName($district), 'url' => route('directory.district', $district)]],
        );
    }

    public function shop(Request $request, string $slug): Response|HttpResponse|RedirectResponse
    {
        $shop = $this->directory->find($slug);

        // An old link of a listed shop: send search engines and visitors to the current one.
        if (! $shop && ($moved = Shop::findBySlug($slug)) && $moved->slug !== $slug && $this->directory->find($moved->slug)) {
            return redirect()->route('directory.shop', $moved->slug, 301);
        }
        abort_unless($shop, 404);
        $card = self::present($this->directory->card($shop));

        return SiteController::respond($request, 'shop', 'site/ShopPage', [
            'page' => 'shop',
            'content' => __('directory'),
            'site' => SiteController::site(
                $card['name'].($card['area'] ? ' — '.$card['area'] : ''),
                __('directory.meta', ['area' => $card['area'] ?: $card['name']]),
                route('directory.shop', $slug),
            ),
            'crumbs' => self::crumbs(array_filter([
                $card['district'] ? ['label' => $card['district_name'], 'url' => route('directory.district', $card['district'])] : null,
                $card['district'] && $card['upazila_slug']
                    ? ['label' => $card['upazila'], 'url' => route('directory.upazila', [$card['district'], $card['upazila_slug']])]
                    : null,
            ])),
            'shop' => $card,
        ]);
    }

    /** The page of a district or an upazila. */
    private function area(Request $request, string $title, string $url, Collection $shops, array $upazilas = [], array $crumbs = []): Response|HttpResponse
    {
        return SiteController::respond($request, 'shop_area', 'site/ShopArea', [
            ...$this->list($shops, __('directory.none')),
            'site' => SiteController::site(__('directory.shops_in', ['area' => $title]), __('directory.meta', ['area' => $title]), $url),
            'crumbs' => self::crumbs($crumbs),
            'upazilas' => $upazilas,
        ]);
    }

    /** @return array<string, mixed> Words and cards of a page with a list; null means nothing was searched yet. */
    private function list(?Collection $shops, string $none): array
    {
        return [
            'page' => 'shops',
            'content' => __('directory'),
            'shops' => $shops?->map(self::present(...))->values(),
            'countText' => $shops ? trans_choice('directory.count', $shops->count(), ['count' => $shops->count()]) : null,
            'none' => $none,
        ];
    }

    /** A directory card with its lines in the visitor's language. */
    private static function present(array $card): array
    {
        return [
            ...Arr::except($card, ['id', 'updated_on']),
            'area' => collect([$card['upazila'], $card['district_name']])->filter()->join(', '),
            'distance_text' => $card['distance_km'] !== null ? __('directory.km', ['km' => $card['distance_km']]) : null,
            'photo_text' => $card['photo_from'] ? __('directory.photo_from', ['price' => $card['photo_from']]) : null,
            'services' => array_map(fn ($s) => __("directory.services.{$s}"), $card['services']),
        ];
    }

    /** @return list<array{slug: string, name: string, count: int, url: string}> */
    private static function upazilas(array $upazilas, string $district): array
    {
        return collect($upazilas)->map(fn ($u, $slug) => [
            'slug' => (string) $slug,
            'name' => $u['name'],
            'count' => $u['count'],
            'url' => route('directory.upazila', [$district, $slug]),
        ])->values()->all();
    }

    /** @return list<array{label: string, url: string}> */
    private static function crumbs(array $crumbs): array
    {
        return [['label' => __('directory.title'), 'url' => route('directory.index')], ...array_values($crumbs)];
    }

    /** Private pages stay out of search results; the sitemap URL must be absolute. */
    public function robots(): HttpResponse
    {
        // Content Signals (contentsignals.org): searching and answering from the site is welcome,
        // training on it is not.
        $lines = ['User-agent: *', 'Content-Signal: search=yes, ai-input=yes, ai-train=no', 'Disallow: /dashboard', 'Disallow: /admin', 'Disallow: /o/', 'Disallow: /api/', 'Sitemap: '.route('sitemap')];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(SitePages $pages, McpServer $mcp): HttpResponse
    {
        // Always the Bangla words, so a visitor's language does not look like a change.
        app()->setLocale('bn');
        $urls = [];
        foreach (SitePages::PAGES as $page) {
            $urls[SitePages::url($page)] = $pages->lastChanged($page, $pages->markdown($page, $mcp->props($page)));
        }

        // A list changes when one of its shops does.
        $shops = $this->directory->search(['district' => null]);
        $newest = fn ($list) => $list->max('updated_on');
        $urls[route('directory.index')] = $newest($shops);

        foreach ($this->directory->areas() as $district => $area) {
            $inDistrict = $shops->where('district', $district);
            $urls[route('directory.district', $district)] = $newest($inDistrict);
            foreach (array_keys($area['upazilas']) as $upazila) {
                $urls[route('directory.upazila', [$district, $upazila])] = $newest($inDistrict->where('upazila_slug', $upazila));
            }
        }

        foreach ($shops as $shop) {
            $urls[$shop['page_url']] = $shop['updated_on'];
        }

        return response()->view('directory.sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
