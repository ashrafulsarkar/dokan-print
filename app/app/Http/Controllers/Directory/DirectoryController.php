<?php

namespace App\Http\Controllers\Directory;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Services\Agents\McpServer;
use App\Services\Agents\SitePages;
use App\Services\Directory\ShopDirectory;
use App\Support\Areas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * "কাছের দোকান খুঁজুন" (§5.6): plain server-rendered HTML pages for search engines —
 * /shops, /shops/{district}, /shops/{district}/{upazila}, /shop/{slug} and sitemap.xml.
 */
class DirectoryController extends Controller
{
    public function __construct(private ShopDirectory $directory) {}

    public function index(Request $request): View
    {
        $data = $request->validate([
            'district' => ['nullable', 'string', 'max:40'],
            'upazila' => ['nullable', 'string', 'max:60'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ]);
        $district = Areas::normalizeDistrict($data['district'] ?? null);
        $near = isset($data['lat'], $data['lng']);
        $filtered = $near || $district;

        return view('directory.index', [
            'areas' => $this->directory->areas(),
            'district' => $district,
            'upazila' => $data['upazila'] ?? null,
            'near' => $near,
            'shops' => $filtered ? $this->directory->search([
                'district' => $district,
                'upazila' => $data['upazila'] ?? null,
                'lat' => $near ? (float) $data['lat'] : null,
                'lng' => $near ? (float) $data['lng'] : null,
            ]) : collect(),
            'canonical' => route('directory.index'),
            // The customer's position is only used for this search; tell robots not to index it.
            'noindex' => $near,
        ]);
    }

    public function district(string $district): View
    {
        abort_unless(isset(Areas::districts()[$district]), 404);
        $areas = $this->directory->areas();

        return view('directory.area', [
            'district' => $district,
            'upazila' => null,
            'title' => Areas::districtName($district),
            'upazilas' => $areas[$district]['upazilas'] ?? [],
            'shops' => $this->directory->search(['district' => $district]),
            'canonical' => route('directory.district', $district),
        ]);
    }

    public function upazila(string $district, string $upazila): View
    {
        abort_unless(isset(Areas::districts()[$district]), 404);
        $shops = $this->directory->search(['district' => $district, 'upazila' => $upazila]);
        abort_if($shops->isEmpty(), 404);

        return view('directory.area', [
            'district' => $district,
            'upazila' => $upazila,
            'title' => $shops->first()['upazila'].', '.Areas::districtName($district),
            'upazilas' => [],
            'shops' => $shops,
            'canonical' => route('directory.upazila', [$district, $upazila]),
        ]);
    }

    public function shop(string $slug): View|RedirectResponse
    {
        $shop = $this->directory->find($slug);

        // An old link of a listed shop: send search engines and visitors to the current one.
        if (! $shop && ($moved = Shop::findBySlug($slug)) && $moved->slug !== $slug && $this->directory->find($moved->slug)) {
            return redirect()->route('directory.shop', $moved->slug, 301);
        }
        abort_unless($shop, 404);

        return view('directory.shop', [
            'shop' => $this->directory->card($shop),
            'canonical' => route('directory.shop', $slug),
        ]);
    }

    /** Private pages stay out of search results; the sitemap URL must be absolute. */
    public function robots(): Response
    {
        // Content Signals (contentsignals.org): searching and answering from the site is welcome,
        // training on it is not.
        $lines = ['User-agent: *', 'Content-Signal: search=yes, ai-input=yes, ai-train=no', 'Disallow: /dashboard', 'Disallow: /admin', 'Disallow: /o/', 'Disallow: /api/', 'Sitemap: '.route('sitemap')];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(SitePages $pages, McpServer $mcp): Response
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
