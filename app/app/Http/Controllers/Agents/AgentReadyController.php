<?php

namespace App\Http\Controllers\Agents;

use App\Http\Controllers\Controller;
use App\Services\Agents\McpServer;
use App\Services\Agents\SitePages;
use App\Support\SiteInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Files and the endpoint AI agents look for: llms.txt, the MCP server and its card. */
class AgentReadyController extends Controller
{
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /** https://llmstxt.org, in English: a summary and links to the key pages. */
    public function llms(McpServer $mcp): Response
    {
        app()->setLocale('en');
        $lines = ['# '.config('app.name'), '', '> '.__('site.footer.blurb'), '',
            'The site is in Bangla by default; add `?lang=en` for English. Send `Accept: text/markdown` to get a page below as Markdown.', '',
            '## Pages', ''];

        foreach (SitePages::PAGES as $page) {
            $meta = $mcp->props($page)['site']['meta'];
            $lines[] = "- [{$meta['title']}]({$meta['canonical']}): {$meta['description']}";
        }

        $lines = [...$lines, '- ['.__('site.nav.shops').']('.route('directory.index').'): '.__('directory.intro'), '',
            '## For agents', '',
            '- [MCP server]('.route('mcp.card').'): read-only tools at '.route('mcp').' to find print shops, read plan prices and read these pages',
            '- [Sitemap]('.route('sitemap').'): every public page, with the shops in the directory'];

        if ($contact = SiteInfo::contact()) {
            $lines = [...$lines, '', '## Contact', ''];
            foreach ($contact as $key => $detail) {
                $lines[] = '- '.__("site.contact.labels.{$key}").': '.($detail['href'] ? preg_replace('/^(tel|mailto):/', '', $detail['href']) : $detail['text']);
            }
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }

    /** MCP Server Card (SEP-1649). */
    public function card(McpServer $mcp): JsonResponse
    {
        return response()->json([
            '$schema' => 'https://static.modelcontextprotocol.io/schemas/mcp-server-card/v1.json',
            ...McpServer::info(),
            'protocolVersion' => McpServer::PROTOCOLS[0],
            'serverInfo' => McpServer::info(),
            'description' => McpServer::instructions(),
            'iconUrl' => url('/icons/icon-512.png'),
            'documentationUrl' => route('llms'),
            'url' => route('mcp'),
            'transport' => ['type' => 'streamable-http', 'endpoint' => route('mcp')],
            'capabilities' => ['tools' => (object) []],
            'authentication' => ['required' => false],
            'tools' => $mcp->tools(),
        ], 200, ['Access-Control-Allow-Origin' => '*', 'Cache-Control' => 'public, max-age=3600'], self::JSON);
    }

    public function mcp(Request $request, McpServer $mcp): JsonResponse|Response
    {
        $answer = $mcp->handle(json_decode($request->getContent(), true));

        return $answer === null
            ? response('', 202)
            : response()->json($answer, 200, [], self::JSON);
    }
}
