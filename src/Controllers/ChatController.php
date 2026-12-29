<?php

namespace VanillIA\Controllers;

use PDO;
use Throwable;
use VanillIA\Core\Database;
use VanillIA\Core\I18n;
use VanillIA\Core\Migrator;
use VanillIA\Core\Security;
use VanillIA\Models\User;
use VanillIA\Providers\AnthropicProvider;
use VanillIA\Providers\LLMProviderInterface;
use VanillIA\Providers\LocalImageProvider;
use VanillIA\Providers\LocalVideoProvider;
use VanillIA\Providers\OpenAIProvider;
use VanillIA\Providers\VertexAnthropicProvider;
use VanillIA\Providers\VertexGeminiProvider;
use VanillIA\Providers\VertexMistralProvider;
use VanillIA\Services\FileProcessorService;
use VanillIA\Services\MemoryService;
use VanillIA\Services\WebSearchService;

class ChatController
{
    private static bool $schemaChecked = false;

    private function ensurePinnedColumn(PDO $db): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;
        Migrator::ensureSchema($db);
    }

    public function index(): void
    {
        if (empty($_SESSION['user_id'])) {
            header('Location: ' . \VanillIA\Core\Router::url('/login'));
            exit;
        }

        $db = Database::getInstance();
        $this->ensurePinnedColumn($db);

        $user = User::findById((int)$_SESSION['user_id']);
        if (!$user || (int)$user['is_active'] !== 1) {
            session_destroy();
            header('Location: ' . \VanillIA\Core\Router::url('/login'));
            exit;
        }

        $lang = I18n::init($user['preferred_lang'] ?? null);
        $theme = I18n::getTheme($user['preferred_theme'] ?? null);

        Migrator::ensureSchema($db);
        if ($user['role'] === 'admin') {
            $models = $db->query("SELECT id, provider, model_identifier, display_name, min_role, is_default, cost_input_per_1m, cost_output_per_1m FROM ai_models WHERE is_enabled = 1 ORDER BY sort_order ASC, is_default DESC, id ASC")->fetchAll();
        } else {
            $models = $db->query("SELECT id, provider, model_identifier, display_name, min_role, is_default, cost_input_per_1m, cost_output_per_1m FROM ai_models WHERE is_enabled = 1 AND min_role = 'user' ORDER BY sort_order ASC, is_default DESC, id ASC")->fetchAll();
        }

        $stmtConv = $db->prepare("
            SELECT c.id, c.title, c.model_id, c.system_prompt, c.is_pinned, c.folder, c.created_at, c.updated_at,
                   COALESCE((SELECT SUM(m.credits_deducted) FROM messages m WHERE m.conversation_id = c.id), 0) AS total_credits
            FROM conversations c
            WHERE c.user_id = ? AND c.is_archived = 0
            ORDER BY c.is_pinned DESC, c.updated_at DESC
            LIMIT 80
        ");
        $stmtConv->execute([$user['id']]);
        $conversations = $stmtConv->fetchAll();

        $hasLocalGpuModel = false;
        foreach ($models as $m) {
            if (in_array($m['provider'] ?? '', ['local_image', 'local_video', 'local'], true)) {
                $hasLocalGpuModel = true;
                break;
            }
        }

        $chatCfg = $db->query("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('gdpr_notice_text', 'ui_show_model_pricing')")->fetchAll(\PDO::FETCH_KEY_PAIR) ?: [];
        $gdprNotice = trim((string)($chatCfg['gdpr_notice_text'] ?? ''));
        $showModelPricing = ($chatCfg['ui_show_model_pricing'] ?? '1') === '1';

        $csrfToken = Security::generateCsrf();
        require __DIR__ . '/../Views/chat.php';
    }

    public function myUsage(): void
    {
        header('Content-Type: application/json');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Non connecté']);
            return;
        }

        $user = User::findById((int)$_SESSION['user_id']);
        if (!$user) {
            http_response_code(404);
            echo json_encode(['error' => 'Utilisateur introuvable']);
            return;
        }

        $db = Database::getInstance();

        $lastRefillTs = !empty($user['last_refill_at']) ? strtotime($user['last_refill_at']) : time();
        $nextRefillTs = $lastRefillTs + (30 * 86400);
        $daysRemaining = max(0, (int)ceil(($nextRefillTs - time()) / 86400));

        // Consommation par jour sur les 30 derniers jours
        $stmtDaily = $db->prepare("
            SELECT 
                DATE(created_at) as usage_date,
                COUNT(*) as requests_count,
                COALESCE(SUM(tokens_input), 0) as tokens_in,
                COALESCE(SUM(tokens_output), 0) as tokens_out,
                COALESCE(SUM(tokens_input + tokens_output), 0) as tokens_total,
                ROUND(COALESCE(SUM(client_credits_billed), 0) / 1000000, 4) as cost_eur
            FROM usage_logs
            WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DATE(created_at)
            ORDER BY usage_date DESC
        ");
        $stmtDaily->execute([$user['id']]);
        $daily = $stmtDaily->fetchAll();

        // Répartition par modèle sur les 30 derniers jours
        $stmtModels = $db->prepare("
            SELECT 
                COALESCE(m.display_name, 'Modèle supprimé') as model_name,
                COUNT(*) as requests_count,
                COALESCE(SUM(l.tokens_input + l.tokens_output), 0) as tokens_total,
                ROUND(COALESCE(SUM(l.client_credits_billed), 0) / 1000000, 4) as cost_eur
            FROM usage_logs l
            LEFT JOIN ai_models m ON l.model_id = m.id
            WHERE l.user_id = ? AND l.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY l.model_id, m.display_name
            ORDER BY cost_eur DESC
        ");
        $stmtModels->execute([$user['id']]);
        $byModel = $stmtModels->fetchAll();

        echo json_encode([
            'user' => [
                'display_name'          => $user['display_name'],
                'credits_balance'       => (int)$user['credits_balance'],
                'credits_monthly_limit' => (int)$user['credits_monthly_limit'],
                'balance_eur'           => round((int)$user['credits_balance'] / 1000000, 4),
                'limit_eur'             => round((int)$user['credits_monthly_limit'] / 1000000, 2),
                'auto_refill'           => (int)$user['auto_refill'] === 1,
                'last_refill_at'        => date('d/m/Y à H:i', $lastRefillTs),
                'next_refill_at'        => (int)$user['auto_refill'] === 1 ? date('d/m/Y à H:i', $nextRefillTs) : null,
                'days_until_reset'      => (int)$user['auto_refill'] === 1 ? $daysRemaining : null,
            ],
            'daily'    => $daily,
            'by_model' => $byModel
        ]);
    }

    public function listConversations(): void
    {
        header('Content-Type: application/json');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Non connecté']);
            return;
        }

        $db = Database::getInstance();
        $this->ensurePinnedColumn($db);

        $stmt = $db->prepare("SELECT id, title, model_id, system_prompt, is_pinned, folder, updated_at FROM conversations WHERE user_id = ? AND is_archived = 0 ORDER BY is_pinned DESC, updated_at DESC LIMIT 80");
        $stmt->execute([(int)$_SESSION['user_id']]);
        echo json_encode(['conversations' => $stmt->fetchAll()]);
    }

    public function searchConversations(): void
    {
        header('Content-Type: application/json');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Non connecté']);
            return;
        }

        $q = trim((string)($_GET['q'] ?? ''));
        $userId = (int)$_SESSION['user_id'];
        $db = Database::getInstance();
        $this->ensurePinnedColumn($db);

        if ($q === '') {
            echo json_encode(['results' => []]);
            return;
        }

        $like = '%' . $q . '%';
        $stmt = $db->prepare("
            SELECT c.id, c.title, c.is_pinned, c.folder, c.updated_at,
                   (SELECT m.content FROM messages m WHERE m.conversation_id = c.id AND m.content LIKE ? ORDER BY m.id DESC LIMIT 1) AS match_snippet
            FROM conversations c
            WHERE c.user_id = ? AND c.is_archived = 0
              AND (
                  c.title LIKE ?
                  OR EXISTS (SELECT 1 FROM messages m2 WHERE m2.conversation_id = c.id AND m2.content LIKE ?)
              )
            ORDER BY c.is_pinned DESC, c.updated_at DESC
            LIMIT 30
        ");
        $stmt->execute([$like, $userId, $like, $like]);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            if (!empty($r['match_snippet'])) {
                $plain = trim(preg_replace('/\s+/', ' ', strip_tags((string)$r['match_snippet'])));
                $pos = mb_stripos($plain, $q);
                if ($pos !== false) {
                    $start = max(0, $pos - 30);
                    $r['match_snippet'] = ($start > 0 ? '…' : '') . mb_substr($plain, $start, 110) . (mb_strlen($plain) > $start + 110 ? '…' : '');
                } else {
                    $r['match_snippet'] = mb_substr($plain, 0, 110);
                }
            }
        }
        unset($r);

        echo json_encode(['results' => $rows], JSON_UNESCAPED_UNICODE);
    }

    public function updateConversationFolder(array $params): void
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

        $convId = (string)($params['id'] ?? '');
        $input  = json_decode(file_get_contents('php://input'), true) ?? [];
        $folder = mb_substr(trim(preg_replace('/\s+/', ' ', (string)($input['folder'] ?? ''))), 0, 40);

        $db = Database::getInstance();
        $this->ensurePinnedColumn($db);

        $stmt = $db->prepare("UPDATE conversations SET folder = ?, updated_at = updated_at WHERE id = ? AND user_id = ?");
        $stmt->execute([$folder !== '' ? $folder : null, $convId, (int)$_SESSION['user_id']]);

        echo json_encode(['success' => true, 'folder' => $folder !== '' ? $folder : null]);
    }

    public function getConversation(array $params): void
    {
        header('Content-Type: application/json');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Non connecté']);
            return;
        }

        $convId = $params['id'] ?? '';
        $userId = (int)$_SESSION['user_id'];
        $db = Database::getInstance();

        $stmt = $db->prepare("SELECT * FROM conversations WHERE id = ? AND user_id = ? LIMIT 1");
        $stmt->execute([$convId, $userId]);
        $conv = $stmt->fetch();

        if (!$conv) {
            http_response_code(404);
            echo json_encode(['error' => 'Conversation introuvable']);
            return;
        }

        Migrator::ensureSchema($db);
        $msgStmt = $db->prepare("SELECT id, role, content, tokens_input, tokens_output, credits_deducted, response_time_ms, created_at FROM messages WHERE conversation_id = ? ORDER BY id ASC");
        $msgStmt->execute([$convId]);
        $messages = $msgStmt->fetchAll();

        // Charger les pièces jointes associées à chaque message
        if (!empty($messages)) {
            $msgIds = array_map(static fn($m) => (int)$m['id'], $messages);
            $placeholders = implode(',', array_fill(0, count($msgIds), '?'));
            $attStmt = $db->prepare("SELECT id, message_id, original_name, mime_type, file_size FROM attachments WHERE user_id = ? AND message_id IN ({$placeholders})");
            $attStmt->execute(array_merge([$userId], $msgIds));
            $attByMsg = [];
            foreach ($attStmt->fetchAll() as $att) {
                $attByMsg[(int)$att['message_id']][] = $att;
            }
            foreach ($messages as &$msg) {
                $msg['attachments'] = $attByMsg[(int)$msg['id']] ?? [];
            }
            unset($msg);
        }

        echo json_encode([
            'conversation' => $conv,
            'messages'     => $messages
        ]);
    }

    public function updateConversationPrompt(array $params): void
    {
        header('Content-Type: application/json');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            return;
        }
        if (!Security::validateCsrf()) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF invalide']);
            return;
        }

        $convId = $params['id'] ?? '';
        $input  = json_decode(file_get_contents('php://input'), true) ?? [];
        $prompt = trim($input['system_prompt'] ?? '');

        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE conversations SET system_prompt = ?, updated_at = updated_at WHERE id = ? AND user_id = ?");
        $stmt->execute([$prompt ?: null, $convId, (int)$_SESSION['user_id']]);

        echo json_encode(['success' => true]);
    }

    public function renameConversation(array $params): void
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

        $convId = $params['id'] ?? '';
        $input  = json_decode(file_get_contents('php://input'), true) ?? [];
        $title  = mb_substr(trim( preg_replace('/\s+/', ' ', (string)($input['title'] ?? '')) ), 0, 120);

        if ($title === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Le titre ne peut pas être vide.']);
            return;
        }

        $db = Database::getInstance();
        $stmt = $db->prepare("UPDATE conversations SET title = ?, updated_at = updated_at WHERE id = ? AND user_id = ?");
        $stmt->execute([$title, $convId, (int)$_SESSION['user_id']]);

        echo json_encode(['success' => true, 'title' => $title]);
    }

    public function autoRenameConversation(array $params): void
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
        if (!$user || (int)$user['is_active'] !== 1) {
            http_response_code(403);
            echo json_encode(['error' => 'Compte inactif']);
            return;
        }
        if (($user['role'] ?? '') !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Action réservée aux administrateurs.']);
            return;
        }

        $convId = (string)($params['id'] ?? '');
        $userId = (int)$user['id'];

        $db = Database::getInstance();
        $this->ensurePinnedColumn($db);

        $stmtConv = $db->prepare("SELECT id, title, context_summary FROM conversations WHERE id = ? AND user_id = ? LIMIT 1");
        $stmtConv->execute([$convId, $userId]);
        $conv = $stmtConv->fetch();
        if (!$conv) {
            http_response_code(404);
            echo json_encode(['error' => 'Conversation introuvable']);
            return;
        }

        $msgStmt = $db->prepare("SELECT role, content FROM messages WHERE conversation_id = ? ORDER BY id ASC");
        $msgStmt->execute([$convId]);
        $msgs = $msgStmt->fetchAll();

        if (empty($msgs)) {
            http_response_code(422);
            echo json_encode(['error' => 'Aucun message dans cette conversation.']);
            return;
        }

        $transcript = '';
        $summary = trim((string)($conv['context_summary'] ?? ''));
        if ($summary !== '') {
            $transcript .= "=== RÉSUMÉ ===\n" . mb_substr($summary, 0, 3000) . "\n\n";
        }
        $perMsgCap = count($msgs) > 20 ? 350 : 700;
        foreach ($msgs as $m) {
            $c = trim((string)($m['content'] ?? ''));
            if ($c === '') {
                continue;
            }
            if (mb_strlen($c) > $perMsgCap) {
                $c = mb_substr($c, 0, $perMsgCap) . '…';
            }
            $transcript .= strtoupper((string)$m['role']) . ': ' . $c . "\n";
        }
        $transcript = mb_substr($transcript, 0, 24000);

        $model = $db->query("SELECT * FROM ai_models WHERE is_enabled = 1 AND provider NOT IN ('local_image', 'local_video') ORDER BY is_default DESC, id ASC LIMIT 1")->fetch();
        if (!$model) {
            http_response_code(422);
            echo json_encode(['error' => 'Aucun modèle texte par défaut actif disponible.']);
            return;
        }

        try {
            @set_time_limit(90);
            $provider = $this->instantiateProvider($model);
            $rawTitle = '';
            $provider->streamChat(
                [['role' => 'user', 'content' => $transcript]],
                [],
                [
                    'system_prompt' => "Tu génères un titre court et informatif pour une conversation à partir de l'ensemble des sujets abordés. Règles strictes : 1 seule ligne, maximum 85 caractères, dans la langue principale de la conversation, sans guillemets, sans markdown, sans préfixe (pas de 'Titre :'), sans point final. Synthétise les différents thèmes si la discussion en couvre plusieurs (ex: 'Config Docker, fix auth SSO & export CSV'). Réponds UNIQUEMENT par le titre.",
                    'max_tokens'    => 1024,
                ],
                static function (string $delta) use (&$rawTitle) {
                    $rawTitle .= $delta;
                }
            );

            $cleanTitle = preg_replace('/<think>.*?<\/think>/si', '', $rawTitle);
            $cleanTitle = preg_replace('/<think>.*$/si', '', (string)$cleanTitle);
            $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string)$cleanTitle)), static fn($l) => $l !== ''));
            $cleanTitle = $lines[0] ?? '';
            $cleanTitle = preg_replace('/^(titre|title)\s*[:\-]\s*/iu', '', $cleanTitle);
            $cleanTitle = trim($cleanTitle, " \t\n\r\0\x0B\"'«»`*#");
            $cleanTitle = preg_replace('/\s+/', ' ', $cleanTitle);
            $cleanTitle = mb_substr(trim($cleanTitle), 0, 120);

            if ($cleanTitle === '') {
                throw new \RuntimeException('Le modèle n\'a pas renvoyé de titre exploitable.');
            }

            $db = Database::reconnect();
            $upd = $db->prepare("UPDATE conversations SET title = ?, updated_at = updated_at WHERE id = ? AND user_id = ?");
            $upd->execute([$cleanTitle, $convId, $userId]);

            echo json_encode([
                'success'    => true,
                'title'      => $cleanTitle,
                'model_name' => $model['display_name'] ?? '',
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Erreur lors du renommage IA : ' . $e->getMessage()]);
        }
    }

    public function togglePinConversation(array $params): void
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

        $convId = $params['id'] ?? '';
        $userId = (int)$_SESSION['user_id'];
        $db = Database::getInstance();
        $this->ensurePinnedColumn($db);

        $stmt = $db->prepare("SELECT is_pinned FROM conversations WHERE id = ? AND user_id = ? LIMIT 1");
        $stmt->execute([$convId, $userId]);
        $conv = $stmt->fetch();

        if (!$conv) {
            http_response_code(404);
            echo json_encode(['error' => 'Conversation introuvable']);
            return;
        }

        $newPin = ((int)$conv['is_pinned'] === 1) ? 0 : 1;
        $upd = $db->prepare("UPDATE conversations SET is_pinned = ?, updated_at = updated_at WHERE id = ? AND user_id = ?");
        $upd->execute([$newPin, $convId, $userId]);

        echo json_encode(['success' => true, 'is_pinned' => $newPin]);
    }

    public function exportConversation(array $params): void
    {
        if (empty($_SESSION['user_id'])) {
            header('Location: ' . \VanillIA\Core\Router::url('/login'));
            exit;
        }

        $convId = $params['id'] ?? '';
        $userId = (int)$_SESSION['user_id'];
        $db = Database::getInstance();

        $stmt = $db->prepare("SELECT * FROM conversations WHERE id = ? AND user_id = ? LIMIT 1");
        $stmt->execute([$convId, $userId]);
        $conv = $stmt->fetch();

        if (!$conv) {
            http_response_code(404);
            die('Conversation introuvable.');
        }

        $msgStmt = $db->prepare("SELECT role, content, created_at, credits_deducted FROM messages WHERE conversation_id = ? ORDER BY id ASC");
        $msgStmt->execute([$convId]);
        $messages = $msgStmt->fetchAll();

        I18n::init();
        $md = "# " . $conv['title'] . "\n";
        $md .= "*" . I18n::t('export_subtitle', ['date' => date('d/m/Y H:i')]) . "*\n\n---\n\n";

        foreach ($messages as $m) {
            $author = ($m['role'] === 'user') ? I18n::t('export_user') : I18n::t('export_assistant');
            $md .= "### " . $author . " *(" . $m['created_at'] . ")*\n\n";
            $md .= $m['content'] . "\n\n---\n\n";
        }

        $safeTitle = preg_replace('/[^a-zA-Z0-9_-]/', '_', strtolower($conv['title'])) ?: 'conversation';
        header('Content-Type: text/markdown; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $safeTitle . '.md"');
        echo $md;
        exit;
    }

    public function deleteConversation(array $params): void
    {
        header('Content-Type: application/json');
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            return;
        }
        if (!Security::validateCsrf()) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF invalide']);
            return;
        }

        $convId = (string)($params['id'] ?? '');
        $userId = (int)$_SESSION['user_id'];
        $db = Database::getInstance();

        // Nettoyage des fichiers uploadés liés à cette conversation
        $attStmt = $db->prepare("SELECT a.storage_path FROM attachments a INNER JOIN messages m ON a.message_id = m.id WHERE m.conversation_id = ? AND a.user_id = ?");
        $attStmt->execute([$convId, $userId]);
        foreach ($attStmt->fetchAll() as $row) {
            if (!empty($row['storage_path']) && is_file($row['storage_path'])) {
                @unlink($row['storage_path']);
            }
        }

        // Nettoyage des médias générés (images/vidéos) référencés dans cette conversation
        $root = dirname(__DIR__, 2);
        $msgStmt = $db->prepare("SELECT content FROM messages WHERE conversation_id = ? AND role = 'assistant'");
        $msgStmt->execute([$convId]);
        foreach ($msgStmt->fetchAll() as $row) {
            if (preg_match_all('#/(?:api/media|generated)/((?:img|vid|zimg)_[a-zA-Z0-9_.-]+\.(?:png|jpg|jpeg|webp|mp4))#i', (string)$row['content'], $matches)) {
                foreach ($matches[1] as $fname) {
                    $safe = basename($fname);
                    foreach ([$root . '/storage/generated/' . $safe, $root . '/public/generated/' . $safe] as $p) {
                        if (is_file($p)) {
                            @unlink($p);
                        }
                    }
                }
            }
        }

        $stmt = $db->prepare("DELETE FROM conversations WHERE id = ? AND user_id = ?");
        $stmt->execute([$convId, $userId]);
        echo json_encode(['success' => true]);
    }

    public function stream(): void
    {
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Non authentifié']);
            return;
        }

        if (!Security::validateCsrf()) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Session expirée (CSRF invalide). Rechargez la page.']);
            return;
        }

        $userId = (int)$_SESSION['user_id'];
        session_write_close();

        $user = User::findById($userId);
        if (!$user || (int)$user['is_active'] !== 1) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Compte inactif ou introuvable.']);
            return;
        }

        $input          = json_decode(file_get_contents('php://input'), true) ?? [];
        $prompt         = trim($input['prompt'] ?? '');
        $conversationId = trim($input['conversation_id'] ?? '');
        $modelId        = (int)($input['model_id'] ?? $user['default_model_id'] ?? 1);
        $customPrompt   = trim($input['system_prompt'] ?? '');
        $attachmentIds  = is_array($input['attachments'] ?? null) ? $input['attachments'] : [];
        $webSearch      = !empty($input['web_search']);
        $mediaOptions   = is_array($input['media_options'] ?? null) ? $input['media_options'] : [];

        if ($prompt === '' && empty($attachmentIds)) {
            http_response_code(400);
            echo json_encode(['error' => 'Message vide.']);
            return;
        }

        $db = Database::getInstance();
        $this->ensurePinnedColumn($db);

        $stmtModel = $db->prepare("SELECT * FROM ai_models WHERE id = ? AND is_enabled = 1 LIMIT 1");
        $stmtModel->execute([$modelId]);
        $model = $stmtModel->fetch();

        if (!$model || ($model['min_role'] === 'admin' && $user['role'] !== 'admin')) {
            $model = $db->query("SELECT * FROM ai_models WHERE is_enabled = 1 AND min_role = 'user' ORDER BY is_default DESC LIMIT 1")->fetch();
        }

        // Les modèles locaux gratuits (coût 0 €) restent accessibles même si le quota payant est à 0
        $isPaidModel = ((int)($model['cost_input_per_1m'] ?? 0) > 0 || (int)($model['cost_output_per_1m'] ?? 0) > 0);
        if ($isPaidModel && (int)$user['credits_balance'] <= 0) {
            http_response_code(402);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Votre quota de crédits IA est épuisé pour ce mois. Contactez votre administrateur.']);
            return;
        }

        $isNewConv = false;
        $existingSummary = '';
        $summaryUptoId = 0;
        if (empty($conversationId)) {
            $isNewConv = true;
            $conversationId = User::generateUuid();
            $title = mb_substr(preg_replace('/\s+/', ' ', $prompt), 0, 55) ?: 'Analyse de document';
            $insConv = $db->prepare("INSERT INTO conversations (id, user_id, title, model_id, system_prompt, is_pinned) VALUES (?, ?, ?, ?, ?, 0)");
            $insConv->execute([$conversationId, $userId, $title, $model['id'], $customPrompt ?: null]);
        } else {
            $chkConv = $db->prepare("SELECT id, system_prompt, context_summary, summary_upto_msg_id FROM conversations WHERE id = ? AND user_id = ?");
            $chkConv->execute([$conversationId, $userId]);
            $existingConv = $chkConv->fetch();
            if (!$existingConv) {
                http_response_code(403);
                return;
            }
            if ($customPrompt === '' && !empty($existingConv['system_prompt'])) {
                $customPrompt = $existingConv['system_prompt'];
            }
            $existingSummary = trim((string)($existingConv['context_summary'] ?? ''));
            $summaryUptoId   = (int)($existingConv['summary_upto_msg_id'] ?? 0);
            // Mettre à jour immédiatement updated_at pour remonter la conversation
            $db->prepare("UPDATE conversations SET updated_at = NOW() WHERE id = ?")->execute([$conversationId]);
        }

        $userMsgCreatedAt = date('Y-m-d H:i:s');
        $insMsg = $db->prepare("INSERT INTO messages (conversation_id, role, content, model_id, created_at) VALUES (?, 'user', ?, ?, ?)");
        $insMsg->execute([$conversationId, $prompt, $model['id'], $userMsgCreatedAt]);
        $userMessageId = (int)$db->lastInsertId();

        $effectiveAttachmentIds = [];
        if (!empty($attachmentIds)) {
            $selAtt = $db->prepare("SELECT * FROM attachments WHERE id = ? AND user_id = ? LIMIT 1");
            $updAtt = $db->prepare("UPDATE attachments SET message_id = ? WHERE id = ? AND user_id = ?");
            $insAtt = $db->prepare("INSERT INTO attachments (id, user_id, message_id, original_name, storage_path, mime_type, file_size, extracted_text) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($attachmentIds as $attId) {
                $selAtt->execute([$attId, $userId]);
                $attRow = $selAtt->fetch();
                if (!$attRow) {
                    continue;
                }
                if (empty($attRow['message_id'])) {
                    $updAtt->execute([$userMessageId, $attId, $userId]);
                    $effectiveAttachmentIds[] = $attId;
                } else {
                    // Pièce jointe réutilisée / régénérée : on clone la référence BDD sans dupliquer le fichier
                    $cloneId = User::generateUuid();
                    $insAtt->execute([
                        $cloneId,
                        $userId,
                        $userMessageId,
                        $attRow['original_name'],
                        $attRow['storage_path'],
                        $attRow['mime_type'],
                        (int)$attRow['file_size'],
                        $attRow['extracted_text'],
                    ]);
                    $effectiveAttachmentIds[] = $cloneId;
                }
            }
        }

        if ($summaryUptoId > 0) {
            $histStmt = $db->prepare("SELECT role, content FROM (SELECT id, role, content FROM messages WHERE conversation_id = ? AND id > ? ORDER BY id DESC LIMIT 20) sub ORDER BY id ASC");
            $histStmt->execute([$conversationId, $summaryUptoId]);
        } else {
            $histStmt = $db->prepare("SELECT role, content FROM (SELECT id, role, content FROM messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 20) sub ORDER BY id ASC");
            $histStmt->execute([$conversationId]);
        }
        $history = $this->condenseHistoryMessages($histStmt->fetchAll());

        $preparedAttachments = FileProcessorService::prepareAttachmentsForLLM($userId, $effectiveAttachmentIds);
        $systemPrompt = MemoryService::buildSystemPrompt($userId, (bool)$user['auto_memory_enabled'], $customPrompt, $prompt);
        if ($existingSummary !== '') {
            $systemPrompt .= "\n\n=== RÉSUMÉ COMPRESSÉ DES ÉCHANGES PRÉCÉDENTS ===\n" . $existingSummary . "\n=== FIN DU RÉSUMÉ ===";
        }

        @set_time_limit(0);
        @ini_set('max_execution_time', '0');
        @ini_set('output_buffering', 'off');
        @ini_set('zlib.output_compression', '0');
        @ini_set('implicit_flush', '1');
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        ob_implicit_flush(true);
        // Pour les générations GPU locales (images/vidéos), continuer jusqu'à la sauvegarde BDD même si le téléphone passe en veille
        $keepAliveOnDisconnect = in_array($model['provider'], ['local_image', 'local_video'], true);
        ignore_user_abort($keepAliveOnDisconnect);

        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache, no-transform');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');
        // Padding initial 2 Ko pour forcer le flush immédiat des buffers proxy/Apache/Nginx
        echo ":" . str_repeat(" ", 2048) . "\n\n";
        flush();

        $this->sendSseEvent('meta', [
            'conversation_id' => $conversationId,
            'is_new'          => $isNewConv,
            'title'           => $isNewConv ? ($title ?? 'Nouvelle conversation') : null,
            'model_name'      => $model['display_name'],
            'user_created_at' => $userMsgCreatedAt,
            'updated_at'      => $userMsgCreatedAt
        ]);

        $fullAiText = '';

        try {
            if ($webSearch && $prompt !== '' && !in_array($model['provider'], ['local_image', 'local_video'], true)) {
                $this->sendSseEvent('status', ['message' => '🛡️ Anonymisation RGPD & recherche web en direct…']);
                $searchKeys = [];
                try {
                    $skStmt = $db->query("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('byok_key_tavily', 'byok_key_brave')");
                    foreach ($skStmt->fetchAll(\PDO::FETCH_KEY_PAIR) ?: [] as $sk => $sv) {
                        $dec = Security::decrypt((string)$sv);
                        if (is_string($dec) && trim($dec) !== '') {
                            $searchKeys[str_replace('byok_key_', '', $sk)] = trim($dec);
                        }
                    }
                } catch (\Throwable $e) {}
                $providerForRewrite = null;
                if (($model['provider'] ?? '') !== 'local') {
                    try { $providerForRewrite = $this->instantiateProvider($model); } catch (\Throwable $e) {}
                }
                $searchQuery = WebSearchService::prepareAnonymizedQuery($prompt, $history, $model, $providerForRewrite);
                $webMeta = WebSearchService::searchWithMeta($searchQuery, 6, $searchKeys);
                $webResults = $webMeta['results'];
                $this->sendSseEvent('web_search', [
                    'ok'       => !empty($webResults),
                    'count'    => count($webResults),
                    'provider' => $webMeta['provider'],
                    'has_api'  => $webMeta['has_api'],
                    'query'    => $searchQuery,
                ]);
                if (!empty($webResults)) {
                    $systemPrompt .= "\n\n" . WebSearchService::buildPromptInjection($searchQuery, $webResults, (string)($webMeta['answer'] ?? ''));
                    $this->sendSseEvent('status', ['message' => '🌐 ' . count($webResults) . ' sources trouvées (' . $webMeta['provider'] . '), rédaction en cours…']);
                } else {
                    $this->sendSseEvent('status', ['message' => '🌐 Aucun résultat web exploitable, réponse directe…']);
                }
            } else {
                $initStatus = match ($model['provider']) {
                    'local_image' => 'Connexion au serveur d\'images local…',
                    'local_video' => 'Connexion au serveur vidéo local…',
                    'local'       => 'Connexion au modèle local…',
                    default       => 'Connexion au modèle IA…',
                };
                $this->sendSseEvent('status', ['message' => $initStatus]);
            }

            $provider = $this->instantiateProvider($model);

            $defaultMinOut = in_array($model['provider'] ?? '', ['vertex_gemini', 'google_ai'], true) ? 32768 : 16384;
            $effectiveMaxTokens = max((int)($model['max_output_tokens'] ?? 0), $defaultMinOut);

            $streamStartedAt = microtime(true);
            $usage = $provider->streamChat(
                $history,
                $preparedAttachments,
                [
                    'system_prompt' => $systemPrompt,
                    'max_tokens'    => $effectiveMaxTokens,
                    'media_options' => $mediaOptions,
                    'on_status'     => function (string $msg) {
                        $this->sendSseEvent('status', ['message' => $msg]);
                    },
                ],
                function (string $delta) use (&$fullAiText) {
                    $fullAiText .= $delta;
                    $this->sendSseEvent('delta', ['text' => $delta]);
                }
            );

            $db = Database::reconnect();
            $newMemories = MemoryService::extractAndSaveAutoMemories($userId, $fullAiText);
            if (!empty($newMemories)) {
                $this->sendSseEvent('memory_saved', ['facts' => $newMemories]);
            }

            $inTokens  = $usage['input_tokens'] > 0 ? $usage['input_tokens'] : max(1, (int)ceil((mb_strlen($prompt) + mb_strlen($systemPrompt)) / 3.6));
            $outTokens = $usage['output_tokens'] > 0 ? $usage['output_tokens'] : max(1, (int)ceil(mb_strlen($fullAiText) / 3.6));

            $costIn  = (int)round(($inTokens / 1000000) * (int)$model['cost_input_per_1m']);
            $costOut = (int)round(($outTokens / 1000000) * (int)$model['cost_output_per_1m']);
            $isFreeModel = ((int)$model['cost_input_per_1m'] === 0 && (int)$model['cost_output_per_1m'] === 0);
            $totalCreditsBilled = $isFreeModel ? 0 : max(1, $costIn + $costOut);

            $responseTimeMs = max(1, (int)round((microtime(true) - $streamStartedAt) * 1000));
            $aiMsgCreatedAt = date('Y-m-d H:i:s');
            Migrator::ensureSchema($db);
            $insAi = $db->prepare("INSERT INTO messages (conversation_id, role, content, model_id, tokens_input, tokens_output, credits_deducted, response_time_ms, created_at) VALUES (?, 'assistant', ?, ?, ?, ?, ?, ?, ?)");
            $insAi->execute([$conversationId, $fullAiText, $model['id'], $inTokens, $outTokens, $totalCreditsBilled, $responseTimeMs, $aiMsgCreatedAt]);

            $db->prepare("UPDATE conversations SET updated_at = ? WHERE id = ?")->execute([$aiMsgCreatedAt, $conversationId]);

            // Déduction directe en BDD
            $updUser = $db->prepare("UPDATE users SET credits_balance = GREATEST(0, credits_balance - ?) WHERE id = ?");
            $updUser->execute([$totalCreditsBilled, $userId]);

            $ipAddr = $_SERVER['REMOTE_ADDR'] ?? null;
            if ($ipAddr) {
                $anonSetting = $db->query("SELECT setting_value FROM app_settings WHERE setting_key = 'gdpr_anonymize_ip' LIMIT 1")->fetchColumn();
                if ($anonSetting === '1') {
                    if (filter_var($ipAddr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                        $parts = explode('.', $ipAddr);
                        $parts[3] = '0';
                        $ipAddr = implode('.', $parts);
                    } elseif (filter_var($ipAddr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                        $ipAddr = preg_replace('/:[^:]+:[^:]+$/', ':0:0', $ipAddr);
                    }
                }
            }

            $logStmt = $db->prepare("INSERT INTO usage_logs (user_id, model_id, conversation_id, tokens_input, tokens_output, provider_cost_raw, client_credits_billed, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $logStmt->execute([$userId, $model['id'], $conversationId, $inTokens, $outTokens, $totalCreditsBilled, $totalCreditsBilled, $ipAddr]);

            $updatedUser = User::findById($userId);

            $this->sendSseEvent('done', [
                'tokens_in'        => $inTokens,
                'tokens_out'       => $outTokens,
                'duration_ms'      => $responseTimeMs,
                'credits_deducted' => $totalCreditsBilled,
                'credits_balance'  => (int)$updatedUser['credits_balance'],
                'credits_limit'    => (int)$updatedUser['credits_monthly_limit'],
                'ai_created_at'    => $aiMsgCreatedAt
            ]);
        } catch (Throwable $e) {
            if (connection_aborted()) {
                return;
            }
            error_log('[Stream Error] ' . $e->getMessage());
            $this->sendSseEvent('error', ['message' => $e->getMessage()]);
        }
    }

    private function instantiateProvider(array $model): LLMProviderInterface
    {
        $config = [];
        if (!empty($model['config_json'])) {
            $decrypted = Security::decrypt($model['config_json']);
            if ($decrypted) {
                $config = json_decode($decrypted, true) ?? [];
            }
        }

        $effectiveProvider = trim((string)($model['provider'] ?? ''));
        $lowerId = strtolower(trim((string)($model['model_identifier'] ?? '')));
        if (in_array($effectiveProvider, ['', 'google_ai', 'vertex_gemini'], true)) {
            if (str_starts_with($lowerId, 'mistral') || str_starts_with($lowerId, 'codestral')) {
                $effectiveProvider = 'vertex_mistral';
            } elseif (str_starts_with($lowerId, 'claude')) {
                $effectiveProvider = 'vertex_anthropic';
            }
        }

        // Fallback BYOK centralisé (chiffré AES-256-GCM dans app_settings) si aucune clé spécifique au modèle
        if (in_array($effectiveProvider, ['vertex_gemini', 'vertex_anthropic', 'vertex_mistral'], true)) {
            $db = Database::getInstance();
            $vRows = $db->query("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('byok_key_vertex_sa', 'gdpr_vertex_region')")->fetchAll(\PDO::FETCH_KEY_PAIR) ?: [];
            if (!empty($vRows['byok_key_vertex_sa'])) {
                $decSa = Security::decrypt((string)$vRows['byok_key_vertex_sa']);
                if ($decSa) {
                    $config['service_account_json'] = trim($decSa);
                }
            }
            if (!empty($vRows['gdpr_vertex_region'])) {
                $config['region'] = trim((string)$vRows['gdpr_vertex_region']);
            }
        } elseif (empty($config['api_key']) && in_array($effectiveProvider, ['google_ai', 'openai', 'anthropic'], true)) {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1");
            $stmt->execute(['byok_key_' . $effectiveProvider]);
            $encByok = $stmt->fetchColumn();
            if (!empty($encByok)) {
                $decByok = Security::decrypt((string)$encByok);
                if ($decByok) {
                    $config['api_key'] = trim($decByok);
                }
            }
        }

        return match ($effectiveProvider) {
            'vertex_gemini', 'google_ai' => new VertexGeminiProvider($model['model_identifier'], $config, $effectiveProvider),
            'vertex_anthropic'           => new VertexAnthropicProvider($model['model_identifier'], $config),
            'vertex_mistral'             => new VertexMistralProvider($model['model_identifier'], $config),
            'anthropic'                  => new AnthropicProvider($model['model_identifier'], $config),
            'openai'                     => new OpenAIProvider($model['model_identifier'], $config, false),
            'local'                      => new OpenAIProvider($model['model_identifier'], $config, true),
            'local_image'                => new LocalImageProvider($model['model_identifier'], $config),
            'local_video'                => new LocalVideoProvider($model['model_identifier'], $config),
            default                      => new VertexGeminiProvider($model['model_identifier'], $config, 'google_ai'),
        };
    }

    public function compressConversation(array $params): void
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

        $convId     = (string)($params['id'] ?? '');
        $userId     = (int)$_SESSION['user_id'];
        $input      = json_decode(file_get_contents('php://input'), true) ?? [];
        $reqModelId = (int)($input['model_id'] ?? 0);

        $db = Database::getInstance();
        $this->ensurePinnedColumn($db);

        $stmtConv = $db->prepare("SELECT id, context_summary, summary_upto_msg_id FROM conversations WHERE id = ? AND user_id = ? LIMIT 1");
        $stmtConv->execute([$convId, $userId]);
        $conv = $stmtConv->fetch();
        if (!$conv) {
            http_response_code(404);
            echo json_encode(['error' => 'Conversation introuvable']);
            return;
        }

        $prevSummary   = trim((string)($conv['context_summary'] ?? ''));
        $prevUptoMsgId = (int)($conv['summary_upto_msg_id'] ?? 0);

        $msgStmt = $db->prepare("SELECT id, role, content FROM messages WHERE conversation_id = ? AND id > ? ORDER BY id ASC");
        $msgStmt->execute([$convId, $prevUptoMsgId]);
        $msgs = $msgStmt->fetchAll();

        $keepRecent = 4;
        if (count($msgs) <= $keepRecent) {
            echo json_encode(['success' => true, 'summarized_count' => 0, 'message' => 'La conversation est déjà courte (<= 4 messages récents non résumés).']);
            return;
        }

        $toSummarize = array_slice($msgs, 0, count($msgs) - $keepRecent);
        $lastSummarizedId = (int)$toSummarize[count($toSummarize) - 1]['id'];

        $rawChars = mb_strlen($prevSummary);
        $transcript = $prevSummary !== '' ? "=== RÉSUMÉ PRÉCÉDENT ===\n{$prevSummary}\n\n=== NOUVEAUX ÉCHANGES À FUSIONNER ===\n" : "";
        foreach ($toSummarize as $m) {
            $c = trim((string)$m['content']);
            $rawChars += mb_strlen($c);
            if (mb_strlen($c) > 2200) {
                $c = mb_substr($c, 0, 1500) . "\n[… extrait …]\n" . mb_substr($c, -500);
            }
            $transcript .= strtoupper($m['role']) . ": " . $c . "\n\n";
        }
        $transcript = mb_substr($transcript, 0, 60000);

        $model = null;
        if ($reqModelId > 0) {
            $sm = $db->prepare("SELECT * FROM ai_models WHERE id = ? AND is_enabled = 1 AND provider NOT IN ('local_image', 'local_video') LIMIT 1");
            $sm->execute([$reqModelId]);
            $model = $sm->fetch();
        }
        if (!$model) {
            $model = $db->query("SELECT * FROM ai_models WHERE is_enabled = 1 AND provider NOT IN ('local_image', 'local_video') ORDER BY is_default DESC, id ASC LIMIT 1")->fetch();
        }
        if (!$model) {
            http_response_code(422);
            echo json_encode(['error' => 'Aucun modèle texte actif disponible pour résumer.']);
            return;
        }

        try {
            @set_time_limit(180);
            $provider = $this->instantiateProvider($model);
            $summaryText = '';
            $provider->streamChat(
                [['role' => 'user', 'content' => $transcript]],
                [],
                [
                    'system_prompt' => "Tu es un compresseur de contexte IA. Résume de manière ultra-dense, factuelle et structurée (en puces) l'historique ci-dessous : objectifs de l'utilisateur, décisions prises, contraintes, noms de fichiers/variables/IP/commandes exacts et état actuel. Supprime tout bavardage. Maximum 350 mots.",
                    'max_tokens'    => 900,
                ],
                static function (string $delta) use (&$summaryText) {
                    $summaryText .= $delta;
                }
            );

            $summaryText = trim($summaryText);
            if ($summaryText === '') {
                throw new \RuntimeException('Le modèle n\'a pas renvoyé de résumé.');
            }

            $db = Database::reconnect();
            $upd = $db->prepare("UPDATE conversations SET context_summary = ?, summary_upto_msg_id = ?, updated_at = updated_at WHERE id = ? AND user_id = ?");
            $upd->execute([$summaryText, $lastSummarizedId, $convId, $userId]);

            $savedChars = max(0, $rawChars - mb_strlen($summaryText));
            echo json_encode([
                'success'          => true,
                'summarized_count' => count($toSummarize),
                'summary_chars'    => mb_strlen($summaryText),
                'tokens_saved_est' => (int)round($savedChars / 3.8),
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Erreur lors de la compression : ' . $e->getMessage()]);
        }
    }

    private function condenseHistoryMessages(array $history): array
    {
        $total = count($history);
        if ($total <= 6) {
            return $history;
        }
        $keepIntactFrom = $total - 6;
        for ($i = 0; $i < $keepIntactFrom; $i++) {
            $content = (string)($history[$i]['content'] ?? '');
            $len = mb_strlen($content);
            if ($len > 1500) {
                $kb = round(strlen($content) / 1024, 1);
                $history[$i]['content'] = mb_substr($content, 0, 900)
                    . "\n\n[… message antérieur condensé ({$kb} Ko) …]\n\n"
                    . mb_substr($content, -400);
            }
        }
        return $history;
    }

    private function sendSseEvent(string $event, array $data): void
    {
        echo "event: " . $event . "\n";
        echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";
        flush();
    }
}
