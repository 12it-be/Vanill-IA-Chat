<?php

namespace VanillIA\Controllers;

use Throwable;
use VanillIA\Core\Database;
use VanillIA\Core\Env;
use VanillIA\Core\Security;
use VanillIA\Models\User;

class SystemController
{
    /**
     * Résout dynamiquement l'URL de base et la clé API du serveur GPU local
     * depuis les modèles local_image / local_video enregistrés en BDD (ou .env).
     */
    private function resolveLocalMediaServer(): ?array
    {
        $db = Database::getInstance();
        $stmt = $db->query("SELECT config_json FROM ai_models WHERE provider IN ('local_image', 'local_video') AND is_enabled = 1 ORDER BY id ASC LIMIT 5");
        $rows = $stmt->fetchAll();

        $rawBase = '';
        $apiKey  = '';
        foreach ($rows as $row) {
            if (!empty($row['config_json'])) {
                $dec = Security::decrypt($row['config_json']);
                $cfg = $dec ? (json_decode($dec, true) ?: []) : [];
                if ($rawBase === '' && !empty($cfg['base_url'])) {
                    $rawBase = trim((string)$cfg['base_url']);
                }
                if ($apiKey === '' && !empty($cfg['api_key'])) {
                    $apiKey = trim((string)$cfg['api_key']);
                }
            }
            if ($rawBase !== '') {
                break;
            }
        }

        if ($rawBase === '') {
            $rawBase = trim((string)Env::get('LOCAL_IMAGE_BASE_URL', ''));
        }
        if ($apiKey === '') {
            $apiKey = trim((string)Env::get('LOCAL_IMAGE_API_KEY', Env::get('LOCAL_LLM_API_KEY', '')));
        }

        if ($rawBase === '') {
            return null;
        }

        $candidates = array_values(array_filter(array_map('trim', explode(',', $rawBase))));
        $normalized = [];
        foreach ($candidates as $c) {
            $c = rtrim($c, '/');
            $c = preg_replace('#/v1(/(images|videos)/generations)?$#', '', $c);
            if ($c !== '') {
                $normalized[] = $c;
            }
        }

        if (empty($normalized)) {
            return null;
        }

        return [
            'bases'   => array_values(array_unique($normalized)),
            'api_key' => $apiKey,
        ];
    }

    public function gpuStatus(): void
    {
        header('Content-Type: application/json');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Non connecté']);
            return;
        }

        $user = User::findById((int)$_SESSION['user_id']);
        $canControl = ($user && ($user['role'] ?? '') === 'admin');

        $server = $this->resolveLocalMediaServer();
        if (!$server) {
            echo json_encode(['configured' => false, 'online' => false, 'can_control' => $canControl]);
            return;
        }

        $headers = ['Accept: application/json'];
        if ($server['api_key'] !== '') {
            $headers[] = 'Authorization: Bearer ' . $server['api_key'];
        }

        foreach ($server['bases'] as $base) {
            $ch = curl_init($base . '/v1/system/gpu');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT        => 4,
            ]);
            $raw  = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($raw !== false && $code === 200) {
                $data = json_decode($raw, true);
                if (is_array($data)) {
                    $data['configured']  = true;
                    $data['online']      = true;
                    $data['can_control'] = $canControl;
                    echo json_encode($data, JSON_UNESCAPED_UNICODE);
                    return;
                }
            }
        }

        echo json_encode([
            'configured'  => true,
            'online'      => false,
            'can_control' => $canControl,
        ]);
    }

    public function vramControl(): void
    {
        header('Content-Type: application/json');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Non connecté']);
            return;
        }
        if (!Security::validateCsrf()) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF invalide']);
            return;
        }

        $user = User::findById((int)$_SESSION['user_id']);
        if (!$user || ($user['role'] ?? '') !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Action réservée aux administrateurs.']);
            return;
        }

        $input  = json_decode(file_get_contents('php://input'), true) ?? [];
        $action = trim((string)($input['action'] ?? ''));
        if (!in_array($action, ['unload_all', 'preload_qwen4'], true)) {
            http_response_code(400);
            echo json_encode(['error' => 'Action invalide.']);
            return;
        }

        $server = $this->resolveLocalMediaServer();
        if (!$server) {
            http_response_code(404);
            echo json_encode(['error' => 'Aucun serveur GPU local configuré.']);
            return;
        }

        $headers = ['Content-Type: application/json'];
        if ($server['api_key'] !== '') {
            $headers[] = 'Authorization: Bearer ' . $server['api_key'];
        }

        foreach ($server['bases'] as $base) {
            $ch = curl_init($base . '/v1/system/vram');
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode(['action' => $action]),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT        => 20,
            ]);
            $raw  = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($raw !== false && $code >= 200 && $code < 500) {
                http_response_code($code);
                echo $raw;
                return;
            }
        }

        http_response_code(502);
        echo json_encode(['error' => 'Impossible de joindre le serveur GPU local.']);
    }
}
