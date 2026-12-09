<?php

namespace VanillIA\Controllers;

use Throwable;
use VanillIA\Core\Database;
use VanillIA\Core\Router;
use VanillIA\Core\Security;
use VanillIA\Models\User;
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

    public function listMedia(): void
    {
        header('Content-Type: application/json');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Non authentifié.']);
            return;
        }

        $userId = (int)$_SESSION['user_id'];
        $db     = Database::getInstance();
        $root   = dirname(__DIR__, 2);

        $stmt = $db->prepare("
            SELECT m.id, m.conversation_id, m.content, m.created_at, c.title AS conversation_title
            FROM messages m
            INNER JOIN conversations c ON c.id = m.conversation_id
            WHERE c.user_id = ? AND m.role = 'assistant'
              AND (m.content LIKE '%/api/media/%' OR m.content LIKE '%/generated/%')
            ORDER BY m.id DESC
            LIMIT 250
        ");
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll();

        $seen  = [];
        $items = [];
        foreach ($rows as $row) {
            if (preg_match_all('#/(?:api/media|generated)/((?:img|vid|zimg)_[a-zA-Z0-9_.-]+\.(?:png|jpg|jpeg|webp|mp4))#i', (string)$row['content'], $matches)) {
                foreach ($matches[1] as $rawFname) {
                    $fname = basename($rawFname);
                    if (isset($seen[$fname])) {
                        continue;
                    }
                    $path = $root . '/storage/generated/' . $fname;
                    if (!is_file($path)) {
                        $legacy = $root . '/public/generated/' . $fname;
                        if (!is_file($legacy)) {
                            continue;
                        }
                        $path = $legacy;
                    }
                    $seen[$fname] = true;
                    $ext  = strtolower(pathinfo($fname, PATHINFO_EXTENSION));
                    $type = ($ext === 'mp4') ? 'video' : 'image';

                    $items[] = [
                        'filename'           => $fname,
                        'url'                => Router::url('/api/media/' . $fname),
                        'type'               => $type,
                        'size'               => (int)filesize($path),
                        'created_at'         => $row['created_at'],
                        'conversation_id'    => $row['conversation_id'],
                        'conversation_title' => $row['conversation_title'] ?: 'Conversation',
                    ];
                    if (count($items) >= 150) {
                        break 2;
                    }
                }
            }
        }

        echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE);
    }

    public function deleteMedia(): void
    {
        header('Content-Type: application/json');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Non authentifié.']);
            return;
        }
        if (!Security::validateCsrf()) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF invalide.']);
            return;
        }

        $input    = json_decode(file_get_contents('php://input'), true) ?? [];
        $filename = basename((string)($input['filename'] ?? ''));
        if (!preg_match('/^(?:img|vid|zimg)_[a-zA-Z0-9_.-]+\.(png|jpg|jpeg|webp|mp4)$/i', $filename)) {
            http_response_code(400);
            echo json_encode(['error' => 'Nom de fichier invalide.']);
            return;
        }

        $userId = (int)$_SESSION['user_id'];
        $user   = User::findById($userId);
        $isAdmin = ($user && ($user['role'] ?? '') === 'admin');

        if (!$isAdmin) {
            $db = Database::getInstance();
            $chk = $db->prepare("
                SELECT m.id FROM messages m
                INNER JOIN conversations c ON c.id = m.conversation_id
                WHERE c.user_id = ? AND m.content LIKE ?
                LIMIT 1
            ");
            $chk->execute([$userId, '%' . $filename . '%']);
            if (!$chk->fetch()) {
                http_response_code(403);
                echo json_encode(['error' => 'Accès refusé.']);
                return;
            }
        }

        $root = dirname(__DIR__, 2);
        $deleted = false;
        foreach ([$root . '/storage/generated/' . $filename, $root . '/public/generated/' . $filename] as $p) {
            if (is_file($p) && @unlink($p)) {
                $deleted = true;
            }
        }

        echo json_encode(['success' => true, 'deleted' => $deleted]);
    }

    public function reattachMedia(): void
    {
        header('Content-Type: application/json');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Non authentifié.']);
            return;
        }
        if (!Security::validateCsrf()) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF invalide.']);
            return;
        }

        $input    = json_decode(file_get_contents('php://input'), true) ?? [];
        $filename = basename((string)($input['filename'] ?? ''));
        if (!preg_match('/^(?:img|zimg)_[a-zA-Z0-9_.-]+\.(png|jpg|jpeg|webp)$/i', $filename)) {
            http_response_code(400);
            echo json_encode(['error' => 'Seules les images générées peuvent être enchaînées.']);
            return;
        }

        $userId = (int)$_SESSION['user_id'];
        $user   = User::findById($userId);
        $isAdmin = ($user && ($user['role'] ?? '') === 'admin');

        $db = Database::getInstance();
        if (!$isAdmin) {
            $chk = $db->prepare("
                SELECT m.id FROM messages m
                INNER JOIN conversations c ON c.id = m.conversation_id
                WHERE c.user_id = ? AND m.content LIKE ?
                LIMIT 1
            ");
            $chk->execute([$userId, '%' . $filename . '%']);
            if (!$chk->fetch()) {
                http_response_code(403);
                echo json_encode(['error' => 'Accès refusé.']);
                return;
            }
        }

        $root = dirname(__DIR__, 2);
        $srcPath = $root . '/storage/generated/' . $filename;
        if (!is_file($srcPath)) {
            $srcPath = $root . '/public/generated/' . $filename;
        }
        if (!is_file($srcPath)) {
            http_response_code(404);
            echo json_encode(['error' => 'Image introuvable.']);
            return;
        }

        $ext  = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp'        => 'image/webp',
            default       => 'image/png',
        };

        $uuid    = User::generateUuid();
        $userDir = $root . '/storage/uploads/' . $userId;
        if (!is_dir($userDir) && !@mkdir($userDir, 0750, true)) {
            http_response_code(500);
            echo json_encode(['error' => 'Impossible de créer le dossier d\'upload.']);
            return;
        }

        $destPath = $userDir . '/' . $uuid . '.' . $ext;
        if (!@copy($srcPath, $destPath)) {
            http_response_code(500);
            echo json_encode(['error' => 'Impossible de copier l\'image en pièce jointe.']);
            return;
        }

        $fileSize = (int)filesize($destPath);
        $stmt = $db->prepare("INSERT INTO attachments (id, user_id, original_name, storage_path, mime_type, file_size, extracted_text) VALUES (?, ?, ?, ?, ?, ?, NULL)");
        $stmt->execute([$uuid, $userId, $filename, $destPath, $mime, $fileSize]);

        echo json_encode([
            'success' => true,
            'file'    => [
                'id'            => $uuid,
                'original_name' => $filename,
                'mime_type'     => $mime,
                'file_size'     => $fileSize,
            ],
        ]);
    }
}
