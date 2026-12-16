<?php

namespace VanillIA\Services;

use VanillIA\Core\Env;

class WebSearchService
{
    /**
     * Effectue une recherche web rapide avec cascade de priorité :
     * 1. Tavily API (clé BYOK ou TAVILY_API_KEY)
     * 2. Brave Search API (clé BYOK ou BRAVE_API_KEY)
     * 3. SearXNG auto-hébergé (SEARXNG_URL dans .env)
     * 4. DuckDuckGo HTML gratuit (fallback sans configuration)
     *
     * Retourne une liste de résultats ['title' => ..., 'url' => ..., 'snippet' => ...].
     */
    public static function search(string $query, int $maxResults = 6, array $byokKeys = []): array
    {
        return self::searchWithMeta($query, $maxResults, $byokKeys)['results'];
    }

    /**
     * Même recherche mais retourne aussi le moteur utilisé et si une API/SearXNG était configurée.
     * ['results' => [...], 'provider' => 'tavily'|'brave'|'searxng'|'duckduckgo'|'none', 'has_api' => bool]
     */
    public static function searchWithMeta(string $query, int $maxResults = 6, array $byokKeys = []): array
    {
        $query = trim(preg_replace('/\s+/', ' ', $query));
        if ($query === '') {
            return ['results' => [], 'provider' => 'none', 'has_api' => false];
        }

        $tavilyKey = trim((string)($byokKeys['tavily'] ?? Env::get('TAVILY_API_KEY', '')));
        $braveKey  = trim((string)($byokKeys['brave'] ?? Env::get('BRAVE_API_KEY', '')));
        $searxUrl  = trim((string)Env::get('SEARXNG_URL', ''));
        $hasApi    = ($tavilyKey !== '' || $braveKey !== '' || $searxUrl !== '');

        // 1. Priorité Tavily API
        if ($tavilyKey !== '') {
            $results = self::searchTavily($tavilyKey, $query, $maxResults);
            if (!empty($results)) {
                return ['results' => $results, 'provider' => 'Tavily', 'has_api' => $hasApi];
            }
        }

        // 2. Priorité Brave Search API
        if ($braveKey !== '') {
            $results = self::searchBrave($braveKey, $query, $maxResults);
            if (!empty($results)) {
                return ['results' => $results, 'provider' => 'Brave Search', 'has_api' => $hasApi];
            }
        }

        // 3. SearXNG auto-hébergé
        if ($searxUrl !== '') {
            $results = self::searchSearxng($searxUrl, $query, $maxResults);
            if (!empty($results)) {
                return ['results' => $results, 'provider' => 'SearXNG', 'has_api' => $hasApi];
            }
        }

        // 4. Fallback gratuit DuckDuckGo HTML
        $ddg = self::searchDuckDuckGoHtml($query, $maxResults);
        return [
            'results'  => $ddg,
            'provider' => !empty($ddg) ? 'DuckDuckGo' : 'none',
            'has_api'  => $hasApi,
        ];
    }

    private static function searchTavily(string $apiKey, string $query, int $maxResults): array
    {
        $payload = json_encode([
            'api_key'        => $apiKey,
            'query'          => $query,
            'search_depth'   => 'basic',
            'max_results'    => $maxResults,
            'include_answer' => false,
        ]);

        $ch = curl_init('https://api.tavily.com/search');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $code < 200 || $code >= 400) {
            return [];
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['results'])) {
            return [];
        }

        $out = [];
        foreach ($data['results'] as $item) {
            if (count($out) >= $maxResults) {
                break;
            }
            $title = trim(strip_tags((string)($item['title'] ?? '')));
            $link  = trim((string)($item['url'] ?? ''));
            $snip  = trim(preg_replace('/\s+/', ' ', strip_tags((string)($item['content'] ?? ''))));
            if ($link !== '' && $title !== '') {
                $out[] = [
                    'title'   => mb_substr($title, 0, 140),
                    'url'     => $link,
                    'snippet' => mb_substr($snip, 0, 360),
                ];
            }
        }
        return $out;
    }

    private static function searchBrave(string $apiKey, string $query, int $maxResults): array
    {
        $url = 'https://api.search.brave.com/res/v1/web/search?q=' . urlencode($query) . '&count=' . max(1, min(10, $maxResults));
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING       => '',
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'X-Subscription-Token: ' . $apiKey,
            ],
        ]);
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $code < 200 || $code >= 400) {
            return [];
        }

        $data = json_decode($raw, true);
        $items = $data['web']['results'] ?? [];
        if (!is_array($items) || empty($items)) {
            return [];
        }

        $out = [];
        foreach ($items as $item) {
            if (count($out) >= $maxResults) {
                break;
            }
            $title = trim(strip_tags((string)($item['title'] ?? '')));
            $link  = trim((string)($item['url'] ?? ''));
            $snip  = trim(preg_replace('/\s+/', ' ', strip_tags((string)($item['description'] ?? ''))));
            if ($link !== '' && $title !== '') {
                $out[] = [
                    'title'   => mb_substr($title, 0, 140),
                    'url'     => $link,
                    'snippet' => mb_substr($snip, 0, 360),
                ];
            }
        }
        return $out;
    }

    public static function buildPromptInjection(string $query, array $results): string
    {
        if (empty($results)) {
            return '';
        }

        $today = date('d/m/Y');
        $lines = [
            "=== RÉSULTATS DE RECHERCHE WEB EN DIRECT ({$today}) ===",
            "Requête : {$query}",
            "Utilise ces informations récentes pour répondre avec précision et cite les sources pertinentes en Markdown [Titre](URL) :",
            ""
        ];

        foreach ($results as $idx => $r) {
            $num = $idx + 1;
            $title = $r['title'] ?: 'Source';
            $url   = $r['url'] ?: '';
            $snip  = $r['snippet'] ?: '';
            $lines[] = "[{$num}] {$title} ({$url})";
            if ($snip !== '') {
                $lines[] = "    {$snip}";
            }
        }
        $lines[] = "=== FIN DES RÉSULTATS WEB ===";

        return implode("\n", $lines);
    }

    private static function searchSearxng(string $baseUrl, string $query, int $maxResults): array
    {
        $url = rtrim($baseUrl, '/') . '/search?q=' . urlencode($query) . '&format=json&language=fr';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 7,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $code < 200 || $code >= 400) {
            return [];
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['results'])) {
            return [];
        }

        $out = [];
        foreach ($data['results'] as $item) {
            if (count($out) >= $maxResults) {
                break;
            }
            $title = trim(strip_tags((string)($item['title'] ?? '')));
            $link  = trim((string)($item['url'] ?? ''));
            $snip  = trim(preg_replace('/\s+/', ' ', strip_tags((string)($item['content'] ?? ''))));
            if ($link !== '' && $title !== '') {
                $out[] = [
                    'title'   => mb_substr($title, 0, 140),
                    'url'     => $link,
                    'snippet' => mb_substr($snip, 0, 320),
                ];
            }
        }
        return $out;
    }

    private static function searchDuckDuckGoHtml(string $query, int $maxResults): array
    {
        $ch = curl_init('https://html.duckduckgo.com/html/');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query(['q' => $query, 'kl' => 'fr-fr']),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER     => [
                'Accept-Language: fr-FR,fr;q=0.9,en;q=0.8',
                'Content-Type: application/x-www-form-urlencoded',
            ],
        ]);
        $html = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($html) || $html === '' || $code >= 400) {
            return [];
        }

        $results = [];
        if (preg_match_all('/<a[^>]+class="result__a"[^>]+href="([^"]+)"[^>]*>(.*?)<\/a>/is', $html, $linkMatches, PREG_SET_ORDER)) {
            preg_match_all('/<a[^>]+class="result__snippet"[^>]*>(.*?)<\/a>|<div[^>]+class="result__snippet"[^>]*>(.*?)<\/div>/is', $html, $snipMatches);
            $snippets = [];
            if (!empty($snipMatches[0])) {
                foreach ($snipMatches[0] as $i => $full) {
                    $s = ($snipMatches[1][$i] ?? '') !== '' ? $snipMatches[1][$i] : ($snipMatches[2][$i] ?? '');
                    $snippets[] = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                }
            }

            foreach ($linkMatches as $idx => $m) {
                if (count($results) >= $maxResults) {
                    break;
                }
                $href  = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $title = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

                // Décoder les redirections DuckDuckGo (?uddg=...)
                if (str_contains($href, 'uddg=')) {
                    $parsed = parse_url($href);
                    if (!empty($parsed['query'])) {
                        parse_str($parsed['query'], $qs);
                        if (!empty($qs['uddg'])) {
                            $href = (string)$qs['uddg'];
                        }
                    }
                }
                if (str_starts_with($href, '//')) {
                    $href = 'https:' . $href;
                }
                if (!preg_match('#^https?://#i', $href)) {
                    continue;
                }

                $results[] = [
                    'title'   => mb_substr($title, 0, 140),
                    'url'     => $href,
                    'snippet' => mb_substr((string)($snippets[$idx] ?? ''), 0, 320),
                ];
            }
        }

        return $results;
    }
}
