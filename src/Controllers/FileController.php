<?php

namespace VanillIA\Controllers;

use Throwable;
use VanillIA\Core\Security;
use VanillIA\Services\FileProcessorService;

class FileController
{
    public function upload(): void
    {
        header('Content-Type: application/json');

        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Non authentifié.']);
            return;
        }

        if (!Security::validateCsrf($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            echo json_encode(['error' => 'Session expirée (CSRF invalide). Rechargez la page.']);
            return;
        }

        if (empty($_FILES['file'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Aucun fichier reçu.']);
            return;
        }

        try {
            $result = FileProcessorService::handleUpload((int)$_SESSION['user_id'], $_FILES['file']);
            echo json_encode(['success' => true, 'file' => $result]);
        } catch (Throwable $e) {
            http_response_code(422);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }

    public function serveMedia(array $params): void
    {
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo 'Non authentifié.';
            return;
        }

        $filename = basename((string)($params['filename'] ?? ''));
        if (!preg_match('/^[a-zA-Z0-9_.-]+\.(png|jpg|jpeg|webp|mp4)$/i', $filename)) {
            http_response_code(400);
            echo 'Fichier invalide.';
            return;
        }

        $root = dirname(__DIR__, 2);
        $path = $root . '/storage/generated/' . $filename;
        if (!is_file($path)) {
            // Rétrocompatibilité avec les médias créés avant la migration vers storage/generated
            $legacy = $root . '/public/generated/' . $filename;
            if (!is_file($legacy)) {
                http_response_code(404);
                echo 'Média introuvable.';
                return;
            }
            $path = $legacy;
        }

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png'         => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp'        => 'image/webp',
            'mp4'         => 'video/mp4',
            default       => 'application/octet-stream',
        };

        $size = filesize($path);
        header('Content-Type: ' . $mime);
        header('Cache-Control: private, max-age=86400');
        header('Accept-Ranges: bytes');

        // Support HTTP Range pour la lecture vidéo MP4 fluide sur mobile/Safari/Chrome
        if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d+)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
            $start = (int)$m[1];
            $end   = ($m[2] !== '') ? min((int)$m[2], $size - 1) : ($size - 1);
            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header("Content-Range: bytes */{$size}");
                return;
            }
            $length = $end - $start + 1;
            http_response_code(206);
            header("Content-Range: bytes {$start}-{$end}/{$size}");
            header("Content-Length: {$length}");
            $fp = fopen($path, 'rb');
            fseek($fp, $start);
            $remaining = $length;
            while ($remaining > 0 && !feof($fp)) {
                $chunk = fread($fp, min(65536, $remaining));
                echo $chunk;
                $remaining -= strlen($chunk);
            }
            fclose($fp);
            return;
        }

        header("Content-Length: {$size}");
        readfile($path);
    }
}
