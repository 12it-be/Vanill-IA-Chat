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
    /**
     * Si l'utilisateur tape une relance courte ("recherche encore une fois", "vérifie", "plus d'infos", "oui vas-y"...),
     * réutilise ou enrichit automatiquement la dernière vraie question utilisateur de l'historique.
     */
    public static function resolveSearchQuery(string $prompt, array $history = []): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $prompt));
        if ($clean === '') {
            return '';
        }

        $isFollowUp = mb_strlen($clean) < 75 && (bool)preg_match(
            '/^(re-?cherche|cherche|r[eé]essaie|retry|again|encore|oui|yes|ok|go|vas-y|confirme|v[eé]rifie|recoupe|plus d\'?infos?|d[eé]taille|approfondis|tu peux|peux-tu|fais)/iu',
            $clean
        );

        if (!$isFollowUp || empty($history)) {
            return $clean;
        }

        // Cherche le dernier message utilisateur substantiel dans l'historique (avant le message courant)
        $prevUser = '';
        for ($i = count($history) - 1; $i >= 0; $i--) {
            if (($history[$i]['role'] ?? '') !== 'user') {
                continue;
            }
            $cand = trim(preg_replace('/\s+/', ' ', (string)($history[$i]['content'] ?? '')));
            if ($cand === '' || mb_strtolower($cand) === mb_strtolower($clean)) {
                continue;
            }
            if (mb_strlen($cand) >= 12) {
                $prevUser = $cand;
                break;
            }
        }

        if ($prevUser === '') {
            return $clean;
        }

        // Si la relance est purement "recherche encore une fois" / "réessaie" / "oui go", on relance la question d'origine
        $pureRetry = (bool)preg_match(
            '/^(re-?cherche(\s+encore(\s+une\s+fois)?)?|encore(\s+une\s+fois)?|r[eé]essaie|retry|try\s+again|oui|yes|ok|go|vas-y|fais-le|confirme|v[eé]rifie)\s*[.!?]*$/iu',
            $clean
        );

        return $pureRetry ? $prevUser : ($prevUser . ' ' . $clean);
    }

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
            $tavily = self::searchTavily($tavilyKey, $query, $maxResults);
            if (!empty($tavily['results'])) {
                return [
                    'results'  => $tavily['results'],
                    'answer'   => $tavily['answer'],
                    'provider' => 'Tavily',
                    'has_api'  => $hasApi,
                ];
            }
        }

        // 2. Priorité Brave Search API
        if ($braveKey !== '') {
            $results = self::searchBrave($braveKey, $query, $maxResults);
            if (!empty($results)) {
                return ['results' => $results, 'answer' => '', 'provider' => 'Brave Search', 'has_api' => $hasApi];
            }
        }

        // 3. SearXNG auto-hébergé
        if ($searxUrl !== '') {
            $results = self::searchSearxng($searxUrl, $query, $maxResults);
            if (!empty($results)) {
                return ['results' => $results, 'answer' => '', 'provider' => 'SearXNG', 'has_api' => $hasApi];
            }
        }

        // 4. Fallback gratuit DuckDuckGo HTML
        $ddg = self::searchDuckDuckGoHtml($query, $maxResults);
        return [
            'results'  => $ddg,
            'answer'   => '',
            'provider' => !empty($ddg) ? 'DuckDuckGo' : 'none',
            'has_api'  => $hasApi,
        ];
    }

    private static function isNewsQuery(string $query): bool
    {
        return (bool)preg_match(
            '/\b(dernier|derni[eè]re|derniers|derni[eè]res|r[eé]cent|r[eé]cente|r[eé]cents|actu|actualit[eé]s?|info|infos|nouvelle|nouvelles|aujourd\'?hui|hier|semaine|mois|ce\s+jour|d[eé]c[eè]s|mort|quitt[eé]|piratage|cyberattaque|cve|latest|recent|news|today|breaking|died|passed\s+away|202[5-9])\b/iu',
            $query
        );
    }

    private static function searchTavily(string $apiKey, string $query, int $maxResults): array
    {
        $isNews = self::isNewsQuery($query);
        $body = [
            'api_key'        => $apiKey,
            'query'          => $query,
            'search_depth'   => 'basic',
            'max_results'    => $maxResults,
            'include_answer' => 'basic',
        ];
        if ($isNews) {
            $body['topic'] = 'news';
            $body['days']  = 45;
        }

        $ch = curl_init('https://api.tavily.com/search');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $code < 200 || $code >= 400) {
            return ['results' => [], 'answer' => ''];
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['results'])) {
            return ['results' => [], 'answer' => ''];
        }

        $out = [];
        foreach ($data['results'] as $item) {
            if (count($out) >= $maxResults) {
                break;
            }
            $title = trim(strip_tags((string)($item['title'] ?? '')));
            $link  = trim((string)($item['url'] ?? ''));
            $snip  = trim(preg_replace('/\s+/', ' ', strip_tags((string)($item['content'] ?? ''))));
            $pub   = trim((string)($item['published_date'] ?? ''));
            if ($link !== '' && $title !== '') {
                $out[] = [
                    'title'   => mb_substr($title, 0, 160),
                    'url'     => $link,
                    'date'    => $pub,
                    'snippet' => mb_substr($snip, 0, 600),
                ];
            }
        }
        $answer = trim((string)($data['answer'] ?? ''));
        return ['results' => $out, 'answer' => mb_substr($answer, 0, 900)];
    }

    private static function searchBrave(string $apiKey, string $query, int $maxResults): array
    {
        $url = 'https://api.search.brave.com/res/v1/web/search?q=' . urlencode($query) . '&count=' . max(1, min(10, $maxResults));
        if (self::isNewsQuery($query)) {
            $url .= '&freshness=pm';
        }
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
            $pub   = trim((string)($item['page_age'] ?? ($item['age'] ?? '')));
            if ($link !== '' && $title !== '') {
                $out[] = [
                    'title'   => mb_substr($title, 0, 160),
                    'url'     => $link,
                    'date'    => $pub,
                    'snippet' => mb_substr($snip, 0, 600),
                ];
            }
        }
        return $out;
    }

    public static function buildPromptInjection(string $query, array $results, string $summaryAnswer = ''): string
    {
        if (empty($results)) {
            return '';
        }

        $today = date('d/m/Y');
        $lines = [
            "=== RÉSULTATS DE RECHERCHE WEB EN DIRECT ({$today}) ===",
            "Requête : {$query}",
            "Consigne : réponds DIRECTEMENT et factuellement à la question de l'utilisateur en t'appuyant sur ces sources datées (sans poser de questions de clarification inutiles si la réponse figure dans les sources). Cite les sources pertinentes en Markdown [Titre](URL).",
            ""
        ];

        if (trim($summaryAnswer) !== '') {
            $lines[] = "Synthèse rapide du moteur de recherche : " . trim($summaryAnswer);
            $lines[] = "";
        }

        foreach ($results as $idx => $r) {
            $num   = $idx + 1;
            $title = $r['title'] ?: 'Source';
            $url   = $r['url'] ?: '';
            $date  = trim((string)($r['date'] ?? ''));
            $snip  = $r['snippet'] ?: '';
            $dateTag = $date !== '' ? " [Publié : {$date}]" : '';
            $lines[] = "[{$num}] {$title}{$dateTag} ({$url})";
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
