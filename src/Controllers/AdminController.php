<?php

namespace VanillIA\Controllers;

use Throwable;
use VanillIA\Core\Database;
use VanillIA\Core\I18n;
use VanillIA\Core\Migrator;
use VanillIA\Core\Security;
use VanillIA\Models\User;
use VanillIA\Services\FileProcessorService;

class AdminController
{
    private function requireAdmin(): array
    {
        if (empty($_SESSION['user_id'])) {
            header('Location: ' . \VanillIA\Core\Router::url('/login'));
            exit;
        }
        $user = User::findById((int)$_SESSION['user_id']);
        if (!$user || $user['role'] !== 'admin') {
            http_response_code(403);
            die('Accès réservé aux administrateurs.');
        }
        return $user;
    }

    public function index(): void
    {
        $db = Database::getInstance();
        Migrator::ensureSchema($db);
        $admin = $this->requireAdmin();
        $lang = I18n::init($admin['preferred_lang'] ?? null);
        $theme = I18n::getTheme($admin['preferred_theme'] ?? null);

        // Utilisateurs avec agrégation de leur consommation sur les 30 derniers jours + infos de reset
        $users = $db->query("
            SELECT 
                u.id,
                u.email,
                u.display_name,
                u.role,
                u.is_active,
                u.credits_balance,
                u.credits_monthly_limit,
                u.auto_refill,
                u.last_refill_at,
                u.entra_oid,
                u.created_at,
                COUNT(l.id) as requests_30d,
                COALESCE(SUM(l.tokens_input), 0) as tokens_in_30d,
                COALESCE(SUM(l.tokens_output), 0) as tokens_out_30d,
                COALESCE(SUM(l.tokens_input + l.tokens_output), 0) as tokens_total_30d,
                COALESCE(SUM(l.client_credits_billed), 0) as credits_spent_30d,
                MAX(l.created_at) as last_used_at
            FROM users u
            LEFT JOIN usage_logs l ON l.user_id = u.id AND l.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY u.id
            ORDER BY u.id ASC
        ")->fetchAll();

        // Garantit que ai_models.provider est VARCHAR(32) (et non un ancien ENUM tronquant vertex_anthropic/vertex_mistral)
        try {
            $colRow = $db->query("SHOW COLUMNS FROM ai_models LIKE 'provider'")->fetch(\PDO::FETCH_ASSOC);
            $colType = strtolower((string)($colRow['Type'] ?? ''));
            if ($colType !== '' && strpos($colType, 'varchar(32)') === false && strpos($colType, 'varchar(64)') === false) {
                $db->exec("ALTER TABLE ai_models MODIFY COLUMN provider VARCHAR(32) NOT NULL DEFAULT 'google_ai'");
            }
            $db->exec("UPDATE ai_models SET provider = 'vertex_mistral' WHERE (provider = '' OR provider IS NULL) AND (model_identifier LIKE 'mistral%' OR model_identifier LIKE 'codestral%')");
            $db->exec("UPDATE ai_models SET provider = 'vertex_anthropic' WHERE (provider = '' OR provider IS NULL) AND model_identifier LIKE 'claude%'");
        } catch (\Throwable $e) {}

        Migrator::ensureSchema($db);
        $models = $db->query("SELECT * FROM ai_models ORDER BY sort_order ASC, is_default DESC, id ASC")->fetchAll();
        foreach ($models as &$m) {
            $m['base_url_display'] = '';
            if (!empty($m['config_json'])) {
                $dec = Security::decrypt((string)$m['config_json']);
                $cfg = is_string($dec) ? (json_decode($dec, true) ?: []) : [];
                $m['base_url_display'] = (string)($cfg['base_url'] ?? '');
            }
        }
        unset($m);
        $knowledgeDocs = $db->query("SELECT id, title, original_name, CHAR_LENGTH(content_text) as char_len, is_active, created_at FROM knowledge_docs ORDER BY id DESC")->fetchAll();
        $globalPrompt = (string)$db->query("SELECT setting_value FROM app_settings WHERE setting_key = 'global_system_prompt' LIMIT 1")->fetchColumn();

        // Paramètres RGPD / DPA & statut des clés BYOK centralisées
        $allSettings = [];
        foreach ($db->query("SELECT setting_key, setting_value FROM app_settings")->fetchAll() as $sRow) {
            $allSettings[$sRow['setting_key']] = (string)($sRow['setting_value'] ?? '');
        }
        $gdprSettings = [
            'retention_days' => (int)($allSettings['gdpr_retention_days'] ?? 0),
            'anonymize_ip'   => ($allSettings['gdpr_anonymize_ip'] ?? '0') === '1',
            'dpo_contact'    => $allSettings['gdpr_dpo_contact'] ?? '',
            'dpa_ref'        => $allSettings['gdpr_dpa_ref'] ?? '',
            'notice_text'    => $allSettings['gdpr_notice_text'] ?? '',
            'show_pricing'   => ($allSettings['ui_show_model_pricing'] ?? '1') === '1',
        ];
        $byokStatus = [
            'google_ai' => !empty($allSettings['byok_key_google_ai']),
            'vertex_sa' => !empty($allSettings['byok_key_vertex_sa']),
            'vertex_region' => (string)($allSettings['gdpr_vertex_region'] ?? 'europe-west1'),
            'openai'    => !empty($allSettings['byok_key_openai']),
            'anthropic' => !empty($allSettings['byok_key_anthropic']),
            'tavily'    => !empty($allSettings['byok_key_tavily']),
            'brave'     => !empty($allSettings['byok_key_brave']),
        ];

        $stats = $db->query("
            SELECT 
                COUNT(DISTINCT user_id) as active_users,
                COUNT(*) as total_requests,
                COALESCE(SUM(tokens_input + tokens_output), 0) as total_tokens,
                COALESCE(SUM(client_credits_billed), 0) as total_credits_spent
            FROM usage_logs
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ")->fetch();

        // Historique global jour par jour (30 derniers jours)
        $dailyGlobalStats = $db->query("
            SELECT 
                DATE(created_at) as usage_date,
                COUNT(*) as requests_count,
                COUNT(DISTINCT user_id) as active_users,
                COALESCE(SUM(tokens_input), 0) as tokens_in,
                COALESCE(SUM(tokens_output), 0) as tokens_out,
                COALESCE(SUM(tokens_input + tokens_output), 0) as tokens_total,
                COALESCE(SUM(client_credits_billed), 0) as credits_spent
            FROM usage_logs
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DATE(created_at)
            ORDER BY usage_date DESC
        ")->fetchAll();

        // FinOps : coût par modèle (30 derniers jours)
        $modelUsageStats = $db->query("
            SELECT
                COALESCE(m.display_name, CONCAT('Model #', l.model_id)) as model_name,
                COALESCE(m.provider, '') as provider,
                COUNT(*) as requests_count,
                COALESCE(SUM(l.tokens_input), 0) as tokens_in,
                COALESCE(SUM(l.tokens_output), 0) as tokens_out,
                COALESCE(SUM(l.tokens_input + l.tokens_output), 0) as tokens_total,
                COALESCE(SUM(l.client_credits_billed), 0) as credits_spent
            FROM usage_logs l
            LEFT JOIN ai_models m ON l.model_id = m.id
            WHERE l.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY l.model_id, m.display_name, m.provider
            ORDER BY credits_spent DESC, requests_count DESC
        ")->fetchAll();

        // FinOps : coût par utilisateur × modèle (30 derniers jours)
        $userModelUsageStats = $db->query("
            SELECT
                COALESCE(u.display_name, u.email, CONCAT('User #', l.user_id)) as user_name,
                COALESCE(m.display_name, CONCAT('Model #', l.model_id)) as model_name,
                COUNT(*) as requests_count,
                COALESCE(SUM(l.tokens_input + l.tokens_output), 0) as tokens_total,
                COALESCE(SUM(l.client_credits_billed), 0) as credits_spent
            FROM usage_logs l
            LEFT JOIN users u ON l.user_id = u.id
            LEFT JOIN ai_models m ON l.model_id = m.id
            WHERE l.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY l.user_id, u.display_name, u.email, l.model_id, m.display_name
            ORDER BY credits_spent DESC, requests_count DESC
            LIMIT 100
        ")->fetchAll();

        $csrfToken = Security::generateCsrf();
        require __DIR__ . '/../Views/admin.php';
    }

    public function userUsageDetails(array $params): void
    {
        $this->requireAdmin();
        header('Content-Type: application/json');

        $targetUserId = (int)($params['id'] ?? 0);
        $user = User::findById($targetUserId);
        if (!$user) {
            http_response_code(404);
            echo json_encode(['error' => 'Utilisateur introuvable']);
            return;
        }

        $db = Database::getInstance();

        $lastRefillTs = !empty($user['last_refill_at']) ? strtotime($user['last_refill_at']) : time();
        $nextRefillTs = $lastRefillTs + (30 * 86400);
        $daysRemaining = max(0, (int)ceil(($nextRefillTs - time()) / 86400));

        // 1. Consommation jour par jour (30 derniers jours)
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
        $stmtDaily->execute([$targetUserId]);
        $daily = $stmtDaily->fetchAll();

        // 2. Répartition par modèle IA (30 derniers jours)
        $stmtModels = $db->prepare("
            SELECT 
                COALESCE(m.display_name, 'Modèle supprimé') as model_name,
                COUNT(*) as requests_count,
                COALESCE(SUM(l.tokens_input), 0) as tokens_in,
                COALESCE(SUM(l.tokens_output), 0) as tokens_out,
                COALESCE(SUM(l.tokens_input + l.tokens_output), 0) as tokens_total,
                ROUND(COALESCE(SUM(l.client_credits_billed), 0) / 1000000, 4) as cost_eur
            FROM usage_logs l
            LEFT JOIN ai_models m ON l.model_id = m.id
            WHERE l.user_id = ? AND l.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY l.model_id, m.display_name
            ORDER BY cost_eur DESC
        ");
        $stmtModels->execute([$targetUserId]);
        $byModel = $stmtModels->fetchAll();

        // 3. Derniers appels détaillés (30 derniers)
        $stmtRecent = $db->prepare("
            SELECT 
                l.created_at,
                COALESCE(m.display_name, 'Modèle supprimé') as model_name,
                l.tokens_input,
                l.tokens_output,
                ROUND(l.client_credits_billed / 1000000, 5) as cost_eur,
                l.ip_address
            FROM usage_logs l
            LEFT JOIN ai_models m ON l.model_id = m.id
            WHERE l.user_id = ?
            ORDER BY l.id DESC
            LIMIT 30
        ");
        $stmtRecent->execute([$targetUserId]);
        $recentLogs = $stmtRecent->fetchAll();

        echo json_encode([
            'user' => [
                'id'               => (int)$user['id'],
                'display_name'     => $user['display_name'],
                'email'            => $user['email'],
                'role'             => $user['role'],
                'balance_eur'      => round((int)$user['credits_balance'] / 1000000, 4),
                'limit_eur'        => round((int)$user['credits_monthly_limit'] / 1000000, 2),
                'auto_refill'      => (int)$user['auto_refill'] === 1,
                'last_refill_at'   => date('d/m/Y à H:i', $lastRefillTs),
                'next_refill_at'   => (int)$user['auto_refill'] === 1 ? date('d/m/Y à H:i', $nextRefillTs) : 'Désactivé',
                'days_until_reset' => (int)$user['auto_refill'] === 1 ? $daysRemaining : null,
            ],
            'daily'       => $daily,
            'by_model'    => $byModel,
            'recent_logs' => $recentLogs
        ]);
    }

    public function updateUser(): void
    {
        $this->requireAdmin();
        header('Content-Type: application/json');
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

        if (!Security::validateCsrf($input['csrf_token'] ?? null)) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF invalide']);
            return;
        }

        $db = Database::getInstance();
        $action = $input['action'] ?? 'update';

        if ($action === 'create') {
            $email = strtolower(trim($input['email'] ?? ''));
            $name  = trim($input['display_name'] ?? '');
            $pass  = $input['password'] ?? '';
            $role  = ($input['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
            $limit = (int)((float)($input['monthly_eur'] ?? 5) * 1000000);

            $uuid = User::generateUuid();
            $hash = Security::hashPassword($pass);
            $stmt = $db->prepare("INSERT INTO users (uuid, email, password_hash, display_name, role, credits_balance, credits_monthly_limit, auto_refill, last_refill_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())");
            $stmt->execute([$uuid, $email, $hash, $name, $role, $limit, $limit]);
            echo json_encode(['success' => true]);
            return;
        }

        if ($action === 'reset_quota') {
            $userId = (int)($input['user_id'] ?? 0);
            $stmt = $db->prepare("UPDATE users SET credits_balance = credits_monthly_limit, last_refill_at = NOW() WHERE id = ?");
            $stmt->execute([$userId]);
            echo json_encode(['success' => true]);
            return;
        }

        $userId     = (int)($input['user_id'] ?? 0);
        $balance    = (int)((float)($input['balance_eur'] ?? 0) * 1000000);
        $limit      = (int)((float)($input['limit_eur'] ?? 5) * 1000000);
        $autoRefill = (int)($input['auto_refill'] ?? 1);
        $active     = (int)($input['is_active'] ?? 1);
        $role       = ($input['role'] ?? 'user') === 'admin' ? 'admin' : 'user';

        $stmt = $db->prepare("UPDATE users SET credits_balance = ?, credits_monthly_limit = ?, auto_refill = ?, is_active = ?, role = ? WHERE id = ?");
        $stmt->execute([$balance, $limit, $autoRefill, $active, $role, $userId]);

        echo json_encode(['success' => true]);
    }

    public function updateModel(): void
    {
        $this->requireAdmin();
        header('Content-Type: application/json');
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

        if (!Security::validateCsrf($input['csrf_token'] ?? null)) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF invalide']);
            return;
        }

        $db = Database::getInstance();
        $action = $input['action'] ?? 'update';

        if ($action === 'delete') {
            $modelId = (int)($input['model_id'] ?? 0);
            $db->prepare("DELETE FROM ai_models WHERE id = ?")->execute([$modelId]);
            echo json_encode(['success' => true]);
            return;
        }

        if ($action === 'sync_catalog_2026') {
            $catalog = [
                // Google Gemini 2026
                ['google_ai', 'gemini-4-hydrogen', 'Gemini 4 Hydrogen (API)', 'user', 1500000, 7500000],
                ['google_ai', 'gemini-4-neon', 'Gemini 4 Neon (API)', 'user', 3000000, 15000000],
                ['google_ai', 'gemini-4-carbon', 'Gemini 4 Carbon (API)', 'admin', 4000000, 20000000],
                ['google_ai', 'gemini-3.8-flash', 'Gemini 3.8 Flash (API)', 'user', 750000, 3750000],
                ['google_ai', 'gemini-3.5-flash-lite', 'Gemini 3.5 Flash-Lite (API)', 'user', 300000, 2500000],
                // OpenAI GPT-6 2026
                ['openai', 'gpt-6.3-astra', 'GPT-6.3 Astra (OpenAI)', 'admin', 8000000, 40000000],
                ['openai', 'gpt-6.2-astra', 'GPT-6.2 Astra (OpenAI)', 'admin', 8000000, 40000000],
                ['openai', 'gpt-6.2-sol', 'GPT-6.2 Sol (OpenAI)', 'user', 2000000, 10000000],
                ['openai', 'gpt-6-luna', 'GPT-6 Luna (OpenAI)', 'user', 100000, 500000],
                // Anthropic Claude 5 2026
                ['anthropic', 'claude-fable-5-2', 'Claude Fable 5.2 (Anthropic)', 'admin', 8000000, 40000000],
                ['anthropic', 'claude-opus-5-5', 'Claude Opus 5.5 (Anthropic)', 'admin', 4000000, 20000000],
                ['anthropic', 'claude-sonnet-5-5', 'Claude Sonnet 5.5 (Anthropic)', 'user', 2000000, 10000000],
                ['anthropic', 'claude-haiku-5-5', 'Claude Haiku 5.5 (Anthropic)', 'user', 100000, 500000],
            ];
            $chk = $db->prepare("SELECT id FROM ai_models WHERE provider = ? AND model_identifier = ? LIMIT 1");
            $ins = $db->prepare("INSERT INTO ai_models (provider, model_identifier, display_name, min_role, is_enabled, is_default, cost_input_per_1m, cost_output_per_1m) VALUES (?, ?, ?, ?, 0, 0, ?, ?)");
            $added = 0;
            foreach ($catalog as $m) {
                $chk->execute([$m[0], $m[1]]);
                if (!$chk->fetch()) {
                    $ins->execute([$m[0], $m[1], $m[2], $m[3], $m[4], $m[5]]);
                    $added++;
                }
            }
            echo json_encode(['success' => true, 'added' => $added]);
            return;
        }

        $allowedProviders = ['google_ai', 'vertex_gemini', 'vertex_anthropic', 'vertex_mistral', 'anthropic', 'openai', 'local', 'local_image', 'local_video'];
        try {
            $colRow = $db->query("SHOW COLUMNS FROM ai_models LIKE 'provider'")->fetch(\PDO::FETCH_ASSOC);
            $colType = strtolower((string)($colRow['Type'] ?? ''));
            if ($colType !== '' && strpos($colType, 'varchar(32)') === false && strpos($colType, 'varchar(64)') === false) {
                $db->exec("ALTER TABLE ai_models MODIFY COLUMN provider VARCHAR(32) NOT NULL DEFAULT 'google_ai'");
            }
        } catch (\Throwable $e) {}

        if ($action === 'create') {
            $provider   = in_array($input['provider'] ?? '', $allowedProviders, true) ? $input['provider'] : 'google_ai';
            $identifier = trim($input['model_identifier'] ?? '');
            $name       = trim($input['display_name'] ?? $identifier);
            $minRole    = ($input['min_role'] ?? 'user') === 'admin' ? 'admin' : 'user';
            $isFreeDef  = in_array($provider, ['local', 'local_image', 'local_video'], true);
            $costIn     = (int)((float)($input['cost_in_eur'] ?? ($isFreeDef ? 0 : 0.15)) * 1000000);
            $costOut    = (int)((float)($input['cost_out_eur'] ?? ($isFreeDef ? 0 : 0.60)) * 1000000);
            $apiKey     = trim($input['api_key'] ?? '');
            $baseUrl    = trim($input['base_url'] ?? '');
            $cfg        = [];
            if ($apiKey !== '') {
                $cfg['api_key'] = $apiKey;
            }
            if ($baseUrl !== '') {
                $cfg['base_url'] = $baseUrl;
            }
            $cfgJson    = !empty($cfg) ? Security::encrypt(json_encode($cfg)) : null;

            $stmt = $db->prepare("INSERT INTO ai_models (provider, model_identifier, display_name, min_role, is_enabled, is_default, cost_input_per_1m, cost_output_per_1m, config_json) VALUES (?, ?, ?, ?, 1, 0, ?, ?, ?)");
            $stmt->execute([$provider, $identifier, $name, $minRole, $costIn, $costOut, $cfgJson]);
            echo json_encode(['success' => true]);
            return;
        }

        $modelId    = (int)($input['model_id'] ?? 0);
        $provider   = in_array($input['provider'] ?? '', $allowedProviders, true) ? $input['provider'] : 'google_ai';
        $identifier = trim($input['model_identifier'] ?? '');
        $name       = trim($input['display_name'] ?? '');
        $minRole    = ($input['min_role'] ?? 'user') === 'admin' ? 'admin' : 'user';
        $enabled    = (int)($input['is_enabled'] ?? 1);
        $isDefault  = (int)($input['is_default'] ?? 0);
        $costIn     = (int)((float)($input['cost_in_eur'] ?? 0) * 1000000);
        $costOut    = (int)((float)($input['cost_out_eur'] ?? 0) * 1000000);
        $apiKey     = trim($input['api_key'] ?? '');
        $baseUrl    = trim($input['base_url'] ?? '');

        if ($isDefault === 1) {
            $db->exec("UPDATE ai_models SET is_default = 0");
        }

        if ($apiKey !== '' || $baseUrl !== '') {
            $curStmt = $db->prepare("SELECT config_json FROM ai_models WHERE id = ? LIMIT 1");
            $curStmt->execute([$modelId]);
            $existing = [];
            $curJson = $curStmt->fetchColumn();
            if (!empty($curJson)) {
                $dec = Security::decrypt((string)$curJson);
                if ($dec) {
                    $existing = json_decode($dec, true) ?? [];
                }
            }
            if ($apiKey !== '') {
                $existing['api_key'] = $apiKey;
            }
            if ($baseUrl !== '') {
                $existing['base_url'] = $baseUrl;
            }
            $encryptedConfig = Security::encrypt(json_encode($existing));
            $stmt = $db->prepare("UPDATE ai_models SET provider = ?, model_identifier = ?, display_name = ?, min_role = ?, is_enabled = ?, is_default = ?, cost_input_per_1m = ?, cost_output_per_1m = ?, config_json = ? WHERE id = ?");
            $stmt->execute([$provider, $identifier, $name, $minRole, $enabled, $isDefault, $costIn, $costOut, $encryptedConfig, $modelId]);
        } else {
            $stmt = $db->prepare("UPDATE ai_models SET provider = ?, model_identifier = ?, display_name = ?, min_role = ?, is_enabled = ?, is_default = ?, cost_input_per_1m = ?, cost_output_per_1m = ? WHERE id = ?");
            $stmt->execute([$provider, $identifier, $name, $minRole, $enabled, $isDefault, $costIn, $costOut, $modelId]);
        }

        echo json_encode(['success' => true]);
    }

    public function reorderModels(): void
    {
        $this->requireAdmin();
        header('Content-Type: application/json');
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

        if (!Security::validateCsrf($input['csrf_token'] ?? null)) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF invalide']);
            return;
        }

        $order = $input['order'] ?? [];
        if (!is_array($order) || empty($order)) {
            http_response_code(400);
            echo json_encode(['error' => 'Ordre invalide']);
            return;
        }

        $db = Database::getInstance();
        Migrator::ensureSchema($db);
        $stmt = $db->prepare("UPDATE ai_models SET sort_order = ? WHERE id = ?");
        $pos = 1;
        foreach ($order as $rawId) {
            $id = (int)$rawId;
            if ($id > 0) {
                $stmt->execute([$pos++, $id]);
            }
        }

        echo json_encode(['success' => true]);
    }

    public function updateSettings(): void
    {
        $this->requireAdmin();
        header('Content-Type: application/json');
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

        if (!Security::validateCsrf($input['csrf_token'] ?? null)) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF invalide']);
            return;
        }

        $globalPrompt = trim($input['global_system_prompt'] ?? '');
        $db = Database::getInstance();
        $stmt = $db->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('global_system_prompt', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $stmt->execute([$globalPrompt]);

        echo json_encode(['success' => true]);
    }

    public function updateGdprByok(): void
    {
        $this->requireAdmin();
        header('Content-Type: application/json');
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

        if (!Security::validateCsrf($input['csrf_token'] ?? null)) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF invalide']);
            return;
        }

        $db = Database::getInstance();
        $upsert = $db->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");

        // 1. Paramètres RGPD / DPA
        $retention = max(0, min(3650, (int)($input['retention_days'] ?? 0)));
        $anonIp    = !empty($input['anonymize_ip']) ? '1' : '0';
        $dpo       = mb_substr(trim((string)($input['dpo_contact'] ?? '')), 0, 200);
        $dpaRef    = mb_substr(trim((string)($input['dpa_ref'] ?? '')), 0, 200);
        $notice    = mb_substr(trim((string)($input['notice_text'] ?? '')), 0, 500);

        $upsert->execute(['gdpr_retention_days', (string)$retention]);
        $upsert->execute(['gdpr_anonymize_ip', $anonIp]);
        $upsert->execute(['gdpr_dpo_contact', $dpo]);
        $upsert->execute(['gdpr_dpa_ref', $dpaRef]);
        $upsert->execute(['gdpr_notice_text', $notice]);
        if (isset($input['show_model_pricing'])) {
            $upsert->execute(['ui_show_model_pricing', !empty($input['show_model_pricing']) ? '1' : '0']);
        }

        // 2. Clés API BYOK chiffrées AES-256-GCM par fournisseur
        if (isset($input['vertex_region'])) {
            $vReg = preg_replace('/[^a-z0-9-]/', '', strtolower(trim((string)$input['vertex_region'])));
            if ($vReg === '') $vReg = 'europe-west1';
            $upsert->execute(['gdpr_vertex_region', $vReg]);
        }

        foreach (['google_ai', 'vertex_sa', 'openai', 'anthropic', 'tavily', 'brave'] as $prov) {
            $clearField = 'clear_byok_' . $prov;
            $keyField   = 'byok_' . $prov;
            if (!empty($input[$clearField])) {
                $db->prepare("DELETE FROM app_settings WHERE setting_key = ?")->execute(['byok_key_' . $prov]);
            } elseif (isset($input[$keyField]) && trim((string)$input[$keyField]) !== '') {
                $enc = Security::encrypt(trim((string)$input[$keyField]));
                $upsert->execute(['byok_key_' . $prov, $enc]);
            }
        }

        echo json_encode(['success' => true]);
    }

    public function purgeExpiredData(): void
    {
        $this->requireAdmin();
        header('Content-Type: application/json');
        if (!Security::validateCsrf()) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF invalide']);
            return;
        }

        $db = Database::getInstance();
        $days = (int)$db->query("SELECT setting_value FROM app_settings WHERE setting_key = 'gdpr_retention_days' LIMIT 1")->fetchColumn();
        if ($days <= 0) {
            echo json_encode(['success' => true, 'deleted_conversations' => 0, 'message' => 'Rétention illimitée configurée (0 jour).']);
            return;
        }

        $stmt = $db->prepare("DELETE FROM conversations WHERE updated_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
        $stmt->execute([$days]);
        $deleted = $stmt->rowCount();

        echo json_encode(['success' => true, 'deleted_conversations' => $deleted]);
    }

    public function exportGdprReport(): void
    {
        $this->requireAdmin();
        $db = Database::getInstance();

        $settings = [];
        foreach ($db->query("SELECT setting_key, setting_value FROM app_settings")->fetchAll() as $row) {
            $settings[$row['setting_key']] = (string)($row['setting_value'] ?? '');
        }
        $models = $db->query("SELECT display_name, provider, model_identifier, is_enabled FROM ai_models WHERE is_enabled = 1 ORDER BY provider, display_name")->fetchAll();

        $retention = (int)($settings['gdpr_retention_days'] ?? 0);
        $anonIp    = ($settings['gdpr_anonymize_ip'] ?? '0') === '1' ? 'Activée (masquage dernier octet IPv4)' : 'Désactivée';
        $dpo       = ($settings['gdpr_dpo_contact'] ?? '') ?: 'Non renseigné';
        $dpaRef    = ($settings['gdpr_dpa_ref'] ?? '') ?: 'Non renseignée';

        $md  = "# Registre RGPD / DPA — Vanill-IA Chat\n";
        $md .= "*Généré le " . date('d/m/Y à H:i') . "*\n\n";
        $md .= "## 1. Gouvernance & Mesures Techniques\n";
        $md .= "- **Contact DPO / Responsable de traitement** : {$dpo}\n";
        $md .= "- **Référence DPA / Registre** : {$dpaRef}\n";
        $md .= "- **Rétention des conversations** : " . ($retention > 0 ? "{$retention} jours" : "Illimitée (manuelle)") . "\n";
        $md .= "- **Anonymisation des IP dans les logs** : {$anonIp}\n";
        $md .= "- **Chiffrement des clés API (BYOK)** : AES-256-GCM en base de données\n";
        $md .= "- **Protection CSRF & Sessions** : Cookies HttpOnly / SameSite=Lax + jetons CSRF par session\n";
        $md .= "- **Extraction ZIP projets** : Exclusion automatique des fichiers `.env`, `.git/`, `vendor/`, `node_modules/`\n\n";

        $md .= "## 2. Modèles Actifs & Sous-traitants (DPA)\n";
        $md .= "| Modèle | Fournisseur | Identifiant | Statut Souveraineté / DPA |\n";
        $md .= "|---|---|---|---|\n";
        foreach ($models as $m) {
            $sov = match ($m['provider']) {
                'local', 'local_image', 'local_video' => '100 % Local / On-Premise (aucun transfert tiers)',
                'vertex_gemini', 'vertex_anthropic', 'vertex_mistral' => 'Google Cloud Vertex AI UE (DPA GCP, Zero Training)',
                'openai'                              => 'OpenAI API BYOK (Zero Training par défaut, DPA OpenAI)',
                'anthropic'                           => 'Anthropic API BYOK (Zero Training par défaut, DPA Anthropic)',
                'google_ai'                           => 'Google AI Studio BYOK (vérifier facturation payante pour Zero Training)',
                default                               => 'Externe',
            };
            $md .= "| {$m['display_name']} | {$m['provider']} | `{$m['model_identifier']}` | {$sov} |\n";
        }

        header('Content-Type: text/markdown; charset=utf-8');
        header('Content-Disposition: attachment; filename="vanillia-rgpd-dpa-' . date('Y-m-d') . '.md"');
        echo $md;
        exit;
    }

    public function uploadKnowledge(): void
    {
        $admin = $this->requireAdmin();
        header('Content-Type: application/json');

        if (!Security::validateCsrf($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF invalide']);
            return;
        }

        try {
            $db = Database::getInstance();
            $title = trim($_POST['title'] ?? '');

            if (!empty($_FILES['file']['tmp_name'])) {
                $uploaded = FileProcessorService::handleUpload((int)$admin['id'], $_FILES['file']);
                $attStmt = $db->prepare("SELECT original_name, extracted_text FROM attachments WHERE id = ?");
                $attStmt->execute([$uploaded['id']]);
                $att = $attStmt->fetch();

                $contentText = trim($att['extracted_text'] ?? '');
                if ($contentText === '') {
                    throw new \RuntimeException("Aucun texte extractible trouvé dans ce fichier (DOCX, XLSX, TXT, MD, CSV recommandés).");
                }
                $docTitle = $title !== '' ? $title : $att['original_name'];
                $stmt = $db->prepare("INSERT INTO knowledge_docs (title, original_name, content_text, is_active) VALUES (?, ?, ?, 1)");
                $stmt->execute([$docTitle, $att['original_name'], $contentText]);
            } else {
                $manualText = trim($_POST['content_text'] ?? '');
                if ($title === '' || $manualText === '') {
                    throw new \RuntimeException("Veuillez fournir un titre et un contenu.");
                }
                $stmt = $db->prepare("INSERT INTO knowledge_docs (title, original_name, content_text, is_active) VALUES (?, 'saisie-manuelle.txt', ?, 1)");
                $stmt->execute([$title, $manualText]);
            }

            echo json_encode(['success' => true]);
        } catch (Throwable $e) {
            http_response_code(422);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }

    public function deleteKnowledge(array $params): void
    {
        $this->requireAdmin();
        header('Content-Type: application/json');

        if (!Security::validateCsrf()) {
            http_response_code(403);
            echo json_encode(['error' => 'CSRF invalide']);
            return;
        }
        $docId = (int)($params['id'] ?? 0);

        $db = Database::getInstance();
        $db->prepare("DELETE FROM knowledge_docs WHERE id = ?")->execute([$docId]);
        echo json_encode(['success' => true]);
    }

    public function exportLogsCsv(): void
    {
        $this->requireAdmin();
        $db = Database::getInstance();

        $rows = $db->query("
            SELECT 
                l.created_at,
                u.display_name,
                u.email,
                m.display_name as model_name,
                l.tokens_input,
                l.tokens_output,
                ROUND(l.client_credits_billed / 1000000, 6) as cost_eur,
                l.ip_address
            FROM usage_logs l
            LEFT JOIN users u ON l.user_id = u.id
            LEFT JOIN ai_models m ON l.model_id = m.id
            ORDER BY l.id DESC
            LIMIT 5000
        ")->fetchAll();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="vanillia_chat_usage_logs_' . date('Y-m-d') . '.csv"');

        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($out, ['Date', 'Utilisateur', 'Email', 'Modele IA', 'Tokens Input', 'Tokens Output', 'Cout Facture (EUR)', 'IP'], ';');

        foreach ($rows as $r) {
            fputcsv($out, [
                $r['created_at'],
                $r['display_name'],
                $r['email'],
                $r['model_name'],
                $r['tokens_input'],
                $r['tokens_output'],
                str_replace('.', ',', (string)$r['cost_eur']),
                $r['ip_address']
            ], ';');
        }
        fclose($out);
        exit;
    }
}
