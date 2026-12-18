<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Shops\CreateShop;
use App\Actions\Shops\UpdateShopPricing;
use App\Http\Controllers\Controller;
use App\Models\PhotoPreset;
use App\Models\PriceRule;
use App\Models\Shop;
use App\Services\Files\FileStore;
use App\Support\Areas;
use App\Support\Branding;
use App\Support\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Shop profile (§8.4) and prices / defaults (§8.3). Owner only. */
class ShopSettingsController extends Controller
{
    public function __construct(private CurrentShop $current) {}

    public function profile(): Response
    {
        $shop = $this->shop();

        return Inertia::render('shop/Profile', [
            'districts' => collect(Areas::districts())->map(fn ($d, $slug) => ['slug' => $slug, 'name' => $d[app()->getLocale()] ?? $d['en']])->sortBy('name')->values(),
            'profile' => $shop->only(['name', 'slug', 'address', 'phone', 'is_open', 'welcome_message', 'district', 'upazila', 'latitude', 'longitude', 'opening_hours', 'is_listed', 'brand_color']) + [
                'directory_url' => $shop->is_listed ? route('directory.shop', $shop->slug) : null,
                'logo_url' => $shop->logo_path ? route('shop.logo', $shop) : null,
                'upload_url' => $shop->uploadUrl(),
            ],
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $shop = $this->shop();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::notIn(CreateShop::RESERVED),
                // Also another shop's old link: its printed QR codes must keep reaching that shop.
                fn ($attr, $value, $fail) => Shop::slugTaken((string) $value, $shop->id) ? $fail(__('validation.unique', ['attribute' => __('validation.attributes.slug')])) : null],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'is_open' => ['required', 'boolean'],
            'welcome_message' => ['nullable', 'string', 'max:500'],
            'district' => ['nullable', Rule::in(array_keys(Areas::districts()))],
            'is_listed' => ['boolean'],
            'upazila' => ['nullable', 'string', 'max:60'],
            'latitude' => ['nullable', 'numeric', 'between:20,27'],
            'longitude' => ['nullable', 'numeric', 'between:88,93'],
            'opening_hours' => ['nullable', 'string', 'max:200'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
            // Dark enough for white text on buttons.
            'brand_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/', function ($attr, $value, $fail) {
                if ($value && ! Branding::readable($value)) {
                    $fail(__('ui.profile.color_too_light'));
                }
            }],
        ]);

        // Own logo and colours are a Business feature (§10.2).
        if ($request->hasFile('logo') && ! $shop->plan()->allows('branding')) {
            throw ValidationException::withMessages(['logo' => __('billing.feature_locked', ['feature' => __('billing.features.branding')])]);
        }

        if (! $shop->plan()->allows('branding')) {
            unset($data['brand_color']); // kept as it was; shows again after an upgrade
        } elseif (isset($data['brand_color'])) {
            $data['brand_color'] = strtolower($data['brand_color']);
        }

        if ($request->hasFile('logo')) {
            app(FileStore::class)->delete($shop->logo_path);
            $data['logo_path'] = $request->file('logo')->store("shops/{$shop->id}/logo", 'local');
        }

        // Being listed in the directory is a plan feature (§10.2, all plans today).
        if (($data['is_listed'] ?? false) && ! $shop->plan()->allows('directory')) {
            $data['is_listed'] = false;
        }

        unset($data['logo']);
        $data['opening_hours'] = isset($data['opening_hours']) ? ['text' => $data['opening_hours']] : null;
        $shop->fill($data)->save();

        return back();
    }

    /** "এখন বন্ধ" toggle from the top bar. */
    public function toggleOpen(): RedirectResponse
    {
        $shop = $this->shop();
        $shop->forceFill(['is_open' => ! $shop->is_open])->save();

        return back();
    }

    public function pricing(): Response
    {
        $shop = $this->shop();
        $enabled = $shop->photoPresets()->get()->keyBy('id');

        return Inertia::render('shop/Pricing', [
            'rules' => PriceRule::query()->orderBy('service')->orderBy('duplex')->orderBy('min_qty')->get()
                ->map(fn (PriceRule $r) => [
                    'service' => $r->service, 'paper' => $r->paper, 'duplex' => $r->duplex,
                    'min_qty' => $r->min_qty, 'price' => $r->unit_price / 100,
                ]),
            'presets' => PhotoPreset::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn (PhotoPreset $p) => [
                    'id' => $p->id,
                    'name' => $p->label(),
                    'size' => $p->width_mm ? "{$p->width_mm}×{$p->height_mm} mm" : "{$p->width_px}×{$p->height_px} px",
                    'enabled' => $enabled->has($p->id),
                    'price_override' => ($o = $enabled->get($p->id)?->pivot?->price_override) !== null ? $o / 100 : null,
                ]),
            'defaults' => $shop->only([
                'default_photo_preset_id', 'default_photo_copies', 'default_photo_paper', 'default_photo_background',
                'default_doc_copies', 'default_doc_color', 'default_doc_paper',
            ]),
            'settings' => array_merge(Shop::SETTING_DEFAULTS, $shop->settings ?? [], [
                'min_order_total' => ((int) $shop->setting('min_order_total')) / 100,
            ]),
        ]);
    }

    public function updatePricing(Request $request, UpdateShopPricing $update): RedirectResponse
    {
        $shop = $this->shop();
        $data = $request->validate([
            'rules' => ['array', 'max:100'],
            'rules.*.service' => ['required', 'in:bw_page,color_page,photo,nid_copy'],
            'rules.*.paper' => ['nullable', 'in:A4,Legal,Letter,4R'],
            'rules.*.duplex' => ['required', 'boolean'],
            'rules.*.min_qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'rules.*.price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'presets' => ['array'],
            'presets.*.id' => ['required', 'integer', 'exists:photo_presets,id'],
            'presets.*.enabled' => ['required', 'boolean'],
            'presets.*.price_override' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'defaults.default_photo_preset_id' => ['nullable', 'integer', 'exists:photo_presets,id'],
            'defaults.default_photo_copies' => ['required', 'integer', 'min:1', 'max:50'],
            'defaults.default_photo_paper' => ['required', 'in:4R,A4'],
            'defaults.default_photo_background' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'defaults.default_doc_copies' => ['required', 'integer', 'min:1', 'max:50'],
            'defaults.default_doc_color' => ['required', 'boolean'],
            'defaults.default_doc_paper' => ['required', 'in:A4,Legal,Letter'],
            'settings.accept_photos' => ['required', 'boolean'],
            'settings.accept_documents' => ['required', 'boolean'],
            'settings.accept_cv' => ['sometimes', 'boolean'],
            'settings.accept_card' => ['sometimes', 'boolean'],
            'settings.phone_required' => ['required', 'boolean'],
            'settings.auto_print_documents' => ['required', 'boolean'],
            'settings.auto_print_max_pages' => ['required', 'integer', 'min:1', 'max:500'],
            'settings.auto_print_color' => ['required', 'boolean'],
            'settings.auto_print_photos' => ['sometimes', 'boolean'],
            'settings.photo_pricing_mode' => ['required', 'in:per_sheet,per_copy'],
            'settings.upload_original_photo' => ['required', 'boolean'],
            'settings.min_order_total' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        abort_unless($data['settings']['accept_photos'] || $data['settings']['accept_documents'], 422);

        $update->handle($shop, $data);

        return back();
    }

    public function logo(Shop $shop, FileStore $files): StreamedResponse
    {
        abort_unless($shop->logo_path && $files->exists($shop->logo_path), 404);

        return $files->disk()->response($shop->logo_path, 'logo', ['Cache-Control' => 'public, max-age=86400']);
    }

    private function shop(): Shop
    {
        $shop = $this->current->get();
        $this->authorize('manage', $shop);

        return $shop;
    }
}
