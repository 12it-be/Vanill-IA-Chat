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
     * Couche 1 RGPD (0 ms, déterministe) : supprime IP, emails, chemins locaux/UNC, clés API et hostnames internes.
     */
    public static function scrubSensitiveData(string $text): string
    {
        $s = $text;
        // Clés API / tokens
        $s = preg_replace('/\b(?:sk-[a-z0-9_-]{10,}|AIza[a-z0-9_-]{15,}|tvly-[a-z0-9_-]{8,}|BSA[a-z0-9_-]{8,})\b/i', '', $s);
        // Adresses IPv4 (+ port/CIDR éventuel)
        $s = preg_replace('/\b(?:\d{1,3}\.){3}\d{1,3}(?:\/\d{1,2}|:\d{1,5})?\b/', '', $s);
        // Emails
        $s = preg_replace('/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i', '', $s);
        // Chemins UNC / Windows (\\srv\share ou C:\...)
        $s = preg_replace('/\\\\\\\\[a-z0-9._-]+\\\\[^\s]+/i', '', $s);
        $s = preg_replace('/\b[A-Z]:\\\\[^\s]+/i', '', $s);
        // Noms de serveurs/postes internes typiques (ex: HOFEXsrvweb01, HCAFOPC02, DC01, SRV-SQL01)
        $s = preg_replace('/\b[A-Z0-9]{2,}(?:srv|dc|pc|vm|sql|app|web|fw|nas|esx|ad)[a-z0-9_-]*\d+[a-z0-9_-]*\b/i', '', $s);
        $s = preg_replace('/\s+/', ' ', (string)$s);
        return trim($s);
    }

    /**
     * Couche 1 + Couche 2 RGPD :
     * Demande au modèle actif (local rapide sans thinking, ou cloud via Provider) de réécrire la demande
     * en 4–10 mots-clés web 100 % neutres et anonymisés, puis applique le scrubbing regex en filet de sécurité.
     */
    public static function prepareAnonymizedQuery(string $prompt, array $history = [], array $model = [], $providerInstance = null): string
    {
        $fallback = self::scrubSensitiveData(self::resolveSearchQuery($prompt, $history));
        if ($fallback === '') {
            return '';
        }

        $recent = array_slice($history, -4);
        $ctxLines = [];
        foreach ($recent as $h) {
            $r = ($h['role'] ?? 'user') === 'assistant' ? 'Assistant' : 'User';
            $c = mb_substr(trim((string)($h['content'] ?? '')), 0, 260);
            if ($c !== '') {
                $ctxLines[] = "{$r}: {$c}";
            }
        }
        $ctxText = implode("\n", $ctxLines);
        if ($ctxText === '') {
            $ctxText = "User: " . mb_substr($prompt, 0, 300);
        }

        $today = date('Y-m-d');
        $rewriteSystem = "Date du jour : {$today}. Génère UNIQUEMENT une requête de recherche web courte (4 à 10 mots-clés) pour répondre à la dernière demande de l'utilisateur (en reprenant le sujet de la question précédente si l'utilisateur fait une relance comme 'et maintenant ?', 'réessaie', 'vérifie'). RÈGLE RGPD STRICTE : n'inclus JAMAIS de noms de clients, serveurs internes, IP, emails ou chemins locaux. Aucun guillemet, aucune explication, uniquement la requête.";

        // Réécriture ultra-rapide sur modèle local (OpenAI-compatible : Qwen4 / llama.cpp / Ollama)
        if (($model['provider'] ?? '') === 'local') {
            $cfg = [];
            if (!empty($model['config_json'])) {
                $dec = \VanillIA\Core\Security::decrypt((string)$model['config_json']);
                $cfg = is_string($dec) ? (json_decode($dec, true) ?: []) : [];
            }
            $baseUrl = rtrim((string)($cfg['base_url'] ?? Env::get('LOCAL_LLM_URL', '')), '/');
            $apiKey  = (string)($cfg['api_key'] ?? Env::get('LOCAL_LLM_API_KEY', ''));

            if ($baseUrl !== '') {
                $endpoint = str_ends_with($baseUrl, '/v1') ? $baseUrl . '/chat/completions' : $baseUrl . '/v1/chat/completions';
                $payload = [
                    'model'       => $model['model_identifier'] ?? 'local',
                    'temperature' => 0.1,
                    'max_tokens'  => 48,
                    'stream'      => false,
                    'chat_template_kwargs' => ['enable_thinking' => false],
                    'messages'    => [
                        ['role' => 'system', 'content' => $rewriteSystem],
                        ['role' => 'user',   'content' => $ctxText],
                    ],
                ];

                $headers = ['Content-Type: application/json', 'Accept: application/json'];
                if ($apiKey !== '') {
                    $headers[] = 'Authorization: Bearer ' . $apiKey;
                }

                $ch = curl_init($endpoint);
                curl_setopt_array($ch, [
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => json_encode($payload),
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_TIMEOUT        => 6,
                    CURLOPT_HTTPHEADER     => $headers,
                ]);
                $raw  = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($raw !== false && $code >= 200 && $code < 300) {
                    $data = json_decode($raw, true);
                    $rewritten = (string)($data['choices'][0]['message']['content'] ?? '');
                    $rewritten = preg_replace('/<think>[\s\S]*?<\/think>/i', '', $rewritten);
                    $rewritten = trim((string)$rewritten, " \t\n\r\0\x0B\"'«»`");
                    $rewritten = strtok($rewritten, "\n") ?: '';
                    $rewritten = self::scrubSensitiveData($rewritten);
                    if (mb_strlen($rewritten) >= 4 && mb_strlen($rewritten) <= 160) {
                        return $rewritten;
                    }
                }
            }
        } elseif ($providerInstance !== null && method_exists($providerInstance, 'streamChat')) {
            // Réécriture pour modèles cloud (Gemini / Vertex / OpenAI / Anthropic) — on scrub le contexte avant envoi
            try {
                $scrubbedCtx = self::scrubSensitiveData($ctxText);
                $rewritten = '';
                $providerInstance->streamChat(
                    [['role' => 'user', 'content' => $scrubbedCtx]],
                    [],
                    ['system_prompt' => $rewriteSystem, 'temperature' => 0.1, 'max_tokens' => 48],
                    function (string $chunk) use (&$rewritten) {
                        $rewritten .= $chunk;
                    }
                );
                $rewritten = preg_replace('/<think>[\s\S]*?<\/think>/i', '', $rewritten);
                $rewritten = trim((string)$rewritten, " \t\n\r\0\x0B\"'«»`");
                $rewritten = strtok($rewritten, "\n") ?: '';
                $rewritten = self::scrubSensitiveData($rewritten);
                if (mb_strlen($rewritten) >= 4 && mb_strlen($rewritten) <= 160) {
                    return $rewritten;
                }
            } catch (\Throwable $e) {
                // Fallback silencieux
            }
        }

        return $fallback;
    }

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
            '/^(re-?cherche|cherche|r[eé]essaie|essaie|retry|again|encore|et\s+maintenant|maintenant|et\s+l[aà]|oui|yes|ok|go|vas-y|confirme|v[eé]rifie|recoupe|plus d\'?infos?|d[eé]taille|approfondis|tu peux|tu as acc[eè]s|peux-tu|fais)/iu',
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
