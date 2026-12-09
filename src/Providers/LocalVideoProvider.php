<?php

namespace VanillIA\Providers;

use RuntimeException;
use VanillIA\Core\Env;
use VanillIA\Core\Router;

class LocalVideoProvider implements LLMProviderInterface
{
    private string $modelId;
    private array $config;

    public function __construct(string $modelId, array $config = [])
    {
        $this->modelId = trim($modelId);
        $this->config  = $config;
    }

    private function resolveEndpoint(): string
    {
        $raw = trim((string)($this->config['base_url'] ?? ''));
        if ($raw === '') {
            $raw = trim((string)Env::get('LOCAL_VIDEO_BASE_URL', ''));
        }
        if ($raw === '') {
            $raw = trim((string)Env::get('LOCAL_IMAGE_BASE_URL', ''));
        }
        if ($raw === '') {
            $raw = 'http://127.0.0.1:8081';
        }

        $candidates = array_values(array_filter(array_map('trim', explode(',', $raw))));
        $chosen = $candidates[0];

        if (count($candidates) > 1) {
            foreach ($candidates as $base) {
                $healthUrl = rtrim($base, '/');
                $healthUrl = preg_replace('#/v1(/videos/generations)?$#', '', $healthUrl) . '/health';
                $probe = curl_init($healthUrl);
                curl_setopt_array($probe, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 2,
                    CURLOPT_TIMEOUT        => 2,
                ]);
                $ok   = curl_exec($probe);
                $code = (int)curl_getinfo($probe, CURLINFO_HTTP_CODE);
                curl_close($probe);
                if ($ok !== false && $code >= 200 && $code < 500) {
                    $chosen = $base;
                    break;
                }
            }
        }

        $chosen = rtrim($chosen, '/');
        if (str_ends_with($chosen, '/videos/generations')) {
            return $chosen;
        }
        if (str_ends_with($chosen, '/v1')) {
            return $chosen . '/videos/generations';
        }
        return $chosen . '/v1/videos/generations';
    }

    public function streamChat(array $messages, array $attachments, array $options, callable $onChunk): array
    {
        $prompt = '';
        for ($i = count($messages) - 1; $i >= 0; $i--) {
            if (($messages[$i]['role'] ?? '') === 'user') {
                $prompt = trim((string)($messages[$i]['content'] ?? ''));
                break;
            }
        }
        if ($prompt === '') {
            throw new RuntimeException("Prompt vidéo vide.");
        }

        $apiKey   = trim((string)($this->config['api_key'] ?? Env::get('LOCAL_VIDEO_API_KEY', Env::get('LOCAL_IMAGE_API_KEY', Env::get('LOCAL_LLM_API_KEY', '')))));
        $endpoint = $this->resolveEndpoint();

        $mediaOpts = is_array($options['media_options'] ?? null) ? $options['media_options'] : [];
        $allowedVidSizes = ['1280x704', '704x1280', '960x960', '1280x720', '720x1280', '1024x1024'];
        $vidSize = in_array((string)($mediaOpts['size'] ?? ''), $allowedVidSizes, true) ? (string)$mediaOpts['size'] : '1280x704';
        $numFrames = (isset($mediaOpts['num_frames']) && is_numeric($mediaOpts['num_frames']))
            ? max(17, min(121, (int)$mediaOpts['num_frames']))
            : 65;
        $vidSteps = (isset($mediaOpts['steps']) && is_numeric($mediaOpts['steps']) && (int)$mediaOpts['steps'] > 0)
            ? max(10, min(50, (int)$mediaOpts['steps']))
            : 40;

        $payload = [
            'model'          => $this->modelId ?: 'wan2.2-ti2v-5b',
            'prompt'         => $prompt,
            'size'           => $vidSize,
            'num_frames'     => $numFrames,
            'steps'          => $vidSteps,
            'guidance_scale' => 5.0,
            'fps'            => 16,
        ];
        if (isset($mediaOpts['seed']) && $mediaOpts['seed'] !== '' && is_numeric($mediaOpts['seed'])) {
            $payload['seed'] = max(0, (int)$mediaOpts['seed']);
        }

        $imagesB64 = [];
        foreach ($attachments as $att) {
            if (!empty($att['base64_data']) && str_starts_with((string)($att['mime_type'] ?? ''), 'image/')) {
                $imagesB64[] = $att['base64_data'];
            }
        }
        if (!empty($imagesB64)) {
            $payload['images_b64'] = $imagesB64;
            $payload['image_b64']  = $imagesB64[0];
        }

        $onStatus = is_callable($options['on_status'] ?? null) ? $options['on_status'] : null;
        if ($onStatus) {
            $actionLabel = !empty($imagesB64)
                ? 'Chargement de Wan 2.2 & animation de la photo (2–4 min)…'
                : 'Chargement de Wan 2.2 & génération vidéo (2–4 min)…';
            $onStatus($actionLabel);
        }

        $headers = ['Content-Type: application/json'];
        if ($apiKey !== '') {
            $headers[] = "Authorization: Bearer {$apiKey}";
        }

        $lastBeat = time();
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

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST             => true,
            CURLOPT_HTTPHEADER       => $headers,
            CURLOPT_POSTFIELDS       => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER   => true,
            CURLOPT_CONNECTTIMEOUT   => 5,
            CURLOPT_TIMEOUT          => 0,
            CURLOPT_NOPROGRESS       => false,
            CURLOPT_PROGRESSFUNCTION => static function () use ($sendKeepalive): int {
                if (connection_aborted()) {
                    return 1;
                }
                $sendKeepalive();
                return 0;
            },
        ]);

        $rawBody  = curl_exec($ch);
        $curlErr  = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($rawBody === false || $curlErr !== '') {
            throw new RuntimeException("Impossible de joindre le serveur vidéo local ({$endpoint}) : {$curlErr}");
        }
        if ($httpCode >= 400) {
            $errJson = json_decode($rawBody, true);
            $msg = $errJson['detail'] ?? $errJson['error']['message'] ?? substr(strip_tags($rawBody), 0, 300);
            throw new RuntimeException("Erreur serveur vidéo (HTTP {$httpCode}) : {$msg}");
        }

        $data = json_decode($rawBody, true);
        $b64  = $data['data'][0]['b64_json'] ?? '';
        if ($b64 === '') {
            throw new RuntimeException("Réponse invalide du serveur vidéo (b64_json manquant).");
        }

        $mp4Bytes = base64_decode($b64, true);
        if ($mp4Bytes === false) {
            throw new RuntimeException("Décodage base64 de la vidéo échoué.");
        }

        $genDir = dirname(__DIR__, 2) . '/storage/generated';
        if (!is_dir($genDir) && !@mkdir($genDir, 0750, true)) {
            throw new RuntimeException("Impossible de créer le dossier storage/generated.");
        }

        $filename = 'vid_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.mp4';
        if (file_put_contents($genDir . '/' . $filename, $mp4Bytes) === false) {
            throw new RuntimeException("Impossible d'enregistrer la vidéo générée.");
        }

        $vidUrl     = Router::url('/api/media/' . $filename);
        $elapsed    = $data['elapsed_seconds'] ?? null;
        $seed       = $data['seed'] ?? null;
        $mode       = $data['mode'] ?? null;
        $modelLabel = $mode ?: ($this->modelId ?: 'Local');

        $meta = [];
        if ($elapsed !== null) {
            $meta[] = "{$elapsed}s";
        }
        if ($seed !== null) {
            $meta[] = "seed: {$seed}";
        }
        $suffix = !empty($meta) ? (' · ' . implode(' · ', $meta)) : '';

        $html = "<video controls autoplay loop muted playsinline src=\"{$vidUrl}\"></video>\n\n"
              . "[Télécharger la vidéo (.mp4)]({$vidUrl})\n\n"
              . "*Vidéo — {$modelLabel}{$suffix}*";

        $onChunk($html);

        return [
            'input_tokens'  => max(1, (int)ceil(mb_strlen($prompt) / 4)),
            'output_tokens' => 1,
        ];
    }
}
