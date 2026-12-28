<?php

use App\Http\Controllers\Site\SiteController;
use App\Models\Setting;
use App\Services\Agents\McpServer;
use App\Services\Agents\SitePages;

/*
| What search engines and AI agents get without running JavaScript.
*/

function jsonLdNodes(string $html): array
{
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

    return collect(json_decode($m[1], true, flags: JSON_THROW_ON_ERROR)['@graph'])->keyBy('@type')->all();
}

function mcpCall($test, string $method, array $params = [])
{
    return $test->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 7, 'method' => $method, 'params' => $params]);
}

test('every public page has one h1, a description, a canonical and links in plain HTML', function (string $page) {
    $html = $this->get(SitePages::url($page))->assertOk()->getContent();

    expect(substr_count($html, '<h1>'))->toBe(1)
        ->and($html)->toMatch('#<meta name="description" content="[^"]{20,}"#')
        ->and($html)->toContain('<link rel="canonical" href="'.SitePages::url($page).'"');
    foreach (['about', 'contact', 'terms', 'privacy'] as $link) {
        $page === $link || expect($html)->toContain('<a href="'.route("site.{$link}").'">');
    }
    expect(jsonLdNodes($html))->toHaveKeys(['Organization', 'WebSite']);
})->with(SitePages::PAGES);

test('directory pages have one h1 too', function () {
    [$shop] = makeShop(['name' => 'Open Print', 'district' => 'dhaka', 'is_listed' => true]);

    foreach ([route('directory.index'), route('directory.district', 'dhaka'), route('directory.shop', $shop->slug)] as $url) {
        expect(substr_count($this->get($url)->assertOk()->getContent(), '<h1'))->toBe(1);
    }
});

test('structured data has the contact details and profiles from the settings, and invents none', function () {
    seedCatalog();
    $org = jsonLdNodes($this->get('/')->getContent())['Organization'];
    expect($org)->not->toHaveKeys(['telephone', 'email', 'sameAs', 'contactPoint']);

    Setting::put('contact_phone', '01711111111');
    Setting::put('contact_facebook', 'https://facebook.com/example');
    $html = $this->get('/')->getContent();
    $nodes = jsonLdNodes($html);
    expect($nodes['Organization']['telephone'])->toBe('+8801711111111')
        ->and($nodes['Organization']['sameAs'])->toBe(['https://facebook.com/example'])
        ->and($nodes)->toHaveKeys(['SoftwareApplication', 'FAQPage'])
        ->and($nodes['SoftwareApplication']['offers'][0]['priceCurrency'])->toBe('BDT')
        ->and($html)->toContain('href="tel:+8801711111111"');
});

test('Markdown only for clients that ask for it', function () {
    $md = $this->get('/', ['Accept' => 'text/markdown, text/html;q=0.8, */*;q=0.1'])->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')->getContent();
    expect($md)->toStartWith('# ')->toContain('](')->not->toContain('<');

    foreach (['text/html,application/xhtml+xml,*/*;q=0.8', '*/*', 'text/html, text/markdown;q=0.5'] as $accept) {
        expect($this->get('/', ['Accept' => $accept])->headers->get('Content-Type'))->toStartWith('text/html');
    }
    foreach ([...SiteController::PAGES, 'pricing'] as $page) {
        expect($this->get(SitePages::url($page), ['Accept' => 'text/markdown'])->getContent())->toStartWith('# ')->not->toMatch('/:(app|days|legal)\b|site\.|ui\./');
    }
});

test('llms.txt and robots.txt', function () {
    $this->get('/llms.txt')->assertOk()->assertCookieMissing('XSRF-TOKEN')
        ->assertSee('# '.config('app.name'))->assertSee(route('pricing'))->assertSee(route('mcp'))->assertDontSee('directory.description');
    $this->get('/robots.txt')->assertSee('Content-Signal: search=yes, ai-input=yes, ai-train=no');
});

test('the sitemap date changes only when the words do', function () {
    $dateOf = fn () => preg_match('#<loc>'.preg_quote(route('site.contact')).'</loc><lastmod>([\d-]+)</lastmod>#', $this->get('/sitemap.xml')->getContent(), $m) ? $m[1] : null;
    $first = $dateOf();
    expect($first)->toBe(today()->toDateString());

    $this->travel(5)->days();
    expect($dateOf())->toBe($first);

    Setting::put('contact_phone', '01711111111');
    expect($dateOf())->toBe(today()->toDateString());
});

test('the server card describes the real MCP server', function () {
    $card = $this->getJson('/.well-known/mcp/server-card.json')->assertOk()->json();
    expect($card)->toHaveKeys(['name', 'version', 'capabilities', 'tools'])
        ->and($card['transport']['endpoint'])->toBe(route('mcp'));

    $init = mcpCall($this, 'initialize', ['protocolVersion' => '2025-06-18'])->assertOk()->json('result');
    expect($init['protocolVersion'])->toBe('2025-06-18')->and($init['serverInfo']['name'])->toBe($card['name']);
    expect(mcpCall($this, 'tools/list')->json('result.tools'))->toEqual($card['tools']);

    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
    mcpCall($this, 'nope')->assertJsonPath('error.code', -32601);
    $this->postJson('/mcp', ['hello' => 1])->assertJsonPath('error.code', -32600);
    $this->get('/mcp')->assertStatus(405);
});

test('MCP tools answer with public data only', function () {
    [$listed] = makeShop(['name' => 'Open Print', 'district' => 'dhaka', 'is_listed' => true]);
    makeShop(['name' => 'Hidden Print', 'district' => 'dhaka']);

    $text = mcpCall($this, 'tools/call', ['name' => 'find_print_shops', 'arguments' => ['district' => 'Dhaka']])->json('result.content.0.text');
    expect($text)->toContain('Open Print')->toContain($listed->uploadUrl())->not->toContain('Hidden Print');

    mcpCall($this, 'tools/call', ['name' => 'find_print_shops', 'arguments' => ['district' => ['x']]])->assertJsonPath('result.isError', true);
    mcpCall($this, 'tools/call', ['name' => 'read_page', 'arguments' => ['page' => '../.env']])->assertJsonPath('result.isError', true);
    expect(mcpCall($this, 'tools/call', ['name' => 'read_page', 'arguments' => ['page' => 'about', 'language' => 'en']])->json('result.content.0.text'))->toStartWith('# About us')
        ->and(mcpCall($this, 'tools/call', ['name' => 'get_pricing', 'arguments' => ['language' => 'en']])->json('result.content.0.text'))->toContain('Monthly: ');
    mcpCall($this, 'tools/call', ['name' => 'rm'])->assertJsonPath('error.code', -32602);
});

test('in-browser agents get the same tools through WebMCP', function () {
    $html = $this->get('/')->getContent();
    expect($html)->toContain('registerTool');
    foreach (app(McpServer::class)->tools() as $tool) {
        expect($html)->toContain($tool['name']);
    }
});
