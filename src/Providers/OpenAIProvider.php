<?php

namespace VanillIA\Providers;

use RuntimeException;
use VanillIA\Core\Env;

class OpenAIProvider implements LLMProviderInterface
{
    private string $modelId;
    private array $config;
    private bool $isLocal;

    public function __construct(string $modelId, array $config = [], bool $isLocal = false)
    {
        $this->modelId = trim($modelId);
        $this->config  = $config;
        $this->isLocal = $isLocal;
    }

    private function resolveEndpoint(?callable $onStatus = null): string
    {
        $raw = trim((string)($this->config['base_url'] ?? ''));
        if ($raw === '' && $this->isLocal) {
            $raw = trim((string)Env::get('LOCAL_LLM_BASE_URL', ''));
        }
        if ($raw === '') {
            return 'https://api.openai.com/v1/chat/completions';
        }

        // Supporte plusieurs URLs séparées par des virgules (ex: LAN puis VPN/Tailscale)
        $candidates = array_values(array_filter(array_map('trim', explode(',', $raw))));
        $chosen = $candidates[0];

        if ($this->isLocal) {
            $found = false;
            $loadingBase = null;
            foreach ($candidates as $base) {
                $healthUrl = preg_replace('#/v1(/chat/completions)?$#', '', rtrim($base, '/')) . '/health';
                $probe = curl_init($healthUrl);
                curl_setopt_array($probe, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 2,
                    CURLOPT_TIMEOUT        => 2,
                ]);
                $ok = curl_exec($probe);
                $code = (int)curl_getinfo($probe, CURLINFO_HTTP_CODE);
                curl_close($probe);
                if ($ok !== false && $code === 200) {
                    $chosen = $base;
                    $found = true;
                    break;
                }
                if ($ok !== false && $code === 503) {
                    $loadingBase = $base;
                }
            }

            // Si le modèle est déjà en cours de chargement (HTTP 503), on patiente jusqu'à 60s qu'il soit prêt
            if (!$found && $loadingBase !== null) {
                $chosen = $loadingBase;
                $hUrl = preg_replace('#/v1(/chat/completions)?$#', '', rtrim($loadingBase, '/')) . '/health';
                for ($w = 0; $w < 30; $w++) {
                    if (connection_aborted()) {
                        break;
                    }
                    if ($onStatus) {
                        $onStatus('Chargement du modèle local en VRAM…');
                    } else {
                        echo ": keepalive\n\n";
                        if (ob_get_level() > 0) { @ob_flush(); }
                        flush();
                    }
                    sleep(2);
                    $p = curl_init($hUrl);
                    curl_setopt_array($p, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 1, CURLOPT_TIMEOUT => 2]);
                    $ok = curl_exec($p);
                    $c  = (int)curl_getinfo($p, CURLINFO_HTTP_CODE);
                    curl_close($p);
                    if ($ok !== false && $c === 200) {
                        $found = true;
                        break;
                    }
                }
            }

            // Si le LLM local a été mis en pause par le serveur d'images local, on le réveille automatiquement
            if (!$found) {
                $imgRaw = trim((string)Env::get('LOCAL_IMAGE_BASE_URL', ''));
                $imgKey = trim((string)Env::get('LOCAL_IMAGE_API_KEY', Env::get('LOCAL_LLM_API_KEY', '')));
                if ($imgRaw !== '') {
                    if ($onStatus) {
                        $onStatus('Bascule VRAM : déchargement image & réveil du modèle texte…');
                    }
                    foreach (array_filter(array_map('trim', explode(',', $imgRaw))) as $imgBase) {
                        $uCh = curl_init(rtrim($imgBase, '/') . '/unload?restore_llm=true');
                        $uHeaders = $imgKey !== '' ? ["Authorization: Bearer {$imgKey}"] : [];
                        curl_setopt_array($uCh, [
                            CURLOPT_POST           => true,
                            CURLOPT_HTTPHEADER     => $uHeaders,
                            CURLOPT_RETURNTRANSFER => true,
                            CURLOPT_CONNECTTIMEOUT => 2,
                            CURLOPT_TIMEOUT        => 5,
                        ]);
                        $uRes = curl_exec($uCh);
                        curl_close($uCh);
                        if ($uRes !== false) {
                            for ($w = 0; $w < 30; $w++) {
                                if (connection_aborted()) {
                                    break 2;
                                }
                                if ($onStatus) {
                                    $onStatus('Chargement du modèle local en VRAM…');
                                } else {
                                    echo ": keepalive\n\n";
                                    if (ob_get_level() > 0) { @ob_flush(); }
                                    flush();
                                }
                                sleep(2);
                                foreach ($candidates as $base) {
                                    $hUrl = preg_replace('#/v1(/chat/completions)?$#', '', rtrim($base, '/')) . '/health';
                                    $p = curl_init($hUrl);
                                    curl_setopt_array($p, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 1, CURLOPT_TIMEOUT => 2]);
                                    $ok = curl_exec($p);
                                    $c  = (int)curl_getinfo($p, CURLINFO_HTTP_CODE);
                                    curl_close($p);
                                    if ($ok !== false && $c === 200) {
                                        $chosen = $base;
                                        break 3;
                                    }
                                }
                            }
                            break;
                        }
                    }
                }
            }
        }

        $chosen = rtrim($chosen, '/');
        if (str_ends_with($chosen, '/chat/completions')) {
            return $chosen;
        }
        if (str_ends_with($chosen, '/v1')) {
            return $chosen . '/chat/completions';
        }
        return $chosen . '/v1/chat/completions';
    }

    public function streamChat(array $messages, array $attachments, array $options, callable $onChunk): array
    {
        $defaultEnvKey = $this->isLocal ? Env::get('LOCAL_LLM_API_KEY', '') : Env::get('OPENAI_API_KEY', '');
        $apiKey = trim((string)($this->config['api_key'] ?? $defaultEnvKey));
        if (!$this->isLocal && $apiKey === '') {
            throw new RuntimeException("Clé API OpenAI non configurée.");
        }

        $formatted = [];
        if (!empty($options['system_prompt'])) {
            $formatted[] = ['role' => 'system', 'content' => $options['system_prompt']];
        }

        $total = count($messages);
        foreach ($messages as $idx => $msg) {
            if ($msg['role'] === 'system') {
                continue;
            }
            $role = ($msg['role'] === 'assistant') ? 'assistant' : 'user';

            if ($idx === $total - 1 && $role === 'user' && !empty($attachments)) {
                $contentParts = [['type' => 'text', 'text' => $msg['content']]];
                foreach ($attachments as $att) {
                    if (!empty($att['base64_data']) && str_starts_with($att['mime_type'], 'image/')) {
                        $contentParts[] = [
                            'type' => 'image_url',
                            'image_url' => [
                                'url' => "data:{$att['mime_type']};base64,{$att['base64_data']}"
                            ]
                        ];
                    } elseif (!empty($att['extracted_text'])) {
                        $contentParts[] = [
                            'type' => 'text',
                            'text' => "\n\n--- Fichier joint ({$att['original_name']}) ---\n" . $att['extracted_text']
                        ];
                    }
                }
                $formatted[] = ['role' => 'user', 'content' => $contentParts];
            } else {
                $formatted[] = ['role' => $role, 'content' => $msg['content']];
            }
        }

        $payload = [
            'model'          => $this->modelId,
            'messages'       => $formatted,
            'stream'         => true,
            'stream_options' => ['include_usage' => true]
        ];
        if ($this->isLocal) {
            $payload['max_tokens'] = (int)($options['max_tokens'] ?? 8192);
        } else {
            $payload['max_completion_tokens'] = (int)($options['max_tokens'] ?? 4096);
        }

        $inputTokens  = 0;
        $outputTokens = 0;
        $buffer       = '';
        $rawErrorBody = '';
        $lastBeat     = time();

        $sendKeepalive = static function () use (&$lastBeat): void {
            $now = time();
            if (($now - $lastBeat) >= 3) {
                $lastBeat = $now;
                echo ": keepalive\n\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            }
        };

        $onStatus = is_callable($options['on_status'] ?? null) ? $options['on_status'] : null;
        $endpoint = $this->resolveEndpoint($onStatus);
        if ($onStatus) {
            $onStatus($this->isLocal ? 'Traitement du prompt sur la GPU…' : 'En attente de la réponse…');
        }
        $headers  = ["Content-Type: application/json"];
        if ($apiKey !== '') {
            $headers[] = "Authorization: Bearer {$apiKey}";
        }

        $reasoningNotified = false;
        $maxAttempts = $this->isLocal ? 30 : 1;
        $httpCode = 0;
        $curlErr  = '';

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $buffer       = '';
            $rawErrorBody = '';
            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_POST             => true,
                CURLOPT_HTTPHEADER       => $headers,
                CURLOPT_POSTFIELDS       => json_encode($payload),
                CURLOPT_RETURNTRANSFER   => false,
                CURLOPT_CONNECTTIMEOUT   => $this->isLocal ? 5 : 15,
                CURLOPT_TIMEOUT          => $this->isLocal ? 0 : 300,
                CURLOPT_NOPROGRESS       => false,
                CURLOPT_PROGRESSFUNCTION => static function () use ($sendKeepalive): int {
                    if (connection_aborted()) {
                        return 1;
                    }
                    $sendKeepalive();
                    return 0;
                },
                CURLOPT_WRITEFUNCTION    => function ($ch, $chunk) use (&$buffer, &$rawErrorBody, &$inputTokens, &$outputTokens, &$lastBeat, &$reasoningNotified, $onChunk, $onStatus, $sendKeepalive) {
                    if (connection_aborted()) {
                        return 0;
                    }
                    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    if ($code >= 400) {
                        $rawErrorBody .= $chunk;
                        return strlen($chunk);
                    }

                    $buffer .= $chunk;
                    while (($pos = strpos($buffer, "\n")) !== false) {
                        $line = trim(substr($buffer, 0, $pos));
                        $buffer = substr($buffer, $pos + 1);

                        if (str_starts_with($line, 'data: ')) {
                            $jsonStr = substr($line, 6);
                            if ($jsonStr === '[DONE]') {
                                continue;
                            }
                            $data = json_decode($jsonStr, true);
                            if (!is_array($data)) {
                                continue;
                            }
                            $delta = $data['choices'][0]['delta']['content'] ?? '';
                            if ($delta !== '') {
                                $lastBeat = time();
                                $onChunk($delta);
                            } else {
                                if (!$reasoningNotified && !empty($data['choices'][0]['delta']['reasoning_content']) && $onStatus) {
                                    $reasoningNotified = true;
                                    $onStatus('Réflexion du modèle en cours…');
                                }
                                $sendKeepalive();
                            }
                            if (!empty($data['usage'])) {
                                $inputTokens  = (int)($data['usage']['prompt_tokens'] ?? 0);
                                $outputTokens = (int)($data['usage']['completion_tokens'] ?? 0);
                            }
                        }
                    }
                    return strlen($chunk);
                }
            ]);

            curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr  = curl_error($ch);
            curl_close($ch);

            // Si llama-server renvoie 503 (Loading model), patienter 2s et réessayer automatiquement
            if ($this->isLocal && $httpCode === 503 && $attempt < $maxAttempts && !connection_aborted()) {
                if ($onStatus) {
                    $onStatus('Chargement du modèle local en VRAM…');
                } else {
                    $sendKeepalive();
                }
                sleep(2);
                continue;
            }
            break;
        }

        if ($curlErr || $httpCode >= 400) {
            $apiMsg = $curlErr;
            if (!empty($rawErrorBody)) {
                $decodedErr = json_decode($rawErrorBody, true);
                $apiMsg = $decodedErr['error']['message'] ?? substr(strip_tags($rawErrorBody), 0, 300);
            }
            $label = $this->isLocal ? 'Serveur IA local' : 'API OpenAI';
            throw new RuntimeException("Erreur {$label} (HTTP {$httpCode}) : " . $apiMsg);
        }

        return [
            'input_tokens'  => $inputTokens,
            'output_tokens' => $outputTokens
        ];
    }
}
