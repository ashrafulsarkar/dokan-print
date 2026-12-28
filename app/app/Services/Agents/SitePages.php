<?php

namespace App\Services\Agents;

use App\Http\Controllers\Site\SiteController;
use App\Models\Setting;
use App\Support\SiteInfo;
use Illuminate\Http\Request;
use League\CommonMark\CommonMarkConverter;

/**
 * The public pages for readers without JavaScript: search engines and AI agents. Built from
 * the same props the Vue pages get, once as Markdown; the HTML inside #app is that Markdown.
 */
class SitePages
{
    /** Pages with a Markdown version, in the order llms.txt lists them. */
    public const PAGES = ['home', 'pricing', ...SiteController::PAGES];

    public static function url(string $page): string
    {
        return in_array($page, ['home', 'pricing'], true) ? route($page) : route("site.{$page}");
    }

    /** The visitor asked for Markdown rather than HTML (browsers never do). */
    public static function wantsMarkdown(Request $request): bool
    {
        return str_contains((string) $request->header('Accept'), 'text/markdown')
            && $request->prefers(['text/html', 'text/markdown']) === 'text/markdown';
    }

    /** What app.blade.php needs besides the Inertia page. */
    public function viewData(string $page, array $props): array
    {
        return [
            'meta' => $props['site']['meta'],
            // Not Str::markdown(): that also turns an address a shop typed in its name into a link.
            'staticHtml' => (new CommonMarkConverter(['html_input' => 'escape', 'allow_unsafe_links' => false]))
                ->convert($this->markdown($page, $props))->getContent(),
            'jsonLd' => app(StructuredData::class)->graph($page, $props),
            'webMcpTools' => app(McpServer::class)->tools(),
        ];
    }

    public function markdown(string $page, array $props): string
    {
        $c = $props['content'];
        $md = match ($page) {
            'home' => $this->home($c, $props),
            'pricing' => $this->pricing($c, $props),
            'features' => $this->features($c),
            'faq' => $this->intro($c).$this->faqGroups($c['groups']),
            'about' => $this->intro($c).$this->titled($c['sections'], '## ').$this->section($c['values_title'], $this->titled($c['values'])),
            'contact' => $this->intro($c).$this->contact($props).$this->section($c['tips_title'], $this->bullets($c['tips']))
                .$this->section($c['customer_title'], $c['customer_body']),
            'shops' => $this->shops($c, $props),
            'shop_area' => $this->shopArea($c, $props),
            'shop' => $this->shop($c, $props),
            default => $this->intro($c)."_{$props['site']['legal']['updated']}_\n\n".$this->paragraphs($c['sections']),
        };

        return trim($md."\n\n---\n\n".$this->links($page, $props))."\n";
    }

    /**
     * The day a page's words last really changed. File times say "today" after every deploy,
     * so the text itself is compared with what it was last time.
     */
    public function lastChanged(string $page, string $markdown): string
    {
        $dates = Setting::get('public_page_dates') ?? [];
        $hash = md5($markdown);

        if (($dates[$page]['hash'] ?? null) !== $hash) {
            $dates[$page] = ['hash' => $hash, 'date' => today()->toDateString()];
            Setting::put('public_page_dates', $dates);
        }

        return $dates[$page]['date'];
    }

    private function home(array $c, array $props): string
    {
        $plans = $this->bullets(collect($props['plans'])->map(
            fn ($p) => "**{$p['name']}**: {$p['price']}{$c['per_month']}".collect([$p['orders'], $p['devices']])->filter()->map(fn ($x) => ", {$x}")->implode('')
        )->all());

        return "# {$c['hero_title']}\n\n{$c['hero_lead']}\n\n{$c['hero_note']}\n\n"
            .$this->section($c['steps_title'], $this->numbered($c['steps']))
            .$this->section($c['problems_title'], $this->titled($c['problems']))
            .$this->section($c['features_title'], $this->titled($c['features']))
            .$this->section($c['customers_title'], $this->bullets($c['customers']))
            .$this->section($c['plans_title'], "{$c['plans_lead']}\n\n{$plans}")
            .$this->section($c['faq_title'], $this->questions($props['faq']))
            .$this->section($props['site']['nav']['contact'], $this->contact($props));
    }

    private function pricing(array $c, array $props): string
    {
        $plans = collect($props['plans'])->map(fn ($p) => $this->section($p['name'], trim(($p['description'] ?? '')."\n\n".$this->bullets([
            __('ui.plans.monthly').': '.$p['monthly_display'],
            __('ui.plans.six_months').': '.$p['six_months_display'],
            __('ui.plans.yearly').': '.$p['yearly_display'],
        ])), '### '))->implode('');

        return "# {$props['site']['meta']['title']}\n\n{$props['site']['meta']['description']}\n\n{$plans}"
            .$this->section($c['faq']['title'], $this->questions($c['faq']['items']));
    }

    private function features(array $c): string
    {
        $sections = collect($c['sections'])->map(
            fn ($s) => $this->section($s['title'], $s['body']."\n\n".$this->bullets($s['points'] ?? []), '### ')
        )->implode('');

        return $this->intro($c)
            .$this->section($c['how_customer'], $this->numbered($c['customer_steps']))
            .$this->section($c['how_shop'], $this->numbered($c['shop_steps']))
            .$this->section($c['sections_title'], $c['plan_note']."\n\n".$sections)
            .$this->section($c['needs_title'], $this->titled($c['needs']));
    }

    private function shops(array $c, array $props): string
    {
        $areas = collect($props['areas']);

        return "# {$c['title']}\n\n{$c['intro']}\n\n"
            .($props['shops'] ? $this->section($props['countText'], $this->shopCards($c, $props)) : '')
            .($areas->isEmpty() ? '' : $this->section($c['all_districts'], $this->placeLinks($areas)));
    }

    private function shopArea(array $c, array $props): string
    {
        return "# {$this->plain($props['site']['meta']['title'])}\n\n{$c['how']}\n\n".$this->placeLinks($props['upazilas'])
            ."\n".$this->section($props['countText'], $this->shopCards($c, $props));
    }

    private function shop(array $c, array $props): string
    {
        return $this->section($this->plain($props['shop']['name']), $this->shopLines($c, $props['shop']), '# ').$c['how']."\n\n"
            .$this->placeLinks(array_map(fn ($crumb) => ['name' => $crumb['label'], 'url' => $crumb['url']], $props['crumbs']));
    }

    private function shopCards(array $c, array $props): string
    {
        return collect($props['shops'])->map(
            fn ($s) => $this->section("[{$this->plain($s['name'])}]({$s['page_url']})", $this->shopLines($c, $s), '### ')
        )->implode('') ?: $props['none'];
    }

    private function shopLines(array $c, array $s): string
    {
        return $this->bullets(array_filter([
            $this->plain($s['area']),
            $s['is_open'] ? $c['open'] : $c['closed'],
            $s['distance_text'],
            implode(', ', $s['services']),
            $s['photo_text'],
            $s['address'] ? "{$c['address']}: {$this->plain($s['address'])}" : null,
            $s['phone'] ? "{$c['phone']}: {$this->plain($s['phone'])}" : null,
            $s['hours'] ? "{$c['hours']}: {$this->plain($s['hours'])}" : null,
            "[{$c['send']}]({$s['upload_url']})",
            $s['maps_url'] ? "[{$c['directions']}]({$s['maps_url']})" : null,
        ]));
    }

    private function placeLinks(iterable $places): string
    {
        return $this->bullets(collect($places)->map(
            fn ($p) => "[{$this->plain($p['name'])}]({$p['url']})".(isset($p['count']) ? " ({$p['count']})" : '')
        )->all());
    }

    /** Words a shop typed: shown as typed, never as Markdown. */
    private function plain(?string $text): string
    {
        return preg_replace('/([\\\\`*_\[\]<>#|~])/', '\\\\$1', trim(preg_replace('/\s+/u', ' ', (string) $text)));
    }

    private function intro(array $c): string
    {
        return "# {$c['title']}\n\n{$c['lead']}\n\n";
    }

    private function section(string $title, string $body, string $level = '## '): string
    {
        return "{$level}{$title}\n\n".trim($body)."\n\n";
    }

    private function titled(array $items, string $level = '### '): string
    {
        return collect($items)->map(fn ($i) => $this->section($i['title'], $i['body'], $level))->implode('');
    }

    private function paragraphs(array $sections): string
    {
        return collect($sections)->map(fn ($s) => $this->section(
            $s['title'],
            implode("\n\n", array_filter([
                ...($s['paras'] ?? []),
                $this->bullets($s['points'] ?? []),
                ...($s['paras_after'] ?? []),
            ])),
        ))->implode('');
    }

    private function faqGroups(array $groups): string
    {
        return collect($groups)->map(fn ($g) => $this->section($g['title'], $this->questions($g['items'])))->implode('');
    }

    private function questions(iterable $items): string
    {
        return collect($items)->map(fn ($i) => $this->section($i['q'], $i['a'], '### '))->implode('');
    }

    private function bullets(array $items): string
    {
        return collect($items)->map(fn ($i) => "- {$i}\n")->implode('');
    }

    private function numbered(array $items): string
    {
        return collect($items)->values()->map(
            fn ($i, $n) => ($n + 1).'. '.(is_array($i) ? "**{$i['title']}**: {$i['body']}" : $i)."\n"
        )->implode('');
    }

    private function contact(array $props): string
    {
        $labels = $props['site']['contactLabels'];
        $lines = collect(SiteInfo::contact())->map(
            fn ($d, $key) => "{$labels[$key]}: ".($d['href'] ? "[{$d['text']}]({$d['href']})" : $d['text'])
        );

        return $lines->isEmpty() ? $props['site']['contactNone']."\n\n" : $this->bullets($lines->values()->all())."\n";
    }

    private function links(string $current, array $props): string
    {
        $nav = $props['site']['nav'];
        $links = collect(self::PAGES)->reject(fn ($p) => $p === $current)
            ->map(fn ($p) => "[{$nav[$p]}](".self::url($p).')')
            ->when($current !== 'shops', fn ($l) => $l->push("[{$nav['shops']}](".route('directory.index').')'));

        return $this->bullets($links->all());
    }
}
