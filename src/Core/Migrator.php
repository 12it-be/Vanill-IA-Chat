<?php

namespace VanillIA\Core;

use PDO;
use Throwable;

class Migrator
{
    private static bool $checked = false;

    public static function ensureSchema(PDO $db): void
    {
        if (self::$checked) {
            return;
        }
        self::$checked = true;

        try {
            $colPin = $db->query("SHOW COLUMNS FROM conversations LIKE 'is_pinned'")->fetch();
            if (!$colPin) {
                $db->exec("ALTER TABLE conversations ADD COLUMN is_pinned TINYINT(1) NOT NULL DEFAULT 0 AFTER system_prompt");
            }

            $colFolder = $db->query("SHOW COLUMNS FROM conversations LIKE 'folder'")->fetch();
            if (!$colFolder) {
                $db->exec("ALTER TABLE conversations ADD COLUMN folder VARCHAR(64) NULL DEFAULT NULL AFTER is_pinned");
            }

            $colSummary = $db->query("SHOW COLUMNS FROM conversations LIKE 'context_summary'")->fetch();
            if (!$colSummary) {
                $db->exec("ALTER TABLE conversations ADD COLUMN context_summary TEXT NULL DEFAULT NULL AFTER folder");
            }

            $colSummaryId = $db->query("SHOW COLUMNS FROM conversations LIKE 'summary_upto_msg_id'")->fetch();
            if (!$colSummaryId) {
                $db->exec("ALTER TABLE conversations ADD COLUMN summary_upto_msg_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER context_summary");
            }

            $colLang = $db->query("SHOW COLUMNS FROM users LIKE 'preferred_lang'")->fetch();
            if (!$colLang) {
                $db->exec("ALTER TABLE users ADD COLUMN preferred_lang VARCHAR(5) NOT NULL DEFAULT 'fr' AFTER default_model_id");
            }

            $colTheme = $db->query("SHOW COLUMNS FROM users LIKE 'preferred_theme'")->fetch();
            if (!$colTheme) {
                $db->exec("ALTER TABLE users ADD COLUMN preferred_theme VARCHAR(10) NOT NULL DEFAULT 'dark' AFTER preferred_lang");
            }

            $colUi = $db->query("SHOW COLUMNS FROM users LIKE 'preferred_ui_json'")->fetch();
            if (!$colUi) {
                $db->exec("ALTER TABLE users ADD COLUMN preferred_ui_json TEXT NULL AFTER preferred_theme");
            }

            $colRespMs = $db->query("SHOW COLUMNS FROM messages LIKE 'response_time_ms'")->fetch();
            if (!$colRespMs) {
                $db->exec("ALTER TABLE messages ADD COLUMN response_time_ms INT UNSIGNED NULL DEFAULT NULL AFTER credits_deducted");
            }

            $colModelSort = $db->query("SHOW COLUMNS FROM ai_models LIKE 'sort_order'")->fetch();
            if (!$colModelSort) {
                $db->exec("ALTER TABLE ai_models ADD COLUMN sort_order INT NOT NULL DEFAULT 0 AFTER is_default");
            }
        } catch (Throwable $e) {
            // Ignorer si droits restreints ou déjà migré
        }
    }
}
