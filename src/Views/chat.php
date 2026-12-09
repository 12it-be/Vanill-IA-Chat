<?php
use VanillIA\Core\I18n;

$lang = $lang ?? I18n::getLang();
$theme = $theme ?? I18n::getTheme();
$pctQuota = $user['credits_monthly_limit'] > 0
    ? min(100, max(0, (int)round(($user['credits_balance'] / $user['credits_monthly_limit']) * 100)))
    : 0;
$barColor = $pctQuota > 35 ? 'bg-success' : ($pctQuota > 15 ? 'bg-warning' : 'bg-danger');
$hljsHref = $theme === 'light'
    ? 'https://cdn.jsdelivr.net/npm/@highlightjs/cdn-assets@11.9.0/styles/github.min.css'
    : 'https://cdn.jsdelivr.net/npm/@highlightjs/cdn-assets@11.9.0/styles/github-dark.min.css';
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>" data-bs-theme="<?= htmlspecialchars($theme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?= htmlspecialchars(I18n::t('chat_title')) ?></title>
    <script>
        (function () {
            const saved = localStorage.getItem('vanillia_theme');
            if (saved === 'light' || saved === 'dark') {
                document.documentElement.setAttribute('data-bs-theme', saved);
            }
        })();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link id="hljsTheme" href="<?= $hljsHref ?>" rel="stylesheet">

    <style>
        :root[data-bs-theme="dark"] {
            --app-bg: #121316;
            --card-bg: #1c1e24;
            --card-border: rgba(255, 255, 255, 0.08);
            --card-hover-border: rgba(255, 255, 255, 0.22);
            --input-bg: #22252c;
            --code-bg: #0d0e11;
            --progress-bg: #2b303b;
            --sidebar-hover: rgba(255, 255, 255, 0.06);
            --pinned-bg: rgba(255, 193, 7, 0.05);
        }
        :root[data-bs-theme="light"] {
            --app-bg: #f4f6f9;
            --card-bg: #ffffff;
            --card-border: rgba(15, 23, 42, 0.10);
            --card-hover-border: rgba(15, 23, 42, 0.24);
            --input-bg: #ffffff;
            --code-bg: #f8fafc;
            --progress-bg: #e2e8f0;
            --sidebar-hover: rgba(15, 23, 42, 0.05);
            --pinned-bg: rgba(255, 193, 7, 0.10);
        }
        body {
            background-color: var(--app-bg);
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            height: 100dvh;
            overflow: hidden;
            transition: background-color 0.2s ease;
        }
        .chat-container { max-width: 840px; margin: 0 auto; width: 100%; }

        .model-select {
            max-width: 145px;
            text-overflow: ellipsis;
        }
        @media (min-width: 576px) {
            .model-select { max-width: 230px; }
        }
        @media (min-width: 768px) {
            .model-select { max-width: 280px; }
        }

        .exchange-card {
            background-color: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 14px;
            transition: all 0.2s ease;
        }
        .exchange-card.collapsed-view {
            padding: 10px 16px !important;
            cursor: pointer;
            opacity: 0.82;
        }
        .exchange-card.collapsed-view:hover {
            opacity: 1;
            border-color: var(--card-hover-border);
        }
        .exchange-card.collapsed-view .card-full-body { display: none !important; }
        .exchange-card:not(.collapsed-view) .card-collapsed-header { display: none !important; }

        .prompt-box {
            background-color: var(--input-bg);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            padding: 8px 12px;
        }
        .prompt-box:focus-within {
            border-color: #0d6efd;
            box-shadow: 0 0 0 2px rgba(13, 110, 253, 0.25);
        }
        .prompt-box textarea {
            background: transparent;
            border: none;
            outline: none;
            resize: none;
            color: var(--bs-body-color);
            max-height: 150px;
        }
        .prompt-box textarea::placeholder {
            color: var(--bs-secondary-color);
        }
        .command-pills { overflow-x: auto; white-space: nowrap; scrollbar-width: none; }
        .command-pills::-webkit-scrollbar { display: none; }
        .markdown-body pre {
            background: var(--code-bg);
            padding: 12px;
            border-radius: 8px;
            border: 1px solid var(--card-border);
            overflow-x: auto;
        }
        .markdown-body pre { position: relative; padding-top: 34px; }
        .code-copy-btn { position: absolute; top: 6px; right: 6px; z-index: 2; font-size: 0.72rem; padding: 2px 8px; border-radius: 6px; background: rgba(33, 38, 45, 0.9); color: #c9d1d9; border: 1px solid rgba(255, 255, 255, 0.14); cursor: pointer; }
        .code-copy-btn:hover { background: #30363d; color: #fff; }
        .markdown-body img, .markdown-body video { max-width: 100%; max-height: 540px; border-radius: 12px; margin: 8px 0; display: block; border: 1px solid rgba(255,255,255,0.12); }

        /* === PERSONNALISATION UI 2030 === */
        :root {
            --ui-chat-width: 840px;
            --ui-font-size: 0.9rem;
            --ui-accent: #0d6efd;
            --ui-user-bg: transparent;
            --ui-ai-bg: transparent;
        }
        .chat-container { max-width: var(--ui-chat-width) !important; }
        .user-prompt-text, .ai-response-body { font-size: var(--ui-font-size) !important; }
        #sendBtn.btn-primary { background-color: var(--ui-accent) !important; border-color: var(--ui-accent) !important; }

        /* Vibes / Presets */
        body[data-ui-vibe="oled"] { background-color: #000000 !important; }
        body[data-ui-vibe="oled"] .exchange-card,
        body[data-ui-vibe="oled"] .prompt-box,
        body[data-ui-vibe="oled"] header,
        body[data-ui-vibe="oled"] footer { background-color: #070709 !important; border-color: rgba(255,255,255,0.1) !important; }

        body[data-ui-vibe="glass"] {
            background: radial-gradient(circle at 15% 15%, rgba(56, 189, 248, 0.14), transparent 45%),
                        radial-gradient(circle at 85% 80%, rgba(168, 85, 247, 0.15), transparent 48%),
                        #0b0e17 !important;
        }
        body[data-ui-vibe="glass"] .exchange-card,
        body[data-ui-vibe="glass"] .prompt-box {
            background: rgba(24, 29, 44, 0.58) !important;
            backdrop-filter: blur(16px) saturate(140%);
            -webkit-backdrop-filter: blur(16px) saturate(140%);
            border: 1px solid rgba(255,255,255,0.14) !important;
        }

        body[data-ui-vibe="cyber"] {
            background: radial-gradient(circle at 50% 0%, rgba(0, 240, 255, 0.1), transparent 50%), #070812 !important;
        }
        body[data-ui-vibe="cyber"] .exchange-card {
            background: rgba(13, 17, 32, 0.9) !important;
            border: 1px solid rgba(0, 240, 255, 0.24) !important;
            box-shadow: 0 0 18px rgba(0, 240, 255, 0.06) !important;
        }

        body[data-ui-vibe="terminal"] { background-color: #050a06 !important; font-family: ui-monospace, SFMono-Regular, Consolas, monospace !important; }
        body[data-ui-vibe="terminal"] .exchange-card,
        body[data-ui-vibe="terminal"] .prompt-box {
            background-color: #08120a !important;
            border: 1px solid rgba(34, 197, 94, 0.32) !important;
        }

        /* Couleurs personnalisées des messages */
        .msg-user-block { border-radius: 12px; padding: 10px 12px; background: var(--ui-user-bg); transition: background .2s; }
        .msg-ai-block { border-radius: 12px; padding: 10px 12px; background: var(--ui-ai-bg); transition: background .2s; }

        /* Mode Bulles (Messenger / WhatsApp) */
        body[data-ui-layout="bubbles"] .exchange-card {
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
            padding: 4px 0 !important;
        }
        body[data-ui-layout="bubbles"] .exchange-card.collapsed-view {
            background: var(--card-bg) !important;
            border: 1px solid var(--card-border) !important;
            padding: 10px 16px !important;
        }
        body[data-ui-layout="bubbles"] .card-full-body {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        body[data-ui-layout="bubbles"] .msg-user-block {
            border: 1px solid rgba(255,255,255,0.12) !important;
            border-bottom: 1px solid rgba(255,255,255,0.12) !important;
            margin-bottom: 0 !important;
            max-width: 85%;
            background: var(--ui-user-bg, rgba(31, 58, 95, 0.72));
        }
        body[data-ui-layout="bubbles"] .msg-ai-block {
            border: 1px solid rgba(255,255,255,0.09);
            max-width: 92%;
            background: var(--ui-ai-bg, rgba(28, 30, 36, 0.92));
        }

        /* Alignements indépendants Gauche / Droite */
        body[data-ui-user-align="right"] .msg-user-block {
            margin-left: auto;
            text-align: right;
        }
        body[data-ui-user-align="right"] .msg-user-row {
            flex-direction: row-reverse;
        }
        body[data-ui-user-align="right"] .msg-user-meta,
        body[data-ui-user-align="right"] .msg-user-actions {
            justify-content: flex-end !important;
        }
        body[data-ui-ai-align="right"] .msg-ai-block {
            margin-left: auto;
        }
        body[data-ui-ai-align="right"] .msg-ai-row {
            flex-direction: row-reverse;
        }
        body[data-ui-ai-align="right"] .ai-response-body {
            text-align: right;
        }
        body[data-ui-ai-align="right"] .ai-response-body pre {
            text-align: left;
        }

        /* Toggles d'affichage */
        body[data-show-copy-user="0"] .btn-copy-user { display: none !important; }
        body[data-show-copy-ai="0"] .btn-copy-ai { display: none !important; }
        body[data-show-copy-code="0"] .code-copy-btn { display: none !important; }
        body[data-show-dates="0"] .user-msg-time,
        body[data-show-dates="0"] .ai-msg-time { display: none !important; }
        body[data-show-tokens="0"] .ai-cost-label { display: none !important; }
        body[data-show-pills="0"] .command-pills { display: none !important; }
        body[data-show-voice="0"] #voiceMicBtn,
        body[data-show-voice="0"] .btn-speak-ai { display: none !important; }
        body[data-show-actions="0"] .btn-reuse-prompt,
        body[data-show-actions="0"] .btn-regen-ai { display: none !important; }
        body[data-ui-focus="1"] .command-pills,
        body[data-ui-focus="1"] .user-msg-time,
        body[data-ui-focus="1"] .ai-msg-time,
        body[data-ui-focus="1"] .ai-cost-label { display: none !important; }

        /* Halo vivant 2030 autour de la barre de prompt pendant la génération */
        .prompt-glow-wrap { position: relative; border-radius: 22px; padding: 2px; transition: box-shadow .3s ease; }
        .prompt-glow-wrap::before {
            content: "";
            position: absolute;
            inset: 0;
            border-radius: 22px;
            padding: 2px;
            opacity: 0;
            transition: opacity .35s ease;
            pointer-events: none;
            background-size: 300% 300%;
        }
        .prompt-glow-wrap.is-generating::before {
            opacity: 1;
            animation: uiGlowFlow 2.6s linear infinite;
        }
        body[data-ui-glow="none"] .prompt-glow-wrap.is-generating::before { opacity: 0 !important; }
        body[data-ui-glow="apple"] .prompt-glow-wrap.is-generating::before {
            background-image: linear-gradient(115deg, #ff2e93, #a855f7, #3b82f6, #06b6d4, #ff9f0a, #ff2e93);
        }
        body[data-ui-glow="apple"] .prompt-glow-wrap.is-generating {
            box-shadow: 0 0 24px rgba(168, 85, 247, 0.35), 0 0 12px rgba(59, 130, 246, 0.25);
        }
        body[data-ui-glow="cyber"] .prompt-glow-wrap.is-generating::before {
            background-image: linear-gradient(115deg, #00f5ff, #ff00c8, #7000ff, #00f5ff);
        }
        body[data-ui-glow="cyber"] .prompt-glow-wrap.is-generating {
            box-shadow: 0 0 26px rgba(0, 245, 255, 0.35), 0 0 14px rgba(255, 0, 200, 0.28);
        }
        body[data-ui-glow="aurora"] .prompt-glow-wrap.is-generating::before {
            background-image: linear-gradient(115deg, #10b981, #06b6d4, #3b82f6, #8b5cf6, #10b981);
        }
        body[data-ui-glow="aurora"] .prompt-glow-wrap.is-generating {
            box-shadow: 0 0 24px rgba(16, 185, 129, 0.32), 0 0 14px rgba(6, 182, 212, 0.26);
        }
        body[data-ui-glow="sunset"] .prompt-glow-wrap.is-generating::before {
            background-image: linear-gradient(115deg, #f97316, #ec4899, #eab308, #f43f5e, #f97316);
        }
        body[data-ui-glow="sunset"] .prompt-glow-wrap.is-generating {
            box-shadow: 0 0 24px rgba(249, 115, 22, 0.32), 0 0 14px rgba(236, 72, 153, 0.28);
        }
        body[data-ui-glow="accent"] .prompt-glow-wrap.is-generating::before {
            background-image: linear-gradient(115deg, var(--ui-accent), #ffffff66, var(--ui-accent));
        }
        body[data-ui-glow="accent"] .prompt-glow-wrap.is-generating {
            box-shadow: 0 0 22px color-mix(in srgb, var(--ui-accent) 45%, transparent);
        }
        .prompt-glow-wrap > .prompt-box { position: relative; z-index: 1; }
        @keyframes uiGlowFlow {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }
        #voiceMicBtn.is-listening { color: #ef4444 !important; animation: micPulse 1s infinite; }
        @keyframes micPulse { 0%,100% { transform: scale(1); } 50% { transform: scale(1.18); } }
        .ui-swatch { width: 24px; height: 24px; border-radius: 50%; border: 2px solid rgba(255,255,255,0.22); cursor: pointer; display: inline-block; transition: transform .15s; }
        .ui-swatch:hover { transform: scale(1.15); border-color: #fff; }
        .markdown-body p:last-child { margin-bottom: 0; }

        .conv-item {
            transition: background-color 0.15s ease;
        }
        .conv-item:hover, .conv-item.active-conv {
            background-color: var(--sidebar-hover) !important;
        }
        .conv-item .conv-actions {
            opacity: 0.65;
            transition: opacity 0.15s ease;
        }
        .conv-item:hover .conv-actions {
            opacity: 1;
        }
        .conv-item[data-pinned="1"] {
            border-left: 2px solid #ffc107 !important;
            background-color: var(--pinned-bg) !important;
        }
    </style>
</head>
<body class="d-flex flex-column">

    <!-- HEADER COCKPIT RESPONSIVE -->
    <header class="border-bottom border-secondary border-opacity-25 bg-body px-2 px-md-3 py-2 d-flex align-items-center justify-content-between gap-2 flex-nowrap">

        <!-- Partie Gauche : Menu Historique + Logo + Modèle + Bouton Nouveau -->
        <div class="d-flex align-items-center gap-1 gap-sm-2 min-w-0 flex-grow-1">
            <button class="btn btn-sm btn-outline-secondary border-0 flex-shrink-0" data-bs-toggle="offcanvas" data-bs-target="#sidebarHistory" title="<?= htmlspecialchars(I18n::t('chat_history')) ?>">
                <i class="bi bi-layout-sidebar fs-5"></i>
            </button>

            <span class="fw-bold d-none d-lg-inline me-1 flex-shrink-0">Vanill-<span class="text-primary">IA</span> <span class="fw-normal text-body-secondary">Chat</span></span>

            <select id="modelSelector" class="form-select form-select-sm bg-body-tertiary border-secondary border-opacity-25 fw-medium model-select">
                <?php foreach ($models as $m): ?>
                    <option value="<?= (int)$m['id'] ?>" <?= $m['is_default'] ? 'selected' : '' ?>>
                        ✦ <?= htmlspecialchars($m['display_name']) ?><?= ($m['min_role'] ?? 'user') === 'admin' ? ' [Admin]' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button class="btn btn-sm btn-outline-primary border-0 flex-shrink-0 px-2" onclick="startNewConversation()" title="<?= htmlspecialchars(I18n::t('chat_new_tooltip')) ?>">
                <i class="bi bi-plus-lg"></i> <span class="d-none d-sm-inline"><?= htmlspecialchars(I18n::t('chat_new')) ?></span>
            </button>
        </div>

        <!-- Partie Droite : Jauge Quota + Langue + Thème + Actions -->
        <div class="d-flex align-items-center gap-1 gap-sm-2 flex-shrink-0">

            <!-- Jauge Quota en % -->
            <div class="d-flex flex-column text-end me-1 px-2 py-1 rounded" role="button" onclick="openMyUsageModal()" title="<?= htmlspecialchars(I18n::t('chat_quota_tooltip')) ?>">
                <div class="d-flex align-items-center gap-1 justify-content-end">
                    <i class="bi bi-bar-chart-line text-primary small"></i>
                    <span class="small text-body-secondary d-none d-sm-inline" style="font-size: 0.75rem;"><?= htmlspecialchars(I18n::t('chat_quota')) ?></span>
                    <span id="quotaText" class="small fw-bold" style="font-size: 0.8rem;"><?= $pctQuota ?> %</span>
                </div>
                <div class="progress mt-1" style="height: 4px; width: 65px; background-color: var(--progress-bg);">
                    <div id="quotaBar" class="progress-bar <?= $barColor ?>" style="width: <?= $pctQuota ?>%"></div>
                </div>
            </div>

            <!-- Sélecteur Langue FR / EN + Switch Thème (Desktop & Tablet) -->
            <div class="d-none d-md-flex align-items-center gap-1 me-1">
                <div class="btn-group btn-group-sm" role="group" aria-label="Language">
                    <button type="button" class="btn <?= $lang === 'fr' ? 'btn-primary' : 'btn-outline-secondary' ?> py-0 px-2" style="font-size: 0.75rem;" onclick="switchLanguage('fr')">FR</button>
                    <button type="button" class="btn <?= $lang === 'en' ? 'btn-primary' : 'btn-outline-secondary' ?> py-0 px-2" style="font-size: 0.75rem;" onclick="switchLanguage('en')">EN</button>
                </div>
                <button type="button" id="themeToggleBtn" class="btn btn-sm btn-outline-secondary border-0 rounded-circle" onclick="toggleTheme()" title="<?= htmlspecialchars(I18n::t('theme_toggle_title')) ?>">
                    <i class="bi <?= $theme === 'dark' ? 'bi-sun-fill' : 'bi-moon-stars-fill' ?> fs-6"></i>
                </button>
            </div>

            <!-- Boutons Desktop -->
            <div class="d-none d-md-flex align-items-center gap-1">
                <button class="btn btn-sm btn-outline-primary border-0 rounded-circle" onclick="openUiCustomModal()" title="Apparence & Personnalisation UI">
                    <i class="bi bi-palette2 fs-5"></i>
                </button>

                <button class="btn btn-sm btn-outline-warning border-0 rounded-circle text-warning" onclick="openConvPromptModal()" title="<?= htmlspecialchars(I18n::t('chat_conv_prompt_title')) ?>">
                    <i class="bi bi-sliders2-vertical fs-5"></i>
                </button>

                <button id="exportConvBtnDesktop" class="btn btn-sm btn-outline-secondary border-0 rounded-circle d-none" onclick="exportCurrentConversation()" title="<?= htmlspecialchars(I18n::t('chat_export_md_title')) ?>">
                    <i class="bi bi-download fs-5"></i>
                </button>

                <button class="btn btn-sm btn-outline-secondary border-0 rounded-circle" onclick="openMemoriesModal()" title="<?= htmlspecialchars(I18n::t('chat_memories_title')) ?>">
                    <i class="bi bi-bookmark-heart fs-5"></i>
                </button>

                <?php if ($user['role'] === 'admin'): ?>
                    <a href="<?= htmlspecialchars(\VanillIA\Core\Router::url('/admin')) ?>" class="btn btn-sm btn-outline-info border-0 rounded-circle" title="<?= htmlspecialchars(I18n::t('chat_admin_title')) ?>">
                        <i class="bi bi-gear-wide-connected fs-5"></i>
                    </a>
                <?php endif; ?>

                <a href="<?= htmlspecialchars(\VanillIA\Core\Router::url('/logout')) ?>" class="btn btn-sm btn-outline-danger border-0 rounded-circle" title="<?= htmlspecialchars(I18n::t('chat_logout')) ?>">
                    <i class="bi bi-power fs-5"></i>
                </a>
            </div>

            <!-- Menu Déroulant Mobile -->
            <div class="dropdown d-md-none">
                <button class="btn btn-sm btn-outline-secondary border-0 px-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-three-dots-vertical fs-5"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-lg small">
                    <li class="px-3 py-2 d-flex align-items-center justify-content-between gap-2">
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn <?= $lang === 'fr' ? 'btn-primary' : 'btn-outline-secondary' ?>" onclick="switchLanguage('fr')">FR</button>
                            <button type="button" class="btn <?= $lang === 'en' ? 'btn-primary' : 'btn-outline-secondary' ?>" onclick="switchLanguage('en')">EN</button>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleTheme()" title="<?= htmlspecialchars(I18n::t('theme_toggle_title')) ?>">
                            <i class="bi <?= $theme === 'dark' ? 'bi-sun-fill' : 'bi-moon-stars-fill' ?>" id="themeToggleIconMobile"></i>
                        </button>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <button class="dropdown-item py-2" onclick="openUiCustomModal()">
                            <i class="bi bi-palette2 text-primary me-2"></i>Apparence &amp; UI
                        </button>
                    </li>
                    <li>
                        <button class="dropdown-item py-2" onclick="openMyUsageModal()">
                            <i class="bi bi-bar-chart-line text-info me-2"></i><?= htmlspecialchars(I18n::t('chat_my_usage')) ?>
                        </button>
                    </li>
                    <li>
                        <button class="dropdown-item py-2" onclick="openConvPromptModal()">
                            <i class="bi bi-sliders2-vertical text-warning me-2"></i><?= htmlspecialchars(I18n::t('chat_conv_prompt_menu')) ?>
                        </button>
                    </li>
                    <li>
                        <button class="dropdown-item py-2" onclick="openMemoriesModal()">
                            <i class="bi bi-bookmark-heart text-primary me-2"></i><?= htmlspecialchars(I18n::t('chat_memories_title')) ?>
                        </button>
                    </li>
                    <li id="exportConvBtnMobile" class="d-none">
                        <button class="dropdown-item py-2" onclick="exportCurrentConversation()">
                            <i class="bi bi-download text-success me-2"></i><?= htmlspecialchars(I18n::t('chat_export_md_menu')) ?>
                        </button>
                    </li>
                    <?php if ($user['role'] === 'admin'): ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item text-info py-2" href="<?= htmlspecialchars(\VanillIA\Core\Router::url('/admin')) ?>">
                                <i class="bi bi-gear-wide-connected me-2"></i><?= htmlspecialchars(I18n::t('chat_admin_title')) ?>
                            </a>
                        </li>
                    <?php endif; ?>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <a class="dropdown-item text-danger py-2" href="<?= htmlspecialchars(\VanillIA\Core\Router::url('/logout')) ?>">
                            <i class="bi bi-power me-2"></i><?= htmlspecialchars(I18n::t('chat_logout')) ?>
                        </a>
                    </li>
                </ul>
            </div>

        </div>
    </header>

    <!-- SIDEBAR OFFCANVAS -->
    <div class="offcanvas offcanvas-start bg-body" tabindex="-1" id="sidebarHistory" style="width: 320px;">
        <div class="offcanvas-header border-bottom border-secondary border-opacity-25">
            <h6 class="offcanvas-title fw-bold mb-0">Vanill-<span class="text-primary">IA</span> Chat — <?= htmlspecialchars(I18n::t('chat_conversations')) ?></h6>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column p-2">
            <button class="btn btn-primary btn-sm w-100 mb-3 fw-semibold py-2" onclick="startNewConversation()" data-bs-dismiss="offcanvas">
                <i class="bi bi-plus-circle me-1"></i> <?= htmlspecialchars(I18n::t('chat_new_full')) ?>
            </button>
            <div id="conversationList" class="list-group list-group-flush flex-grow-1 overflow-y-auto gap-1">
                <?php foreach ($conversations as $conv):
                    $isPinned = (int)($conv['is_pinned'] ?? 0) === 1;
                ?>
                    <div class="list-group-item list-group-item-action bg-transparent border-0 rounded d-flex justify-content-between align-items-center py-2 px-2 conv-item"
                         data-id="<?= htmlspecialchars($conv['id']) ?>"
                         data-pinned="<?= $isPinned ? '1' : '0' ?>"
                         data-updated="<?= htmlspecialchars($conv['updated_at'] ?? '') ?>">
                        <div class="d-flex align-items-center text-truncate flex-grow-1 min-w-0 me-1 conv-main-area"
                             role="button"
                             onclick="loadConversation('<?= htmlspecialchars($conv['id']) ?>')"
                             ondblclick="startRenameConversation('<?= htmlspecialchars($conv['id']) ?>', event)">
                            <i class="bi <?= $isPinned ? 'bi-pin-angle-fill text-warning' : 'bi-chat-left-text text-body-secondary' ?> me-2 flex-shrink-0 conv-icon"></i>
                            <span class="text-truncate small conv-title-text" title="<?= htmlspecialchars($conv['title']) ?>"><?= htmlspecialchars($conv['title']) ?></span>
                        </div>
                        <div class="d-flex align-items-center gap-1 flex-shrink-0 conv-actions">
                            <button class="btn btn-sm btn-link p-0 px-1 <?= $isPinned ? 'text-warning' : 'text-body-secondary' ?> conv-pin-btn"
                                    onclick="togglePinConversation('<?= htmlspecialchars($conv['id']) ?>', event)"
                                    title="<?= htmlspecialchars($isPinned ? I18n::t('chat_unpin') : I18n::t('chat_pin')) ?>">
                                <i class="bi <?= $isPinned ? 'bi-pin-fill' : 'bi-pin-angle' ?> small"></i>
                            </button>
                            <button class="btn btn-sm btn-link text-body-secondary p-0 px-1"
                                    onclick="startRenameConversation('<?= htmlspecialchars($conv['id']) ?>', event)"
                                    title="<?= htmlspecialchars(I18n::t('chat_rename')) ?>">
                                <i class="bi bi-pencil small"></i>
                            </button>
                            <button class="btn btn-sm btn-link text-body-secondary p-0 px-1"
                                    onclick="deleteConversation('<?= htmlspecialchars($conv['id']) ?>', event)"
                                    title="<?= htmlspecialchars(I18n::t('chat_delete')) ?>">
                                <i class="bi bi-trash3 small"></i>
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="border-top border-secondary border-opacity-25 pt-2 mt-2 small text-body-secondary d-flex justify-content-between px-2">
                <span><i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($user['display_name']) ?></span>
                <span class="badge bg-secondary bg-opacity-25 text-body"><?= htmlspecialchars(strtoupper($user['role'])) ?></span>
            </div>
        </div>
    </div>

    <!-- ZONE CENTRALE -->
    <main id="chatMain" class="flex-grow-1 overflow-y-auto px-2 px-sm-3 py-4">
        <div id="cardsContainer" class="chat-container d-flex flex-column gap-3">
            <div id="welcomeScreen" class="text-center my-5 py-4 px-2">
                <h2 class="fw-bold mb-2"><?= htmlspecialchars(I18n::t('chat_welcome_hello', ['name' => explode(' ', $user['display_name'])[0]])) ?></h2>
                <p class="text-body-secondary small"><?= htmlspecialchars(I18n::t('chat_welcome_sub')) ?></p>
            </div>
        </div>
    </main>

    <!-- FOOTER -->
    <footer class="p-2 p-sm-3 chat-container">
        <div id="attachmentPreview" class="d-flex flex-wrap gap-2 mb-2 d-none"></div>

        <div class="command-pills d-flex gap-2 mb-2 pb-1">
            <button class="btn btn-sm btn-outline-secondary rounded-pill py-1 px-3 border-opacity-25 text-nowrap small" onclick="injectPrompt(I18N.chat_pill_summarize_prompt)">
                <i class="bi bi-text-paragraph text-warning me-1"></i> <?= htmlspecialchars(I18n::t('chat_pill_summarize')) ?>
            </button>
            <button class="btn btn-sm btn-outline-secondary rounded-pill py-1 px-3 border-opacity-25 text-nowrap small" onclick="injectPrompt(I18N.chat_pill_debug_prompt)">
                <i class="bi bi-bug text-danger me-1"></i> <?= htmlspecialchars(I18n::t('chat_pill_debug')) ?>
            </button>
            <button class="btn btn-sm btn-outline-secondary rounded-pill py-1 px-3 border-opacity-25 text-nowrap small" onclick="injectPrompt(I18N.chat_pill_email_prompt)">
                <i class="bi bi-envelope text-info me-1"></i> <?= htmlspecialchars(I18n::t('chat_pill_email')) ?>
            </button>
            <button class="btn btn-sm btn-outline-secondary rounded-pill py-1 px-3 border-opacity-25 text-nowrap small" onclick="injectPrompt(I18N.chat_pill_table_prompt)">
                <i class="bi bi-table text-success me-1"></i> <?= htmlspecialchars(I18n::t('chat_pill_table')) ?>
            </button>
        </div>

        <div id="promptGlowWrap" class="prompt-glow-wrap">
        <div class="prompt-box d-flex align-items-end gap-2 shadow-sm">
            <input type="file" id="fileInput" class="d-none" multiple onchange="handleFileSelect(this.files)">
            <button class="btn btn-sm btn-link text-body-secondary p-1 border-0" onclick="document.getElementById('fileInput').click()" title="<?= htmlspecialchars(I18n::t('chat_attach_title')) ?>">
                <i class="bi bi-paperclip fs-5"></i>
            </button>
            <textarea id="promptInput" class="form-control form-control-sm" rows="1" placeholder="<?= htmlspecialchars(I18n::t('chat_input_placeholder')) ?>"></textarea>
            <button id="voiceMicBtn" type="button" class="btn btn-sm btn-link text-body-secondary p-1 border-0" onclick="toggleVoiceDictation()" title="Dictée vocale">
                <i class="bi bi-mic fs-5"></i>
            </button>
            <button id="clearPromptBtn" class="btn btn-sm btn-link text-body-secondary p-1 border-0 d-none" onclick="clearPromptInput()" title="<?= htmlspecialchars(I18n::t('chat_clear_title')) ?>">
                <i class="bi bi-x-circle fs-5"></i>
            </button>
            <button id="sendBtn" class="btn btn-primary btn-sm rounded-circle p-2 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 36px; height: 36px;" onclick="sendMessage()">
                <i class="bi bi-arrow-up-short fs-4"></i>
            </button>
        </div>
        </div>
    </footer>

    <!-- MODALE PERSONNALISATION UI 2030 -->
    <div class="modal fade" id="uiCustomModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-secondary border-opacity-25">
                <div class="modal-header border-secondary border-opacity-25">
                    <h6 class="modal-title fw-bold"><i class="bi bi-palette2 text-primary me-2"></i>Apparence &amp; Personnalisation UI</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body small d-flex flex-column gap-3">
                    <!-- 1. Vibes -->
                    <div>
                        <div class="fw-semibold text-body-secondary mb-2">Ambiance (Vibe en 1 clic)</div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-vibe-btn" data-vibe="default" onclick="setUiPref('vibe','default')">Classique</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-vibe-btn" data-vibe="oled" onclick="setUiPref('vibe','oled')">OLED Pure Black</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-vibe-btn" data-vibe="glass" onclick="setUiPref('vibe','glass')">Glass 2030</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-vibe-btn" data-vibe="cyber" onclick="setUiPref('vibe','cyber')">Cyber Neon</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-vibe-btn" data-vibe="terminal" onclick="setUiPref('vibe','terminal')">Terminal</button>
                        </div>
                    </div>

                    <!-- 2. Halo vivant -->
                    <div>
                        <div class="fw-semibold text-body-secondary mb-2">Halo animé pendant la génération</div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-glow-btn" data-glow="apple" onclick="setUiPref('glow','apple')">Apple Glow</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-glow-btn" data-glow="cyber" onclick="setUiPref('glow','cyber')">Cyber Cyan/Rose</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-glow-btn" data-glow="aurora" onclick="setUiPref('glow','aurora')">Aurora</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-glow-btn" data-glow="sunset" onclick="setUiPref('glow','sunset')">Sunset</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-glow-btn" data-glow="accent" onclick="setUiPref('glow','accent')">Accent Uni</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-glow-btn" data-glow="none" onclick="setUiPref('glow','none')">Désactivé</button>
                        </div>
                    </div>

                    <!-- 3. Disposition -->
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold text-body-secondary mb-1">Style d'affichage</label>
                            <select id="uiLayoutSel" class="form-select form-select-sm bg-body-tertiary" onchange="setUiPref('layout', this.value)">
                                <option value="cards">Cartes regroupées</option>
                                <option value="bubbles">Bulles de chat</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label fw-semibold text-body-secondary mb-1">Mes messages</label>
                            <select id="uiUserAlignSel" class="form-select form-select-sm bg-body-tertiary" onchange="setUiPref('userAlign', this.value)">
                                <option value="left">À gauche</option>
                                <option value="right">À droite</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label fw-semibold text-body-secondary mb-1">Messages IA</label>
                            <select id="uiAiAlignSel" class="form-select form-select-sm bg-body-tertiary" onchange="setUiPref('aiAlign', this.value)">
                                <option value="left">À gauche</option>
                                <option value="right">À droite</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold text-body-secondary mb-1">Largeur de lecture</label>
                            <select id="uiWidthSel" class="form-select form-select-sm bg-body-tertiary" onchange="setUiPref('chatWidth', this.value)">
                                <option value="720px">Compact (720px)</option>
                                <option value="840px">Standard (840px)</option>
                                <option value="1100px">Large (1100px)</option>
                                <option value="100%">Plein écran</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold text-body-secondary mb-1">Taille du texte</label>
                            <select id="uiFontSel" class="form-select form-select-sm bg-body-tertiary" onchange="setUiPref('fontSize', this.value)">
                                <option value="0.82rem">Petite</option>
                                <option value="0.9rem">Normale</option>
                                <option value="1.05rem">Grande</option>
                            </select>
                        </div>
                    </div>

                    <!-- 4. Couleurs -->
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="fw-semibold text-body-secondary mb-1">Couleur de mes messages</div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="ui-swatch" style="background:transparent" title="Défaut" onclick="setUiPref('userBg','')"></span>
                                <span class="ui-swatch" style="background:#1e3a5f" onclick="setUiPref('userBg','#1e3a5f')"></span>
                                <span class="ui-swatch" style="background:#144335" onclick="setUiPref('userBg','#144335')"></span>
                                <span class="ui-swatch" style="background:#3b1f5e" onclick="setUiPref('userBg','#3b1f5e')"></span>
                                <span class="ui-swatch" style="background:#4a2511" onclick="setUiPref('userBg','#4a2511')"></span>
                                <input type="color" id="uiUserBgPicker" class="form-control form-control-color form-control-sm" value="#1e3a5f" oninput="setUiPref('userBg', this.value)">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="fw-semibold text-body-secondary mb-1">Couleur des messages IA</div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="ui-swatch" style="background:transparent" title="Défaut" onclick="setUiPref('aiBg','')"></span>
                                <span class="ui-swatch" style="background:#1c1e24" onclick="setUiPref('aiBg','#1c1e24')"></span>
                                <span class="ui-swatch" style="background:#111827" onclick="setUiPref('aiBg','#111827')"></span>
                                <span class="ui-swatch" style="background:#1b1629" onclick="setUiPref('aiBg','#1b1629')"></span>
                                <span class="ui-swatch" style="background:#0f2421" onclick="setUiPref('aiBg','#0f2421')"></span>
                                <input type="color" id="uiAiBgPicker" class="form-control form-control-color form-control-sm" value="#1c1e24" oninput="setUiPref('aiBg', this.value)">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="fw-semibold text-body-secondary mb-1">Couleur d'accent</div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="ui-swatch" style="background:#0d6efd" onclick="setUiPref('accent','#0d6efd')"></span>
                                <span class="ui-swatch" style="background:#8b5cf6" onclick="setUiPref('accent','#8b5cf6')"></span>
                                <span class="ui-swatch" style="background:#10b981" onclick="setUiPref('accent','#10b981')"></span>
                                <span class="ui-swatch" style="background:#f97316" onclick="setUiPref('accent','#f97316')"></span>
                                <span class="ui-swatch" style="background:#ec4899" onclick="setUiPref('accent','#ec4899')"></span>
                                <input type="color" id="uiAccentPicker" class="form-control form-control-color form-control-sm" value="#0d6efd" oninput="setUiPref('accent', this.value)">
                            </div>
                        </div>
                    </div>

                    <!-- 5. Interrupteurs -->
                    <div class="row g-2 pt-2 border-top border-secondary border-opacity-25">
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowCopyUser" onchange="setUiPref('showCopyUser', this.checked)"><label class="form-check-label" for="uiShowCopyUser">Copier mes messages</label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowCopyAi" onchange="setUiPref('showCopyAi', this.checked)"><label class="form-check-label" for="uiShowCopyAi">Copier réponses IA</label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowCopyCode" onchange="setUiPref('showCopyCode', this.checked)"><label class="form-check-label" for="uiShowCopyCode">Copier blocs de code</label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiAutoCollapse" onchange="setUiPref('autoCollapse', this.checked)"><label class="form-check-label" for="uiAutoCollapse">Repli auto des échanges</label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowDates" onchange="setUiPref('showDates', this.checked)"><label class="form-check-label" for="uiShowDates">Afficher dates / heures</label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowTokens" onchange="setUiPref('showTokens', this.checked)"><label class="form-check-label" for="uiShowTokens">Afficher tokens</label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowPills" onchange="setUiPref('showPills', this.checked)"><label class="form-check-label" for="uiShowPills">Pilules rapides</label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowVoice" onchange="setUiPref('showVoice', this.checked)"><label class="form-check-label" for="uiShowVoice">Mode vocal (🎤 / 🔊)</label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowActions" onchange="setUiPref('showActions', this.checked)"><label class="form-check-label" for="uiShowActions">Régénérer 🔄 / Réutiliser ✏️</label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiFocusMode" onchange="setUiPref('focusMode', this.checked)"><label class="form-check-label" for="uiFocusMode">Mode Focus / Zen</label></div></div>
                    </div>
                </div>
                <div class="modal-footer border-secondary border-opacity-25 justify-content-between">
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="resetUiPrefs()"><i class="bi bi-arrow-counterclockwise me-1"></i>Réinitialiser</button>
                    <button type="button" class="btn btn-sm btn-primary" data-bs-dismiss="modal">Fermer</button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODALE MA CONSOMMATION & QUOTA MENSUEL -->
    <div class="modal fade" id="myUsageModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-secondary border-opacity-25">
                <div class="modal-header border-secondary border-opacity-25">
                    <h6 class="modal-title fw-bold"><i class="bi bi-bar-chart-line text-primary me-2"></i><?= htmlspecialchars(I18n::t('modal_usage_title')) ?></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body small">
                    <div class="row g-2 mb-3">
                        <div class="col-sm-4">
                            <div class="p-3 rounded bg-body-tertiary border border-secondary border-opacity-25 h-100">
                                <div class="text-body-secondary" style="font-size: 0.75rem;"><?= htmlspecialchars(I18n::t('modal_usage_budget')) ?></div>
                                <div class="fs-6 fw-bold text-success mt-1"><span id="muBalance">...</span> / <span id="muLimit">...</span> EUR</div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="p-3 rounded bg-body-tertiary border border-secondary border-opacity-25 h-100">
                                <div class="text-body-secondary" style="font-size: 0.75rem;"><?= htmlspecialchars(I18n::t('modal_usage_last_reset')) ?></div>
                                <div class="fw-bold mt-1" id="muLastReset">...</div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="p-3 rounded bg-body-tertiary border border-secondary border-opacity-25 h-100">
                                <div class="text-body-secondary" style="font-size: 0.75rem;"><?= htmlspecialchars(I18n::t('modal_usage_next_reset')) ?></div>
                                <div class="fw-bold text-info mt-1" id="muNextReset">...</div>
                            </div>
                        </div>
                    </div>

                    <h6 class="fw-bold mb-2"><i class="bi bi-cpu text-info me-1"></i><?= htmlspecialchars(I18n::t('modal_usage_by_model')) ?></h6>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr class="text-body-secondary">
                                    <th><?= htmlspecialchars(I18n::t('col_model')) ?></th>
                                    <th><?= htmlspecialchars(I18n::t('col_requests')) ?></th>
                                    <th><?= htmlspecialchars(I18n::t('col_tokens_total')) ?></th>
                                    <th><?= htmlspecialchars(I18n::t('col_cost_eur')) ?></th>
                                </tr>
                            </thead>
                            <tbody id="muModelsBody"></tbody>
                        </table>
                    </div>

                    <h6 class="fw-bold mb-2"><i class="bi bi-calendar3 text-warning me-1"></i><?= htmlspecialchars(I18n::t('modal_usage_daily')) ?></h6>
                    <div class="table-responsive" style="max-height: 240px;">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr class="text-body-secondary">
                                    <th><?= htmlspecialchars(I18n::t('col_date')) ?></th>
                                    <th><?= htmlspecialchars(I18n::t('col_requests')) ?></th>
                                    <th><?= htmlspecialchars(I18n::t('col_tokens_in')) ?></th>
                                    <th><?= htmlspecialchars(I18n::t('col_tokens_out')) ?></th>
                                    <th><?= htmlspecialchars(I18n::t('col_tokens_total')) ?></th>
                                    <th><?= htmlspecialchars(I18n::t('col_cost_eur')) ?></th>
                                </tr>
                            </thead>
                            <tbody id="muDailyBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODALE PROMPT DE CONVERSATION PERSONNALISÉ -->
    <div class="modal fade" id="convPromptModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-secondary border-opacity-25">
                <div class="modal-header border-secondary border-opacity-25">
                    <h6 class="modal-title fw-bold"><i class="bi bi-sliders2-vertical text-warning me-2"></i><?= htmlspecialchars(I18n::t('modal_prompt_title')) ?></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-body-secondary mb-2"><?= htmlspecialchars(I18n::t('modal_prompt_desc')) ?></p>
                    <textarea id="convSystemPromptInput" class="form-control bg-body-tertiary border-secondary border-opacity-25 small mb-3" rows="4" placeholder="<?= htmlspecialchars(I18n::t('modal_prompt_placeholder')) ?>"></textarea>
                    <button class="btn btn-warning btn-sm w-100 fw-semibold" onclick="saveConversationPrompt()" data-bs-dismiss="modal"><?= htmlspecialchars(I18n::t('modal_prompt_apply')) ?></button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODALE DES SOUVENIRS -->
    <div class="modal fade" id="memoriesModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-secondary border-opacity-25">
                <div class="modal-header border-secondary border-opacity-25">
                    <h6 class="modal-title fw-bold"><i class="bi bi-bookmark-heart text-primary me-2"></i><?= htmlspecialchars(I18n::t('modal_memories_title')) ?></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-body-secondary mb-3"><?= htmlspecialchars(I18n::t('modal_memories_desc')) ?></p>
                    <div class="input-group input-group-sm mb-3">
                        <input type="text" id="newMemoryInput" class="form-control bg-body-tertiary border-secondary border-opacity-25" placeholder="<?= htmlspecialchars(I18n::t('modal_memories_placeholder')) ?>">
                        <button class="btn btn-primary" onclick="addManualMemory()"><?= htmlspecialchars(I18n::t('modal_memories_add')) ?></button>
                    </div>
                    <div id="memoriesList" class="d-flex flex-column gap-2" style="max-height: 300px; overflow-y: auto;"></div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/dompurify@3.0.9/dist/purify.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/@highlightjs/cdn-assets@11.9.0/highlight.min.js"></script>

    <script>
        const BASE_URL = <?= json_encode(\VanillIA\Core\Router::basePath()) ?>;
        const CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
        (function () {
            const origFetch = window.fetch.bind(window);
            window.fetch = function (input, init) {
                const opts = init ? Object.assign({}, init) : {};
                if ((opts.method || 'GET').toUpperCase() === 'POST') {
                    const hdrs = new Headers(opts.headers || {});
                    if (!hdrs.has('X-CSRF-Token')) hdrs.set('X-CSRF-Token', CSRF_TOKEN);
                    opts.headers = hdrs;
                }
                return origFetch(input, opts);
            };
        })();
        const I18N = <?= json_encode(I18n::all(), JSON_UNESCAPED_UNICODE) ?>;
        const CURRENT_LANG = <?= json_encode($lang) ?>;
        const LOCALE = CURRENT_LANG === 'en' ? 'en-US' : 'fr-FR';

        let currentConversationId = '';
        let currentConversationSystemPrompt = '';
        let pendingAttachments = [];
        let isStreaming = false;
        let activeAbortController = null;

        function syncThemeAssets(theme) {
            const iconDesktop = document.querySelector('#themeToggleBtn i');
            const iconMobile = document.getElementById('themeToggleIconMobile');
            const cls = theme === 'dark' ? 'bi bi-sun-fill fs-6' : 'bi bi-moon-stars-fill fs-6';
            if (iconDesktop) iconDesktop.className = cls;
            if (iconMobile) iconMobile.className = theme === 'dark' ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill';

            const hljsLink = document.getElementById('hljsTheme');
            if (hljsLink) {
                hljsLink.href = theme === 'light'
                    ? 'https://cdn.jsdelivr.net/npm/@highlightjs/cdn-assets@11.9.0/styles/github.min.css'
                    : 'https://cdn.jsdelivr.net/npm/@highlightjs/cdn-assets@11.9.0/styles/github-dark.min.css';
            }
        }
        syncThemeAssets(document.documentElement.getAttribute('data-bs-theme') || 'dark');

        async function toggleTheme() {
            const current = document.documentElement.getAttribute('data-bs-theme') || 'dark';
            const next = current === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-bs-theme', next);
            localStorage.setItem('vanillia_theme', next);
            document.cookie = `vanillia_theme=${next}; path=/; max-age=31536000; SameSite=Lax`;
            syncThemeAssets(next);
            if (typeof applyUiPrefs === 'function') applyUiPrefs();
            try {
                await fetch(`${BASE_URL}/api/preferences`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ theme: next })
                });
            } catch (e) {}
        }

        async function switchLanguage(lang) {
            document.cookie = `vanillia_lang=${lang}; path=/; max-age=31536000; SameSite=Lax`;
            try {
                await fetch(`${BASE_URL}/api/preferences`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ lang })
                });
            } catch (e) {}
            window.location.reload();
        }

        async function copyTextToClipboard(text) {
            if (navigator.clipboard && window.isSecureContext) {
                try {
                    await navigator.clipboard.writeText(text);
                    return true;
                } catch (e) {}
            }
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.top = '-9999px';
            ta.style.left = '-9999px';
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            ta.setSelectionRange(0, text.length);
            let ok = false;
            try { ok = document.execCommand('copy'); } catch (e) {}
            document.body.removeChild(ta);
            return ok;
        }

        function highlightCodeBlocks(container = document) {
            if (typeof hljs !== 'undefined' && typeof hljs.highlightElement === 'function') {
                container.querySelectorAll('pre code').forEach(el => {
                    try { hljs.highlightElement(el); } catch (e) {}
                });
            }
            container.querySelectorAll('pre').forEach(pre => {
                if (pre.querySelector('.code-copy-btn')) return;
                const codeEl = pre.querySelector('code');
                if (!codeEl) return;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'code-copy-btn';
                btn.innerHTML = `<i class="bi bi-copy me-1"></i>${escapeHtml(I18N.card_copy)}`;
                btn.onclick = async () => {
                    await copyTextToClipboard(codeEl.innerText);
                    btn.innerHTML = `<i class="bi bi-check2 text-success me-1"></i>${escapeHtml(I18N.card_copied)}`;
                    setTimeout(() => { btn.innerHTML = `<i class="bi bi-copy me-1"></i>${escapeHtml(I18N.card_copy)}`; }, 1600);
                };
                pre.appendChild(btn);
            });
        }

        function formatMessageDateTime(rawDate) {
            if (!rawDate) return '';
            const normalized = String(rawDate).replace(' ', 'T');
            const d = new Date(normalized);
            if (isNaN(d.getTime())) return String(rawDate);
            const pad = n => String(n).padStart(2, '0');
            if (CURRENT_LANG === 'en') {
                return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
            }
            return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${I18N.date_at} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
        }

        function nowSqlString() {
            const d = new Date();
            const pad = n => String(n).padStart(2, '0');
            return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
        }

        const tx = document.getElementById('promptInput');
        const clearBtn = document.getElementById('clearPromptBtn');

        function updateClearButtonVisibility() {
            if (tx.value.length > 0) {
                clearBtn.classList.remove('d-none');
            } else {
                clearBtn.classList.add('d-none');
            }
        }

        function clearPromptInput() {
            tx.value = '';
            tx.style.height = 'auto';
            updateClearButtonVisibility();
            tx.focus();
        }

        tx.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = (this.scrollHeight) + 'px';
            updateClearButtonVisibility();
        });
        tx.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });

        window.addEventListener('dragover', e => e.preventDefault());
        window.addEventListener('drop', e => {
            e.preventDefault();
            if (e.dataTransfer.files.length) handleFileSelect(e.dataTransfer.files);
        });

        function toggleExportButtons(show) {
            const btnDesk = document.getElementById('exportConvBtnDesktop');
            const btnMob  = document.getElementById('exportConvBtnMobile');
            if (show) {
                btnDesk?.classList.remove('d-none');
                btnMob?.classList.remove('d-none');
            } else {
                btnDesk?.classList.add('d-none');
                btnMob?.classList.add('d-none');
            }
        }

        async function openMyUsageModal() {
            const modal = new bootstrap.Modal(document.getElementById('myUsageModal'));
            modal.show();

            document.getElementById('muDailyBody').innerHTML = `<tr><td colspan="6" class="text-center text-body-secondary">${escapeHtml(I18N.modal_usage_loading)}</td></tr>`;
            document.getElementById('muModelsBody').innerHTML = `<tr><td colspan="4" class="text-center text-body-secondary">${escapeHtml(I18N.modal_usage_loading)}</td></tr>`;

            const res = await fetch(`${BASE_URL}/api/quota/usage`);
            const data = await res.json();
            if (!res.ok) return;

            document.getElementById('muBalance').textContent = data.user.balance_eur;
            document.getElementById('muLimit').textContent = data.user.limit_eur;
            document.getElementById('muLastReset').textContent = data.user.last_refill_at;
            document.getElementById('muNextReset').textContent = data.user.next_refill_at
                ? `${data.user.next_refill_at} (J-${data.user.days_until_reset})`
                : I18N.modal_usage_manual_only;

            const mBody = document.getElementById('muModelsBody');
            if (!data.by_model || data.by_model.length === 0) {
                mBody.innerHTML = `<tr><td colspan="4" class="text-center text-body-secondary">${escapeHtml(I18N.modal_usage_none_30d)}</td></tr>`;
            } else {
                mBody.innerHTML = data.by_model.map(m => `
                    <tr>
                        <td class="fw-semibold">${escapeHtml(m.model_name)}</td>
                        <td>${m.requests_count}</td>
                        <td class="text-info">${Number(m.tokens_total).toLocaleString(LOCALE)}</td>
                        <td class="text-success fw-semibold">${m.cost_eur} EUR</td>
                    </tr>
                `).join('');
            }

            const dBody = document.getElementById('muDailyBody');
            if (!data.daily || data.daily.length === 0) {
                dBody.innerHTML = `<tr><td colspan="6" class="text-center text-body-secondary">${escapeHtml(I18N.modal_usage_none_activity)}</td></tr>`;
            } else {
                dBody.innerHTML = data.daily.map(d => `
                    <tr>
                        <td class="fw-semibold">${escapeHtml(d.usage_date)}</td>
                        <td>${d.requests_count}</td>
                        <td class="text-body-secondary">${Number(d.tokens_in).toLocaleString(LOCALE)}</td>
                        <td class="text-body-secondary">${Number(d.tokens_out).toLocaleString(LOCALE)}</td>
                        <td class="text-primary fw-semibold">${Number(d.tokens_total).toLocaleString(LOCALE)}</td>
                        <td class="text-success fw-semibold">${d.cost_eur} EUR</td>
                    </tr>
                `).join('');
            }
        }

        function injectPrompt(text) {
            tx.value = text + tx.value;
            tx.focus();
            tx.dispatchEvent(new Event('input'));
        }

        function collapseAllExistingCards() {
            if (typeof uiPrefs !== 'undefined' && uiPrefs.autoCollapse === false) return;
            document.querySelectorAll('#cardsContainer .exchange-card').forEach(card => {
                card.classList.add('collapsed-view');
            });
        }

        function createExchangeCard(userPrompt, attachments = [], aiInitialText = '', tokenInfo = '', userCreatedAt = '', aiCreatedAt = '') {
            const welcome = document.getElementById('welcomeScreen');
            if (welcome) welcome.remove();

            collapseAllExistingCards();

            const summaryTitle = userPrompt ? userPrompt.substring(0, 65) + (userPrompt.length > 65 ? '...' : '') : I18N.card_file_attached;
            const formattedUserDate = formatMessageDateTime(userCreatedAt || nowSqlString());
            const formattedAiDate   = aiCreatedAt ? formatMessageDateTime(aiCreatedAt) : '';

            const card = document.createElement('div');
            card.className = 'exchange-card p-3 shadow-sm';
            card.dataset.userPrompt = userPrompt || '';

            let attBadges = '';
            attachments.forEach(a => {
                attBadges += `<span class="badge bg-body-tertiary border border-secondary border-opacity-25 text-body-secondary p-2 d-inline-flex align-items-center gap-1" style="max-width: 100%;" title="${escapeHtml(a.original_name)}"><i class="bi bi-paperclip text-primary flex-shrink-0"></i><span class="text-truncate">${escapeHtml(a.original_name)}</span></span>`;
            });

            card.innerHTML = `
                <div class="card-collapsed-header d-flex align-items-center justify-content-between gap-2" onclick="this.parentElement.classList.remove('collapsed-view')">
                    <div class="d-flex align-items-center gap-2 text-truncate">
                        <i class="bi bi-chevron-right text-body-secondary small"></i>
                        <span class="fw-medium small text-body-secondary text-truncate">${escapeHtml(summaryTitle)}</span>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                        <span class="text-body-secondary d-none d-sm-inline" style="font-size: 0.72rem;">${escapeHtml(formattedUserDate)}</span>
                        <span class="badge bg-secondary bg-opacity-25 text-body-secondary small">${escapeHtml(I18N.card_expand)}</span>
                    </div>
                </div>

                <div class="card-full-body">
                    <div class="msg-user-block d-flex align-items-start justify-content-between gap-2 mb-3 pb-3 border-bottom border-secondary border-opacity-10">
                        <div class="msg-user-row d-flex align-items-start gap-2 flex-grow-1" style="min-width: 0;">
                            <div class="badge bg-primary bg-opacity-25 text-primary rounded-circle p-2 flex-shrink-0"><i class="bi bi-person-fill"></i></div>
                            <div class="flex-grow-1 overflow-hidden" style="min-width: 0;">
                                <div class="msg-user-meta d-flex align-items-center flex-wrap gap-2">
                                    <span class="small fw-bold">${escapeHtml(I18N.card_you)}</span>
                                    <span class="text-body-secondary user-msg-time" style="font-size: 0.72rem;" title="${escapeHtml(I18N.card_sent_at)}">
                                        <i class="bi bi-clock me-1"></i>${escapeHtml(formattedUserDate)}
                                    </span>
                                </div>
                                <div class="user-prompt-text text-body-secondary mt-1 small" style="white-space: pre-wrap; overflow-wrap: anywhere;">${escapeHtml(userPrompt)}</div>
                                ${attBadges ? `<div class="mt-2 d-flex flex-wrap gap-1">${attBadges}</div>` : ''}
                                <div class="msg-user-actions d-flex align-items-center flex-wrap gap-1 mt-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary border-0 text-body-secondary py-0 px-2 btn-copy-user" onclick="copyUserMessage(this)" title="Copier mon message">
                                        <i class="bi bi-copy me-1"></i>${escapeHtml(I18N.card_copy)}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary border-0 text-body-secondary py-0 px-2 btn-reuse-prompt" onclick="reuseUserPrompt(this)" title="Réutiliser ce prompt">
                                        <i class="bi bi-pencil-square me-1"></i>Réutiliser
                                    </button>
                                </div>
                            </div>
                        </div>
                        <button class="btn btn-sm btn-link text-body-secondary p-0 text-decoration-none flex-shrink-0" onclick="this.closest('.exchange-card').classList.add('collapsed-view')" title="${escapeHtml(I18N.card_collapse)}">
                            <i class="bi bi-arrows-collapse"></i>
                        </button>
                    </div>

                    <div class="msg-ai-block">
                        <div class="msg-ai-row d-flex align-items-start gap-2">
                            <div class="badge bg-info bg-opacity-25 text-info rounded-circle p-2 flex-shrink-0"><i class="bi bi-stars"></i></div>
                            <div class="flex-grow-1 overflow-hidden" style="min-width: 0;">
                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-1">
                                    <div class="d-flex align-items-center flex-wrap gap-2">
                                        <span class="small fw-bold ai-model-label">AI</span>
                                        <span class="text-body-secondary ai-msg-time" style="font-size: 0.72rem;" title="${escapeHtml(I18N.card_received_at)}">
                                            ${formattedAiDate ? `<i class="bi bi-clock me-1"></i>${escapeHtml(formattedAiDate)}` : ''}
                                        </span>
                                    </div>
                                    <span class="small text-body-secondary font-monospace ai-cost-label" style="font-size: 0.75rem;">${escapeHtml(tokenInfo)}</span>
                                </div>
                                <div class="mt-2 small lh-base markdown-body ai-response-body">${aiInitialText ? renderMarkdown(aiInitialText) : `<span class="text-body-secondary fst-italic">${escapeHtml(I18N.card_thinking)}</span>`}</div>
                                <div class="d-flex align-items-center flex-wrap gap-2 pt-2 mt-2 border-top border-secondary border-opacity-10">
                                    <button type="button" class="btn btn-sm btn-outline-secondary border-0 text-body-secondary py-0 px-2 btn-copy-ai" onclick="copyCardResponse(this)">
                                        <i class="bi bi-copy me-1"></i> ${escapeHtml(I18N.card_copy)}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary border-0 text-body-secondary py-0 px-2 btn-regen-ai" onclick="regenerateFromCard(this)" title="Régénérer la réponse">
                                        <i class="bi bi-arrow-clockwise me-1"></i>Régénérer
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary border-0 text-body-secondary py-0 px-2 btn-speak-ai" onclick="toggleSpeakResponse(this)" title="Lire à voix haute">
                                        <i class="bi bi-volume-up me-1"></i>Écouter
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            `;

            document.getElementById('cardsContainer').appendChild(card);
            scrollToBottom();
            return card;
        }

        function buildSidebarItemHtml(id, title, isPinned = false) {
            const iconCls = isPinned ? 'bi-pin-angle-fill text-warning' : 'bi-chat-left-text text-body-secondary';
            const pinBtnCls = isPinned ? 'text-warning' : 'text-body-secondary';
            const pinIconCls = isPinned ? 'bi-pin-fill' : 'bi-pin-angle';
            const pinTitle = isPinned ? I18N.chat_unpin : I18N.chat_pin;

            return `
                <div class="d-flex align-items-center text-truncate flex-grow-1 min-w-0 me-1 conv-main-area"
                     role="button"
                     onclick="loadConversation('${escapeHtml(id)}')"
                     ondblclick="startRenameConversation('${escapeHtml(id)}', event)">
                    <i class="bi ${iconCls} me-2 flex-shrink-0 conv-icon"></i>
                    <span class="text-truncate small conv-title-text" title="${escapeHtml(title)}">${escapeHtml(title)}</span>
                </div>
                <div class="d-flex align-items-center gap-1 flex-shrink-0 conv-actions">
                    <button class="btn btn-sm btn-link p-0 px-1 ${pinBtnCls} conv-pin-btn"
                            onclick="togglePinConversation('${escapeHtml(id)}', event)"
                            title="${escapeHtml(pinTitle)}">
                        <i class="bi ${pinIconCls} small"></i>
                    </button>
                    <button class="btn btn-sm btn-link text-body-secondary p-0 px-1"
                            onclick="startRenameConversation('${escapeHtml(id)}', event)"
                            title="${escapeHtml(I18N.chat_rename)}">
                        <i class="bi bi-pencil small"></i>
                    </button>
                    <button class="btn btn-sm btn-link text-body-secondary p-0 px-1"
                            onclick="deleteConversation('${escapeHtml(id)}', event)"
                            title="${escapeHtml(I18N.chat_delete)}">
                        <i class="bi bi-trash3 small"></i>
                    </button>
                </div>
            `;
        }

        function sortConversationList() {
            const list = document.getElementById('conversationList');
            if (!list) return;
            const items = Array.from(list.querySelectorAll('.conv-item'));
            items.sort((a, b) => {
                const pinA = parseInt(a.dataset.pinned || '0', 10);
                const pinB = parseInt(b.dataset.pinned || '0', 10);
                if (pinA !== pinB) return pinB - pinA;
                const dateA = a.dataset.updated || '';
                const dateB = b.dataset.updated || '';
                return dateB.localeCompare(dateA);
            });
            items.forEach(el => list.appendChild(el));
        }

        function bumpConversationInSidebar(convId, title = null, updatedAt = null) {
            const list = document.getElementById('conversationList');
            if (!list) return;
            const ts = updatedAt || nowSqlString();
            let item = list.querySelector(`.conv-item[data-id="${convId}"]`);

            if (!item && title) {
                item = document.createElement('div');
                item.className = 'list-group-item list-group-item-action bg-transparent border-0 rounded d-flex justify-content-between align-items-center py-2 px-2 conv-item active-conv';
                item.dataset.id = convId;
                item.dataset.pinned = '0';
                item.dataset.updated = ts;
                item.innerHTML = buildSidebarItemHtml(convId, title, false);
                list.prepend(item);
            } else if (item) {
                item.dataset.updated = ts;
            }

            highlightActiveConversation(convId);
            sortConversationList();
        }

        function highlightActiveConversation(convId) {
            document.querySelectorAll('#conversationList .conv-item').forEach(el => {
                el.classList.toggle('active-conv', el.dataset.id === convId);
            });
        }

        async function togglePinConversation(convId, event) {
            if (event) event.stopPropagation();
            const item = document.querySelector(`.conv-item[data-id="${convId}"]`);
            if (!item) return;

            const res = await fetch(`${BASE_URL}/api/conversations/${convId}/pin`, { method: 'POST' });
            const data = await res.json();
            if (!res.ok) return;

            const isPinned = parseInt(data.is_pinned, 10) === 1;
            item.dataset.pinned = isPinned ? '1' : '0';

            const currentTitle = item.querySelector('.conv-title-text')?.textContent || 'Conversation';
            item.innerHTML = buildSidebarItemHtml(convId, currentTitle, isPinned);
            sortConversationList();
        }

        function startRenameConversation(convId, event) {
            if (event) event.stopPropagation();
            const item = document.querySelector(`.conv-item[data-id="${convId}"]`);
            if (!item) return;

            const titleSpan = item.querySelector('.conv-title-text');
            if (!titleSpan) return;

            const oldTitle = titleSpan.textContent.trim();
            const input = document.createElement('input');
            input.type = 'text';
            input.className = 'form-control form-control-sm bg-body-tertiary border-primary py-0 px-2 small';
            input.value = oldTitle;
            input.maxLength = 120;
            input.onclick = e => e.stopPropagation();

            let finished = false;
            const finishRename = async (save) => {
                if (finished) return;
                finished = true;
                const newTitle = input.value.trim();
                const isPinned = item.dataset.pinned === '1';

                if (!save || !newTitle || newTitle === oldTitle) {
                    item.innerHTML = buildSidebarItemHtml(convId, oldTitle, isPinned);
                    return;
                }

                item.innerHTML = buildSidebarItemHtml(convId, newTitle, isPinned);
                await fetch(`${BASE_URL}/api/conversations/${convId}/rename`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ title: newTitle })
                });
            };

            input.addEventListener('keydown', e => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    finishRename(true);
                } else if (e.key === 'Escape') {
                    e.preventDefault();
                    finishRename(false);
                }
            });
            input.addEventListener('blur', () => finishRename(true));

            titleSpan.replaceWith(input);
            input.focus();
            input.select();
        }

        async function handleFileSelect(fileList) {
            const preview = document.getElementById('attachmentPreview');
            preview.classList.remove('d-none');

            for (const file of fileList) {
                const formData = new FormData();
                formData.append('file', file);

                try {
                    const res = await fetch(`${BASE_URL}/api/upload`, { method: 'POST', body: formData });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.error || I18N.card_upload_error);

                    pendingAttachments.push(data.file);
                    renderPendingAttachments();
                } catch (err) {
                    alert(err.message);
                }
            }
        }

        function renderPendingAttachments() {
            const preview = document.getElementById('attachmentPreview');
            if (pendingAttachments.length === 0) {
                preview.classList.add('d-none');
                preview.innerHTML = '';
                return;
            }
            preview.innerHTML = pendingAttachments.map((f, idx) => `
                <span class="badge bg-body-tertiary border border-primary border-opacity-50 text-body p-2 d-inline-flex align-items-center gap-2" style="max-width: 100%;" title="${escapeHtml(f.original_name)}">
                    <i class="bi bi-file-earmark-check text-primary flex-shrink-0"></i>
                    <span class="text-truncate">${escapeHtml(f.original_name)}</span>
                    <i class="bi bi-x-circle text-danger flex-shrink-0" role="button" onclick="removeAttachment(${idx})"></i>
                </span>
            `).join('');
        }

        function removeAttachment(idx) {
            pendingAttachments.splice(idx, 1);
            renderPendingAttachments();
        }

        function setSendButtonMode(streaming) {
            const btn = document.getElementById('sendBtn');
            const glowWrap = document.getElementById('promptGlowWrap');
            if (glowWrap) {
                glowWrap.classList.toggle('is-generating', !!streaming);
            }
            if (!btn) return;
            if (streaming) {
                btn.classList.remove('btn-primary');
                btn.classList.add('btn-danger');
                btn.innerHTML = '<i class="bi bi-stop-fill"></i>';
                btn.title = 'Stopper la requête';
            } else {
                btn.classList.remove('btn-danger');
                btn.classList.add('btn-primary');
                btn.innerHTML = '<i class="bi bi-arrow-up"></i>';
                btn.title = 'Envoyer';
            }
            btn.disabled = false;
        }

        async function sendMessage() {
            if (isStreaming) {
                if (activeAbortController) {
                    activeAbortController.abort();
                }
                return;
            }
            const prompt = tx.value.trim();
            if (!prompt && pendingAttachments.length === 0) return;

            isStreaming = true;
            activeAbortController = new AbortController();
            setSendButtonMode(true);

            const currentFiles = [...pendingAttachments];
            const attachmentIds = currentFiles.map(f => f.id);
            pendingAttachments = [];
            renderPendingAttachments();

            tx.value = '';
            tx.style.height = 'auto';
            updateClearButtonVisibility();

            const modelId = document.getElementById('modelSelector').value;
            const sentTimeSql = nowSqlString();
            const card = createExchangeCard(prompt, currentFiles, '', '', sentTimeSql, '');
            const responseBody = card.querySelector('.ai-response-body');
            const modelLabel = card.querySelector('.ai-model-label');
            const costLabel = card.querySelector('.ai-cost-label');
            const userTimeEl = card.querySelector('.user-msg-time');
            const aiTimeEl = card.querySelector('.ai-msg-time');

            let accumulatedText = '';
            let currentStatusText = 'Connexion au serveur…';
            const startedAt = Date.now();

            function renderWaitingStatus() {
                if (accumulatedText) return;
                const sec = Math.floor((Date.now() - startedAt) / 1000);
                responseBody.innerHTML = `
                    <div class="d-flex align-items-center flex-wrap gap-2 text-body-secondary small py-1">
                        <span class="spinner-border spinner-border-sm text-primary" role="status"></span>
                        <span>${escapeHtml(currentStatusText)}</span>
                        <span class="badge bg-secondary bg-opacity-25 text-body-secondary font-monospace">${sec}s</span>
                    </div>`;
            }

            renderWaitingStatus();
            const statusTimer = setInterval(renderWaitingStatus, 1000);

            try {
                const response = await fetch(`${BASE_URL}/api/chat/stream`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    signal: activeAbortController.signal,
                    body: JSON.stringify({
                        prompt: prompt,
                        conversation_id: currentConversationId,
                        model_id: modelId,
                        system_prompt: currentConversationSystemPrompt,
                        attachments: attachmentIds
                    })
                });

                if (!response.ok) {
                    const err = await response.json();
                    throw new Error(err.error || I18N.card_server_error);
                }

                const reader = response.body.getReader();
                const decoder = new TextDecoder();
                let sseBuffer = '';

                while (true) {
                    const { value, done } = await reader.read();
                    if (done) break;

                    sseBuffer += decoder.decode(value, { stream: true });
                    const events = sseBuffer.split('\n\n');
                    sseBuffer = events.pop();

                    for (const evtBlock of events) {
                        const lines = evtBlock.split('\n');
                        let eventType = 'message';
                        let dataStr = '';

                        for (const line of lines) {
                            if (line.startsWith('event: ')) eventType = line.substring(7).trim();
                            if (line.startsWith('data: ')) dataStr = line.substring(6).trim();
                        }

                        if (!dataStr) continue;
                        const payload = JSON.parse(dataStr);

                        if (eventType === 'meta') {
                            currentConversationId = payload.conversation_id;
                            modelLabel.textContent = payload.model_name;
                            toggleExportButtons(true);

                            if (payload.user_created_at && userTimeEl) {
                                userTimeEl.innerHTML = `<i class="bi bi-clock me-1"></i>${escapeHtml(formatMessageDateTime(payload.user_created_at))}`;
                            }
                            bumpConversationInSidebar(payload.conversation_id, payload.title, payload.updated_at);
                        } else if (eventType === 'status') {
                            currentStatusText = payload.message || currentStatusText;
                            renderWaitingStatus();
                        } else if (eventType === 'delta') {
                            clearInterval(statusTimer);
                            accumulatedText += payload.text;
                            responseBody.innerHTML = renderMarkdown(accumulatedText);
                            scrollToBottom();
                        } else if (eventType === 'memory_saved') {
                            costLabel.innerHTML = `<span class="badge bg-primary bg-opacity-25 text-primary me-2">${escapeHtml(I18N.card_memory_saved)}</span>`;
                        } else if (eventType === 'done') {
                            clearInterval(statusTimer);
                            responseBody.innerHTML = renderMarkdown(accumulatedText);
                            costLabel.innerHTML += `${payload.tokens_in + payload.tokens_out} ${I18N.card_tokens}`;
                            if (aiTimeEl) {
                                const aiTs = payload.ai_created_at || nowSqlString();
                                aiTimeEl.innerHTML = `<i class="bi bi-clock me-1"></i>${escapeHtml(formatMessageDateTime(aiTs))}`;
                                bumpConversationInSidebar(currentConversationId, null, aiTs);
                            }
                            updateQuotaDisplay(payload.credits_balance, payload.credits_limit);
                            highlightCodeBlocks(responseBody);
                        } else if (eventType === 'error') {
                            clearInterval(statusTimer);
                            responseBody.innerHTML = `<div class="alert alert-danger py-2 small mb-0"><i class="bi bi-exclamation-triangle me-1"></i>${escapeHtml(payload.message)}</div>`;
                        }
                    }
                }
            } catch (err) {
                clearInterval(statusTimer);
                if (err.name === 'AbortError') {
                    if (accumulatedText) {
                        responseBody.innerHTML = renderMarkdown(accumulatedText) + `<div class="text-warning small mt-2"><i class="bi bi-stop-circle me-1"></i>Génération interrompue.</div>`;
                        highlightCodeBlocks(responseBody);
                    } else {
                        responseBody.innerHTML = `<div class="alert alert-warning py-2 small mb-0"><i class="bi bi-stop-circle me-1"></i>Requête annulée par l'utilisateur.</div>`;
                    }
                } else {
                    responseBody.innerHTML = `<div class="alert alert-danger py-2 small mb-0"><i class="bi bi-exclamation-triangle me-1"></i>${escapeHtml(err.message)}</div>`;
                }
            } finally {
                clearInterval(statusTimer);
                isStreaming = false;
                activeAbortController = null;
                setSendButtonMode(false);
            }
        }

        async function loadConversation(convId) {
            currentConversationId = convId;
            highlightActiveConversation(convId);
            toggleExportButtons(true);

            const offcanvasEl = document.getElementById('sidebarHistory');
            if (offcanvasEl) {
                const instance = bootstrap.Offcanvas.getInstance(offcanvasEl);
                if (instance) instance.hide();
            }

            const container = document.getElementById('cardsContainer');
            container.innerHTML = '';

            const res = await fetch(`${BASE_URL}/api/conversations/${convId}`);
            const data = await res.json();
            if (!res.ok) return;

            currentConversationSystemPrompt = data.conversation.system_prompt || '';
            document.getElementById('convSystemPromptInput').value = currentConversationSystemPrompt;

            const msgs = data.messages || [];
            for (let i = 0; i < msgs.length; i++) {
                if (msgs[i].role === 'user') {
                    const userText = msgs[i].content;
                    const userDate = msgs[i].created_at || '';
                    const nextMsg = (msgs[i + 1] && msgs[i + 1].role === 'assistant') ? msgs[i + 1] : null;
                    const aiText = nextMsg ? nextMsg.content : '';
                    const aiDate = nextMsg ? (nextMsg.created_at || '') : '';
                    const tokens = nextMsg ? `${(parseInt(nextMsg.tokens_input || 0) + parseInt(nextMsg.tokens_output || 0))} ${I18N.card_tokens}` : '';
                    createExchangeCard(userText, msgs[i].attachments || [], aiText, tokens, userDate, aiDate);
                    if (nextMsg) i++;
                }
            }
            highlightCodeBlocks(container);
        }

        function exportCurrentConversation() {
            if (!currentConversationId) return;
            window.location.href = `${BASE_URL}/api/conversations/${currentConversationId}/export`;
        }

        function openConvPromptModal() {
            document.getElementById('convSystemPromptInput').value = currentConversationSystemPrompt;
            new bootstrap.Modal(document.getElementById('convPromptModal')).show();
        }

        async function saveConversationPrompt() {
            currentConversationSystemPrompt = document.getElementById('convSystemPromptInput').value.trim();
            if (currentConversationId) {
                await fetch(`${BASE_URL}/api/conversations/${currentConversationId}/prompt`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ system_prompt: currentConversationSystemPrompt })
                });
            }
        }

        async function deleteConversation(convId, event) {
            event.stopPropagation();
            if (!confirm(I18N.chat_delete_confirm)) return;
            await fetch(`${BASE_URL}/api/conversations/${convId}/delete`, { method: 'POST' });
            document.querySelector(`.conv-item[data-id="${convId}"]`)?.remove();
            if (currentConversationId === convId) startNewConversation();
        }

        function startNewConversation() {
            currentConversationId = '';
            currentConversationSystemPrompt = '';
            highlightActiveConversation('');
            toggleExportButtons(false);
            document.getElementById('cardsContainer').innerHTML = `
                <div id="welcomeScreen" class="text-center my-5 py-4 px-2">
                    <h2 class="fw-bold mb-2">${escapeHtml(I18N.chat_new_disc_title)}</h2>
                    <p class="text-body-secondary small">${escapeHtml(I18N.chat_new_disc_sub)}</p>
                </div>
            `;
        }

        function updateQuotaDisplay(balance, limit) {
            const pct = limit > 0 ? Math.min(100, Math.max(0, Math.round((balance / limit) * 100))) : 0;
            document.getElementById('quotaText').textContent = `${pct} %`;
            const bar = document.getElementById('quotaBar');
            bar.style.width = pct + '%';
            bar.className = 'progress-bar ' + (pct > 35 ? 'bg-success' : (pct > 15 ? 'bg-warning' : 'bg-danger'));
        }

        async function openMemoriesModal() {
            const modal = new bootstrap.Modal(document.getElementById('memoriesModal'));
            modal.show();
            await refreshMemoriesList();
        }

        async function refreshMemoriesList() {
            const res = await fetch(`${BASE_URL}/api/memories`);
            const data = await res.json();
            const list = document.getElementById('memoriesList');
            if (!data.memories || data.memories.length === 0) {
                list.innerHTML = `<div class="text-body-secondary small text-center py-3">${escapeHtml(I18N.modal_memories_empty)}</div>`;
                return;
            }
            list.innerHTML = data.memories.map(m => `
                <div class="d-flex align-items-center justify-content-between p-2 rounded bg-body-tertiary border border-secondary border-opacity-10">
                    <div class="small pe-2">
                        <span class="badge ${m.source === 'auto' ? 'bg-info text-dark' : 'bg-secondary'} bg-opacity-25 text-body me-1">${m.source}</span>
                        ${escapeHtml(m.content)}
                    </div>
                    <button class="btn btn-sm btn-link text-danger p-0" onclick="deleteMemory(${m.id})"><i class="bi bi-trash"></i></button>
                </div>
            `).join('');
        }

        async function addManualMemory() {
            const input = document.getElementById('newMemoryInput');
            const content = input.value.trim();
            if (!content) return;
            await fetch(`${BASE_URL}/api/memories`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ content })
            });
            input.value = '';
            await refreshMemoriesList();
        }

        async function deleteMemory(id) {
            await fetch(`${BASE_URL}/api/memories/${id}/delete`, { method: 'POST' });
            await refreshMemoriesList();
        }

        async function copyCardResponse(btn) {
            const body = btn.closest('.flex-grow-1').querySelector('.ai-response-body').cloneNode(true);
            body.querySelectorAll('.code-copy-btn').forEach(el => el.remove());
            const text = body.innerText.trim();
            await copyTextToClipboard(text);
            btn.innerHTML = `<i class="bi bi-check2 text-success me-1"></i> ${escapeHtml(I18N.card_copied)}`;
            setTimeout(() => btn.innerHTML = `<i class="bi bi-copy me-1"></i> ${escapeHtml(I18N.card_copy)}`, 1800);
        }

        function renderMarkdown(md) {
            const cleanMd = (md || '').replace(/<memory_save>[\s\S]*?(?:<\/memory_save>|$)/gi, '').trim();
            return DOMPurify.sanitize(marked.parse(cleanMd), {
                ADD_TAGS: ['video', 'source'],
                ADD_ATTR: ['controls', 'autoplay', 'loop', 'muted', 'playsinline', 'src', 'type', 'download']
            });
        }

        function escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = str ?? '';
            return div.innerHTML;
        }

        function scrollToBottom() {
            const main = document.getElementById('chatMain');
            main.scrollTop = main.scrollHeight;
        }

        // === STUDIO PERSONNALISATION UI 2030 ===
        const UI_STORAGE_KEY = 'vanillia_ui_prefs_v1';
        const DEFAULT_UI_PREFS = {
            vibe: 'default',
            glow: 'apple',
            layout: 'cards',
            userAlign: 'left',
            aiAlign: 'left',
            chatWidth: '840px',
            fontSize: '0.9rem',
            userBg: '',
            aiBg: '',
            accent: '#0d6efd',
            showCopyUser: true,
            showCopyAi: true,
            showCopyCode: true,
            autoCollapse: true,
            showDates: true,
            showTokens: true,
            showPills: true,
            showVoice: true,
            showActions: true,
            focusMode: false
        };

        const SERVER_UI_PREFS = <?= json_encode(!empty($user['preferred_ui_json']) ? json_decode($user['preferred_ui_json'], true) : null) ?>;

        function loadInitialUiPrefs() {
            let local = null;
            try {
                const raw = localStorage.getItem(UI_STORAGE_KEY);
                if (raw) local = JSON.parse(raw);
            } catch (e) {}
            return Object.assign({}, DEFAULT_UI_PREFS, local || {}, (SERVER_UI_PREFS && typeof SERVER_UI_PREFS === 'object') ? SERVER_UI_PREFS : {});
        }

        let uiPrefs = loadInitialUiPrefs();
        let uiSaveTimer = null;

        function applyUiPrefs() {
            const b = document.body;
            const root = document.documentElement;
            const isLight = root.getAttribute('data-bs-theme') === 'light';

            b.setAttribute('data-ui-vibe', uiPrefs.vibe || 'default');
            b.setAttribute('data-ui-glow', uiPrefs.glow || 'apple');
            b.setAttribute('data-ui-layout', uiPrefs.layout || 'cards');
            b.setAttribute('data-ui-user-align', uiPrefs.userAlign || 'left');
            b.setAttribute('data-ui-ai-align', uiPrefs.aiAlign || 'left');
            b.setAttribute('data-show-copy-user', uiPrefs.showCopyUser ? '1' : '0');
            b.setAttribute('data-show-copy-ai', uiPrefs.showCopyAi ? '1' : '0');
            b.setAttribute('data-show-copy-code', uiPrefs.showCopyCode ? '1' : '0');
            b.setAttribute('data-show-dates', uiPrefs.showDates ? '1' : '0');
            b.setAttribute('data-show-tokens', uiPrefs.showTokens ? '1' : '0');
            b.setAttribute('data-show-pills', uiPrefs.showPills ? '1' : '0');
            b.setAttribute('data-show-voice', uiPrefs.showVoice ? '1' : '0');
            b.setAttribute('data-show-actions', uiPrefs.showActions ? '1' : '0');
            b.setAttribute('data-ui-focus', uiPrefs.focusMode ? '1' : '0');

            root.style.setProperty('--ui-chat-width', uiPrefs.chatWidth || '840px');
            root.style.setProperty('--ui-font-size', uiPrefs.fontSize || '0.9rem');
            root.style.setProperty('--ui-accent', uiPrefs.accent || '#0d6efd');

            if (uiPrefs.userBg) {
                root.style.setProperty('--ui-user-bg', uiPrefs.userBg);
            } else if (uiPrefs.layout === 'bubbles') {
                root.style.setProperty('--ui-user-bg', isLight ? 'rgba(13, 110, 253, 0.14)' : 'rgba(31, 58, 95, 0.72)');
            } else {
                root.style.setProperty('--ui-user-bg', 'transparent');
            }

            if (uiPrefs.aiBg) {
                root.style.setProperty('--ui-ai-bg', uiPrefs.aiBg);
            } else if (uiPrefs.layout === 'bubbles') {
                root.style.setProperty('--ui-ai-bg', isLight ? 'rgba(241, 243, 246, 0.95)' : 'rgba(28, 30, 36, 0.92)');
            } else {
                root.style.setProperty('--ui-ai-bg', 'transparent');
            }

            if (uiPrefs.autoCollapse === false) {
                document.querySelectorAll('#cardsContainer .exchange-card.collapsed-view').forEach(c => c.classList.remove('collapsed-view'));
            }

            syncUiModalControls();
        }

        function syncUiModalControls() {
            document.querySelectorAll('.ui-vibe-btn').forEach(btn => {
                const active = btn.dataset.vibe === uiPrefs.vibe;
                btn.classList.toggle('btn-primary', active);
                btn.classList.toggle('btn-outline-secondary', !active);
            });
            document.querySelectorAll('.ui-glow-btn').forEach(btn => {
                const active = btn.dataset.glow === uiPrefs.glow;
                btn.classList.toggle('btn-primary', active);
                btn.classList.toggle('btn-outline-secondary', !active);
            });

            const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
            const setChk = (id, v) => { const el = document.getElementById(id); if (el) el.checked = !!v; };

            setVal('uiLayoutSel', uiPrefs.layout);
            setVal('uiUserAlignSel', uiPrefs.userAlign);
            setVal('uiAiAlignSel', uiPrefs.aiAlign);
            setVal('uiWidthSel', uiPrefs.chatWidth);
            setVal('uiFontSel', uiPrefs.fontSize);
            if (uiPrefs.userBg && /^#[0-9a-f]{6}$/i.test(uiPrefs.userBg)) setVal('uiUserBgPicker', uiPrefs.userBg);
            if (uiPrefs.aiBg && /^#[0-9a-f]{6}$/i.test(uiPrefs.aiBg)) setVal('uiAiBgPicker', uiPrefs.aiBg);
            if (uiPrefs.accent && /^#[0-9a-f]{6}$/i.test(uiPrefs.accent)) setVal('uiAccentPicker', uiPrefs.accent);

            setChk('uiShowCopyUser', uiPrefs.showCopyUser);
            setChk('uiShowCopyAi', uiPrefs.showCopyAi);
            setChk('uiShowCopyCode', uiPrefs.showCopyCode);
            setChk('uiAutoCollapse', uiPrefs.autoCollapse);
            setChk('uiShowDates', uiPrefs.showDates);
            setChk('uiShowTokens', uiPrefs.showTokens);
            setChk('uiShowPills', uiPrefs.showPills);
            setChk('uiShowVoice', uiPrefs.showVoice);
            setChk('uiShowActions', uiPrefs.showActions);
            setChk('uiFocusMode', uiPrefs.focusMode);
        }

        function saveUiPrefsToServer() {
            clearTimeout(uiSaveTimer);
            uiSaveTimer = setTimeout(async () => {
                try {
                    await fetch(`${BASE_URL}/api/preferences`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ ui_prefs: uiPrefs })
                    });
                } catch (e) {}
            }, 400);
        }

        function setUiPref(key, val) {
            uiPrefs[key] = val;
            try { localStorage.setItem(UI_STORAGE_KEY, JSON.stringify(uiPrefs)); } catch (e) {}
            applyUiPrefs();
            saveUiPrefsToServer();
        }

        function resetUiPrefs() {
            uiPrefs = Object.assign({}, DEFAULT_UI_PREFS);
            try { localStorage.setItem(UI_STORAGE_KEY, JSON.stringify(uiPrefs)); } catch (e) {}
            applyUiPrefs();
            saveUiPrefsToServer();
        }

        function openUiCustomModal() {
            syncUiModalControls();
            new bootstrap.Modal(document.getElementById('uiCustomModal')).show();
        }

        // Actions sur les messages (Copier user, Réutiliser, Régénérer)
        async function copyUserMessage(btn) {
            const card = btn.closest('.exchange-card');
            const text = card?.dataset.userPrompt || card?.querySelector('.user-prompt-text')?.innerText.trim() || '';
            await copyTextToClipboard(text);
            btn.innerHTML = `<i class="bi bi-check2 text-success me-1"></i>${escapeHtml(I18N.card_copied)}`;
            setTimeout(() => btn.innerHTML = `<i class="bi bi-copy me-1"></i>${escapeHtml(I18N.card_copy)}`, 1600);
        }

        function reuseUserPrompt(btn) {
            const card = btn.closest('.exchange-card');
            const text = card?.dataset.userPrompt || card?.querySelector('.user-prompt-text')?.innerText.trim() || '';
            if (!text) return;
            tx.value = text;
            tx.focus();
            tx.dispatchEvent(new Event('input'));
        }

        function regenerateFromCard(btn) {
            if (isStreaming) return;
            const card = btn.closest('.exchange-card');
            const text = card?.dataset.userPrompt || card?.querySelector('.user-prompt-text')?.innerText.trim() || '';
            if (!text) return;
            tx.value = text;
            tx.dispatchEvent(new Event('input'));
            sendMessage();
        }

        // Mode Vocal : Dictée (SpeechRecognition) + Lecture (SpeechSynthesis)
        let activeRecognition = null;
        function toggleVoiceDictation() {
            const micBtn = document.getElementById('voiceMicBtn');
            const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
            if (!SpeechRec) {
                alert('La dictée vocale nécessite un navigateur compatible (Chrome / Edge / Safari) en HTTPS ou localhost.');
                return;
            }
            if (activeRecognition) {
                activeRecognition.stop();
                activeRecognition = null;
                micBtn?.classList.remove('is-listening');
                return;
            }
            const rec = new SpeechRec();
            rec.lang = LOCALE;
            rec.interimResults = false;
            rec.continuous = false;
            activeRecognition = rec;
            micBtn?.classList.add('is-listening');

            rec.onresult = (event) => {
                let transcript = '';
                for (let i = event.resultIndex; i < event.results.length; i++) {
                    if (event.results[i].isFinal) {
                        transcript += event.results[i][0].transcript;
                    }
                }
                if (transcript) {
                    tx.value = (tx.value ? tx.value.trimEnd() + ' ' : '') + transcript.trim();
                    tx.focus();
                    tx.dispatchEvent(new Event('input'));
                }
            };
            rec.onerror = () => {
                micBtn?.classList.remove('is-listening');
                activeRecognition = null;
            };
            rec.onend = () => {
                micBtn?.classList.remove('is-listening');
                activeRecognition = null;
            };
            try { rec.start(); } catch (e) {
                micBtn?.classList.remove('is-listening');
                activeRecognition = null;
            }
        }

        let speakingBtn = null;
        function toggleSpeakResponse(btn) {
            if (!('speechSynthesis' in window)) {
                alert('La lecture vocale n\'est pas prise en charge par ce navigateur.');
                return;
            }
            if (speakingBtn === btn && window.speechSynthesis.speaking) {
                window.speechSynthesis.cancel();
                btn.innerHTML = '<i class="bi bi-volume-up me-1"></i>Écouter';
                speakingBtn = null;
                return;
            }
            window.speechSynthesis.cancel();
            if (speakingBtn) {
                speakingBtn.innerHTML = '<i class="bi bi-volume-up me-1"></i>Écouter';
                speakingBtn = null;
            }
            const body = btn.closest('.msg-ai-block')?.querySelector('.ai-response-body')?.cloneNode(true);
            if (!body) return;
            body.querySelectorAll('.code-copy-btn').forEach(el => el.remove());
            const text = body.innerText.trim();
            if (!text) return;

            const utter = new SpeechSynthesisUtterance(text);
            utter.lang = LOCALE;
            speakingBtn = btn;
            btn.innerHTML = '<i class="bi bi-stop-circle text-danger me-1"></i>Stop';
            utter.onend = utter.onerror = () => {
                btn.innerHTML = '<i class="bi bi-volume-up me-1"></i>Écouter';
                if (speakingBtn === btn) speakingBtn = null;
            };
            window.speechSynthesis.speak(utter);
        }

        applyUiPrefs();
    </script>
</body>
</html>
