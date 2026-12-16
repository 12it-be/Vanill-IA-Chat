<?php

namespace VanillIA\Providers;

use RuntimeException;
use VanillIA\Core\Env;

class VertexMistralProvider implements LLMProviderInterface
{
    private string $modelId;
    private array $config;

    public function __construct(string $modelId, array $config = [])
    {
        $this->modelId = trim($modelId);
        $this->config  = $config;
    }

    public function streamChat(array $messages, array $attachments, array $options, callable $onChunk): array
    {
        $allowEnv  = (bool)($this->config['allow_env_fallback'] ?? false);
        $saJson    = trim((string)($this->config['service_account_json'] ?? ''));
        $projectId = trim((string)($this->config['project_id'] ?? ($allowEnv ? Env::get('VERTEX_PROJECT_ID', '') : '')));
        // Sur GCP Europe, les modèles Mistral (Medium 3, Codestral 2, Small 3.1) sont hébergés sur europe-west4 (Pays-Bas)
        $region    = trim((string)($this->config['mistral_region'] ?? 'europe-west4'));
        if ($region === '') {
            $region = 'europe-west4';
        }
        $keyPath   = trim((string)($this->config['key_path'] ?? ($allowEnv ? Env::get('VERTEX_KEY_PATH', '') : '')));

        $sa = null;
        if ($saJson !== '') {
            $sa = json_decode($saJson, true);
        } elseif ($keyPath !== '' && file_exists($keyPath)) {
            $sa = json_decode((string)file_get_contents($keyPath), true);
        }
        if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
            throw new RuntimeException("Compte de Service GCP Vertex AI manquant. Colle ton JSON dans Admin → BYOK → GCP Vertex AI (UE).");
        }
        if ($projectId === '' && !empty($sa['project_id'])) {
            $projectId = trim((string)$sa['project_id']);
        }
        if ($projectId === '') {
            throw new RuntimeException("project_id manquant dans le Compte de Service GCP Vertex AI.");
        }

        $accessToken = $this->getVertexAccessToken($sa);
        $host = match ($region) {
            'global' => 'aiplatform.googleapis.com',
            'eu'     => 'aiplatform.eu.rep.googleapis.com',
            'us'     => 'aiplatform.us.rep.googleapis.com',
            default  => $region . '-aiplatform.googleapis.com',
        };
        $url = "https://{$host}/v1/projects/" . rawurlencode($projectId) . "/locations/" . rawurlencode($region) . "/publishers/mistralai/models/" . rawurlencode($this->modelId) . ":streamRawPredict";

        $apiMessages = [];
        if (!empty($options['system_prompt'])) {
            $apiMessages[] = ['role' => 'system', 'content' => (string)$options['system_prompt']];
        }

        $total = count($messages);
        foreach ($messages as $idx => $msg) {
            if (($msg['role'] ?? '') === 'system') {
                continue;
            }
            $role = ($msg['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $text = (string)($msg['content'] ?? '');

            if ($idx === $total - 1 && $role === 'user' && !empty($attachments)) {
                $parts = [];
                foreach ($attachments as $att) {
                    if (!empty($att['base64_data']) && in_array($att['mime_type'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
                        $parts[] = [
                            'type'      => 'image_url',
                            'image_url' => ['url' => 'data:' . $att['mime_type'] . ';base64,' . $att['base64_data']],
                        ];
                    } elseif (!empty($att['extracted_text'])) {
                        $text .= "\n\n--- Fichier joint (" . $att['original_name'] . ") ---\n" . $att['extracted_text'] . "\n--- Fin ---\n";
                    }
                }
                if (!empty($parts)) {
                    $parts[] = ['type' => 'text', 'text' => $text ?: 'Analyse cette image.'];
                    $apiMessages[] = ['role' => $role, 'content' => $parts];
                } else {
                    $apiMessages[] = ['role' => $role, 'content' => $text];
                }
            } else {
                $apiMessages[] = ['role' => $role, 'content' => $text];
            }
        }

        $payload = [
            'model'       => $this->modelId,
            'messages'    => $apiMessages,
            'temperature' => (float)($options['temperature'] ?? 0.7),
            'max_tokens'  => (int)($options['max_tokens'] ?? 8192),
            'stream'      => true,
        ];

        $inputTokens  = 0;
        $outputTokens = 0;
        $buffer       = '';
        $rawErrorBody = '';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT        => 180,
            CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$buffer, &$rawErrorBody, &$inputTokens, &$outputTokens, $onChunk) {
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($httpCode >= 400) {
                    $rawErrorBody .= $chunk;
                    return strlen($chunk);
                }

                $buffer .= $chunk;
                while (($pos = strpos($buffer, "\n")) !== false) {
                    $line   = trim(substr($buffer, 0, $pos));
                    $buffer = substr($buffer, $pos + 1);
                    if (!str_starts_with($line, 'data: ')) {
                        continue;
                    }
                    $jsonStr = substr($line, 6);
                    if ($jsonStr === '[DONE]') {
                        continue;
                    }
                    $data = json_decode($jsonStr, true);
                    if (!is_array($data)) {
                        continue;
                    }

                    $delta = (string)($data['choices'][0]['delta']['content'] ?? '');
                    if ($delta !== '') {
                        $onChunk($delta);
                    }
                    if (isset($data['usage'])) {
                        $inputTokens  = (int)($data['usage']['prompt_tokens'] ?? $inputTokens);
                        $outputTokens = (int)($data['usage']['completion_tokens'] ?? $outputTokens);
                    }
                }
                return strlen($chunk);
            },
        ]);

        curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            throw new RuntimeException("Erreur réseau GCP Vertex Mistral : " . $curlErr);
        }
        if ($httpCode >= 400) {
            $errJson = json_decode($rawErrorBody, true);
            $errMsg  = $errJson['error']['message'] ?? ($errJson['message'] ?? $rawErrorBody);
            throw new RuntimeException("Erreur GCP Vertex Mistral (HTTP {$httpCode}) : " . trim((string)$errMsg));
        }

        return [
            'input_tokens'  => $inputTokens,
            'output_tokens' => $outputTokens,
        ];
    }

    private function getVertexAccessToken(array $sa): string
    {
        $cacheFile = sys_get_temp_dir() . '/vanillia_vertex_token_' . md5((string)$sa['client_email']) . '.json';
        if (file_exists($cacheFile)) {
            $cached = json_decode((string)file_get_contents($cacheFile), true);
            if (!empty($cached['access_token']) && ($cached['expires_at'] ?? 0) > time() + 60) {
                return $cached['access_token'];
            }
        }

        $now = time();
        $header = $this->b64u(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claim  = $this->b64u(json_encode([
            'iss'   => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/cloud-platform',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'exp'   => $now + 3600,
            'iat'   => $now,
        ]));
        $sigInput = $header . '.' . $claim;
        $sig = '';
        if (!openssl_sign($sigInput, $sig, $sa['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException("Échec de la signature JWT OpenSSL RS256.");
        }
        $jwt = $sigInput . '.' . $this->b64u($sig);

        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ]),
        ]);
        $res = json_decode((string)curl_exec($ch), true);
        curl_close($ch);

        if (empty($res['access_token'])) {
            throw new RuntimeException("Impossible d'obtenir le token OAuth2 Vertex AI.");
        }
        @file_put_contents($cacheFile, json_encode([
            'access_token' => $res['access_token'],
            'expires_at'   => $now + (int)($res['expires_in'] ?? 3500),
        ]));
        return $res['access_token'];
    }

    private function b64u(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
