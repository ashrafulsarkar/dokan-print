<?php

namespace App\Services\Agents;

use App\Http\Controllers\PricingController;
use App\Http\Controllers\Site\SiteController;
use App\Services\Directory\ShopDirectory;
use App\Support\Areas;

/**
 * A small read-only MCP server for AI agents (Streamable HTTP without sessions). It tells
 * only what the public pages show: page texts, prices and shops listed in the directory.
 */
class McpServer
{
    public const VERSION = '1.0.0';

    /** Newest first. */
    public const PROTOCOLS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    public const MAX_SHOPS = 30;

    public function __construct(private ShopDirectory $directory, private SitePages $pages) {}

    public static function info(): array
    {
        return ['name' => 'dokanprint', 'title' => config('app.name'), 'version' => self::VERSION];
    }

    public static function instructions(): string
    {
        return 'DokanPrint is an auto-print service for print shops in Bangladesh. Use these read-only tools to find a print shop, compare plan prices or read a public page. Ordering a print is done by the customer on the shop\'s upload_url.';
    }

    /** @return list<array<string, mixed>> */
    public function tools(): array
    {
        $language = ['type' => 'string', 'enum' => ['bn', 'en'], 'description' => 'Language of the answer: Bangla (default) or English.'];
        $readOnly = ['readOnlyHint' => true, 'openWorldHint' => false];

        return [
            [
                'name' => 'find_print_shops',
                'title' => 'Find print shops',
                'description' => 'Find print shops in Bangladesh that use DokanPrint, by district. Returns name, address, phone, opening hours, services and the link where a customer can send files to that shop.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'district' => ['type' => 'string', 'description' => 'District in English or Bangla, for example "Dhaka", "cumilla" or "ঢাকা". Leave out for all districts.'],
                        'language' => $language,
                    ],
                ],
                'annotations' => $readOnly,
            ],
            [
                'name' => 'get_pricing',
                'title' => 'Get plan prices',
                'description' => 'DokanPrint subscription plans for print shop owners, with monthly, 6-month and yearly prices in Bangladeshi taka and the free trial.',
                'inputSchema' => ['type' => 'object', 'properties' => ['language' => $language]],
                'annotations' => $readOnly,
            ],
            [
                'name' => 'read_page',
                'title' => 'Read a public page',
                'description' => 'Read one public DokanPrint page as Markdown: what it does, features, questions and answers, contact details or the legal pages.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'page' => ['type' => 'string', 'enum' => SitePages::PAGES, 'description' => 'Which page.'],
                        'language' => $language,
                    ],
                    'required' => ['page'],
                ],
                'annotations' => $readOnly,
            ],
        ];
    }

    /** One JSON-RPC message; null for a notification, which gets no answer. */
    public function handle(mixed $message): ?array
    {
        if (! is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($message['method'] ?? null)) {
            return $this->error(null, -32600, 'Invalid Request');
        }
        if (! array_key_exists('id', $message)) {
            return null;
        }

        $id = $message['id'];
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        return match ($message['method']) {
            'initialize' => $this->result($id, [
                'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::PROTOCOLS, true) ? $params['protocolVersion'] : self::PROTOCOLS[0],
                'capabilities' => ['tools' => (object) []],
                'serverInfo' => self::info(),
                'instructions' => self::instructions(),
            ]),
            'ping' => $this->result($id, (object) []),
            'tools/list' => $this->result($id, ['tools' => $this->tools()]),
            'tools/call' => $this->call($id, $params),
            default => $this->error($id, -32601, 'Method not found'),
        };
    }

    private function call(mixed $id, array $params): array
    {
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        app()->setLocale(($args['language'] ?? null) === 'en' ? 'en' : 'bn');

        return match ($params['name'] ?? null) {
            'find_print_shops' => $this->shops($id, $args['district'] ?? null),
            'get_pricing' => $this->text($id, $this->pages->markdown('pricing', app(PricingController::class)->props())),
            'read_page' => is_string($args['page'] ?? null) && in_array($args['page'], SitePages::PAGES, true)
                ? $this->text($id, $this->pages->markdown($args['page'], $this->props($args['page'])))
                : $this->text($id, 'Unknown page. Use one of: '.implode(', ', SitePages::PAGES), true),
            default => $this->error($id, -32602, 'Unknown tool'),
        };
    }

    public function props(string $page): array
    {
        return match ($page) {
            'home' => app(SiteController::class)->homeProps(),
            'pricing' => app(PricingController::class)->props(),
            default => SiteController::shared($page),
        };
    }

    private function shops(mixed $id, mixed $district): array
    {
        $slug = null;
        if (filled($district)) {
            $slug = is_string($district) ? Areas::normalizeDistrict($district) : null;
            if (! $slug) {
                return $this->text($id, 'Unknown district. Use the name of one of the 64 districts of Bangladesh.', true);
            }
        }

        $shops = $this->directory->search(['district' => $slug]);

        return $this->text($id, json_encode([
            'total' => $shops->count(),
            'shops' => $shops->take(self::MAX_SHOPS)->map(fn (array $s) => [
                'name' => $s['name'],
                'address' => $s['address'],
                'upazila' => $s['upazila'],
                'district' => $s['district_name'],
                'phone' => $s['phone'],
                'open_now' => $s['is_open'],
                'hours' => $s['hours'],
                'services' => $s['services'],
                'photo_print_from' => $s['photo_from'],
                'page_url' => $s['page_url'],
                'upload_url' => $s['upload_url'],
            ])->values(),
            'more' => route('directory.index'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function text(mixed $id, string $text, bool $isError = false): array
    {
        return $this->result($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError]);
    }

    private function result(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    private function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
