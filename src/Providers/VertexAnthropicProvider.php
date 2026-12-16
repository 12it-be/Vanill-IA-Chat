<?php

namespace VanillIA\Providers;

use RuntimeException;
use VanillIA\Core\Env;

class VertexAnthropicProvider implements LLMProviderInterface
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
        $region    = trim((string)($this->config['region'] ?? ($allowEnv ? Env::get('VERTEX_REGION', 'europe-west1') : 'europe-west1')));
        if ($region === '') {
            $region = 'europe-west1';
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
        $url = "https://{$host}/v1/projects/" . rawurlencode($projectId) . "/locations/" . rawurlencode($region) . "/publishers/anthropic/models/" . rawurlencode($this->modelId) . ":streamRawPredict";

        $apiMessages = [];
        $total = count($messages);
        foreach ($messages as $idx => $msg) {
            if (($msg['role'] ?? '') === 'system') {
                continue;
            }
            $role = ($msg['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $text = (string)($msg['content'] ?? '');

            if ($idx === $total - 1 && $role === 'user' && !empty($attachments)) {
                $contentBlocks = [];
                foreach ($attachments as $att) {
                    if (!empty($att['base64_data']) && in_array($att['mime_type'], ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
                        $contentBlocks[] = [
                            'type'   => 'image',
                            'source' => [
                                'type'       => 'base64',
                                'media_type' => $att['mime_type'],
                                'data'       => $att['base64_data'],
                            ],
                        ];
                    } elseif (!empty($att['base64_data']) && ($att['mime_type'] ?? '') === 'application/pdf') {
                        $contentBlocks[] = [
                            'type'   => 'document',
                            'source' => [
                                'type'       => 'base64',
                                'media_type' => 'application/pdf',
                                'data'       => $att['base64_data'],
                            ],
                        ];
                    } elseif (!empty($att['extracted_text'])) {
                        $text .= "\n\n--- Fichier joint (" . $att['original_name'] . ") ---\n" . $att['extracted_text'] . "\n--- Fin ---\n";
                    }
                }
                $contentBlocks[] = ['type' => 'text', 'text' => $text ?: 'Analyse ce fichier.'];
                $apiMessages[] = ['role' => $role, 'content' => $contentBlocks];
            } else {
                $apiMessages[] = ['role' => $role, 'content' => $text];
            }
        }

        $payload = [
            'anthropic_version' => 'vertex-2023-10-16',
            'max_tokens'        => (int)($options['max_tokens'] ?? 8192),
            'temperature'       => (float)($options['temperature'] ?? 0.7),
            'stream'            => true,
            'messages'          => $apiMessages,
        ];
        if (!empty($options['system_prompt'])) {
            $payload['system'] = (string)$options['system_prompt'];
        }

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

                    $type = $data['type'] ?? '';
                    if ($type === 'content_block_delta' && ($data['delta']['type'] ?? '') === 'text_delta') {
                        $txt = (string)($data['delta']['text'] ?? '');
                        if ($txt !== '') {
                            $onChunk($txt);
                        }
                    } elseif ($type === 'message_start' && isset($data['message']['usage']['input_tokens'])) {
                        $inputTokens = (int)$data['message']['usage']['input_tokens'];
                    } elseif ($type === 'message_delta' && isset($data['usage']['output_tokens'])) {
                        $outputTokens = (int)$data['usage']['output_tokens'];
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
            throw new RuntimeException("Erreur réseau GCP Vertex Claude : " . $curlErr);
        }
        if ($httpCode >= 400) {
            $errJson = json_decode($rawErrorBody, true);
            $errMsg  = $errJson['error']['message'] ?? ($errJson[0]['error']['message'] ?? $rawErrorBody);
            throw new RuntimeException("Erreur GCP Vertex Claude (HTTP {$httpCode}) : " . trim((string)$errMsg));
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
