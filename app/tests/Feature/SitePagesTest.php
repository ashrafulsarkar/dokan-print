<?php

use App\Http\Controllers\Site\SiteController;
use App\Http\Requests\Admin\SettingsRequest;
use App\Models\Setting;
use App\Models\User;

/*
| Public pages: home, features, FAQ, about, contact and the legal pages (Vue/Inertia).
*/

test('every public page opens for a guest with its words filled in', function (string $page, string $component) {
    $url = $page === 'home' ? route('home') : route("site.{$page}");

    $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->component($component)
        ->where('page', $page)
        ->has('content.title')
        ->has('content.description')
        ->has('site.nav')
        ->has('site.footer')
        ->has('site.cta.title'));
})->with([
    ['home', 'site/Home'],
    ['features', 'site/Features'],
    ['faq', 'site/Faq'],
    ['about', 'site/About'],
    ['contact', 'site/Contact'],
    ['privacy', 'site/Legal'],
    ['terms', 'site/Legal'],
    ['refund', 'site/Legal'],
]);

test('no placeholder is left unfilled on any page, in either language', function (string $locale) {
    $this->withSession(['locale' => $locale]);
    foreach (['home', ...SiteController::PAGES, 'pricing'] as $page) {
        $url = match ($page) {
            'home' => route('home'),
            'pricing' => route('pricing'),
            default => route("site.{$page}"),
        };
        $props = $this->get($url)->assertOk()->viewData('page')['props'];
        $text = json_encode([$props['content'], $props['site']], JSON_UNESCAPED_UNICODE);

        preg_match('/.{0,30}(?<![a-z]):(app|legal|retention|days|count|date)\b.{0,10}/u', $text, $m);
        expect($m[0] ?? null)->toBeNull();
    }
})->with(['bn', 'en']);

test('the home page shows the live plans and the trial length', function () {
    seedCatalog();
    Setting::put('trial_days', 21);

    $this->withSession(['locale' => 'en'])->get(route('home'))->assertInertia(fn ($p) => $p
        ->where('content.hero_start', 'Try free for 21 days')
        ->has('plans', 3)
        ->where('plans.0.slug', 'starter')
        ->where('plans.2.orders', 'Unlimited orders')
        ->has('faq', 4));
});

test('contact details come from the admin settings, only the filled ones', function () {
    $this->get(route('site.contact'))->assertInertia(fn ($p) => $p->where('site.contact', []));

    Setting::put('contact_phone', '01711000000');
    Setting::put('contact_email', 'help@example.com');
    Setting::put('legal_name', 'Example Ltd');

    $this->withSession(['locale' => 'en'])->get(route('site.contact'))->assertInertia(fn ($p) => $p
        ->where('site.contact.phone', ['text' => '01711000000', 'href' => 'tel:+8801711000000'])
        ->where('site.contact.email.href', 'mailto:help@example.com')
        ->missing('site.contact.whatsapp')
        ->where('site.legalName', 'Example Ltd'));

    $this->withSession(['locale' => 'bn'])->get(route('site.privacy'))
        ->assertInertia(fn ($p) => $p->where('site.contact.phone.text', '০১৭১১০০০০০০'));
});

test('the privacy page states the real file retention time', function () {
    Setting::put('file_retention_hours', 48);
    $this->withSession(['locale' => 'en'])->get(route('site.privacy'))->assertInertia(fn ($p) => $p
        ->where('content.sections.5.points.0', fn ($line) => str_contains($line, 'after 48 hours')));
});

test('the admin saves the contact details', function () {
    $admin = User::factory()->create(['is_super_admin' => true]);
    $values = collect(SettingsRequest::KEYS)->mapWithKeys(fn ($k) => [$k => Setting::get($k)])->all();

    $this->actingAs($admin)->put(route('admin.settings.update'), array_merge($values, [
        'contact_whatsapp' => '01811000000',
        'contact_facebook' => 'https://facebook.com/dokanprint',
        'contact_email' => 'not an email',
    ]))->assertSessionHasErrors('contact_email');

    $this->actingAs($admin)->put(route('admin.settings.update'), array_merge($values, [
        'contact_whatsapp' => '01811000000',
        'contact_facebook' => 'https://facebook.com/dokanprint',
    ]))->assertSessionHasNoErrors();

    expect(Setting::get('contact_whatsapp'))->toBe('01811000000');
    $this->get(route('home'))->assertInertia(fn ($p) => $p->where('site.contact.whatsapp.href', 'https://wa.me/8801811000000'));
});

test('the pricing page uses the same header, footer and billing questions', function () {
    $this->get(route('pricing'))->assertInertia(fn ($p) => $p->component('Pricing')
        ->has('site.nav')
        ->has('content.faq.items', 5));
});

test('the sitemap lists the public pages', function () {
    $xml = $this->get(route('sitemap'))->assertOk()->getContent();
    foreach (SiteController::PAGES as $page) {
        expect($xml)->toContain(route("site.{$page}"));
    }
});

test('the directory pages share the site header and footer', function () {
    $this->get(route('directory.index'))->assertOk()
        ->assertSee(route('site.features'), false)
        ->assertSee(route('site.privacy'), false);
});

test('the privacy page names the business only when the admin set one', function () {
    $this->withSession(['locale' => 'en'])->get(route('site.privacy'))
        ->assertInertia(fn ($p) => $p->where('content.lead', fn ($l) => ! str_contains($l, 'operated by'))->missing('content.lead_plain'));

    Setting::put('legal_name', 'Example Ltd');
    $this->withSession(['locale' => 'en'])->get(route('site.privacy'))
        ->assertInertia(fn ($p) => $p->where('content.lead', fn ($l) => str_contains($l, 'operated by Example Ltd')));
});

/*
| Telegram, WhatsApp and SMS stay out of sight until their key or token is set,
| so the owner can switch them on one at a time later.
*/

function sitePageProps($test, string $url, string $locale = 'en'): array
{
    return $test->withSession(['locale' => $locale])->get($url)->assertOk()->viewData('page')['props'];
}

test('with every channel off, the pages never mention Telegram, WhatsApp or SMS', function (string $locale) {
    config(['services.telegram.bot_token' => null, 'services.whatsapp.app_id' => null, 'services.bulksmsbd.api_key' => null]);

    foreach (['home', 'features', 'faq'] as $page) {
        $props = sitePageProps($this, $page === 'home' ? route('home') : route("site.{$page}"), $locale);
        expect(json_encode($props['content'], JSON_UNESCAPED_UNICODE))->not->toMatch('/Telegram|SMS|WhatsApp Business/');
    }

    $home = sitePageProps($this, route('home'), $locale);
    expect(collect($home['content']['features'])->pluck('icon')->all())->toContain('cv')->not->toContain('chat')
        ->and($home['content']['features'])->toHaveCount(9)
        ->and($home['channels'])->toBe(['telegram' => false, 'whatsapp' => false, 'sms' => false]);

    $features = sitePageProps($this, route('site.features'), $locale);
    expect(collect($features['content']['sections'])->pluck('id')->all())->not->toContain('channels');
})->with(['bn', 'en']);

test('switching on only SMS names only SMS', function () {
    config(['services.telegram.bot_token' => null, 'services.whatsapp.app_id' => null,
        'services.bulksmsbd.api_key' => 'key', 'services.bulksmsbd.sender_id' => '8809617000000']);

    $home = sitePageProps($this, route('home'));
    $card = collect($home['content']['features'])->firstWhere('icon', 'chat');
    expect($card['title'])->toBe('SMS')
        ->and($card['body'])->toBe('They are notified by SMS when the print is ready.');

    $section = collect(sitePageProps($this, route('site.features'))['content']['sections'])->firstWhere('id', 'channels');
    expect($section['title'])->toBe('SMS')
        ->and($section['body'])->toBe('Customers are told automatically when the print is ready.')
        ->and($section['points'])->toBe(['Ready messages by SMS', 'SMS cost is included in the plan, with a monthly number per plan']);

    $faq = json_encode(sitePageProps($this, route('site.faq'))['content'], JSON_UNESCAPED_UNICODE);
    expect($faq)->toContain('beeps and vibrates. SMS can notify them too.');
});

test('switching on Telegram and SMS lists both, and Telegram as a way to send files', function () {
    config(['services.telegram.bot_token' => 'x', 'services.telegram.bot_username' => 'dokanbot', 'services.whatsapp.app_id' => null,
        'services.bulksmsbd.api_key' => 'key', 'services.bulksmsbd.sender_id' => '8809617000000']);

    $card = collect(sitePageProps($this, route('home'))['content']['features'])->firstWhere('icon', 'chat');
    expect($card['title'])->toBe('Telegram, SMS')
        ->and($card['body'])->toBe('Customers can also send files on Telegram. They are notified by Telegram or SMS when the print is ready.');

    $section = collect(sitePageProps($this, route('site.features'), 'bn')['content']['sections'])->firstWhere('id', 'channels');
    expect($section['title'])->toBe('Telegram ও SMS')->and($section['points'])->toHaveCount(3);
});
