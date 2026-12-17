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
    <meta name="theme-color" content="#0d6efd">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Vanill-IA">
    <link rel="manifest" href="<?= htmlspecialchars(\VanillIA\Core\Router::url('/manifest.json')) ?>">
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(\VanillIA\Core\Router::url('/assets/icon.svg')) ?>">
    <link rel="apple-touch-icon" href="<?= htmlspecialchars(\VanillIA\Core\Router::url('/assets/icon-192.png')) ?>">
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
        .card-collapse-bar {
            margin: -6px -6px 10px -6px;
            padding: 5px 10px;
            border-radius: 9px;
            font-size: 0.74rem;
            cursor: pointer;
            opacity: 0.72;
            border-bottom: 1px solid var(--card-border);
            transition: background-color 0.15s ease, opacity 0.15s ease;
        }
        .card-collapse-bar:hover {
            opacity: 1;
            background-color: var(--sidebar-hover);
        }
        body[data-ui-layout="bubbles"] .card-collapse-bar {
            margin: 0;
            background-color: var(--card-bg);
            border: 1px solid var(--card-border);
        }

        .prompt-box {
            background-color: var(--input-bg);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            padding: 10px 14px;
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
        .code-preview-btn { position: absolute; top: 6px; right: 86px; z-index: 2; font-size: 0.72rem; padding: 2px 8px; border-radius: 6px; background: rgba(13, 110, 253, 0.25); color: #93c5fd; border: 1px solid rgba(59, 130, 246, 0.45); cursor: pointer; }
        .code-preview-btn:hover { background: rgba(13, 110, 253, 0.48); color: #fff; }
        .media-chain-bar { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; margin-bottom: 10px; }
        .gpu-pill { font-size: 0.74rem; padding: 3px 9px; border-radius: 999px; border: 1px solid var(--card-border); background: var(--input-bg); cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: border-color .2s; }
        .gpu-pill:hover { border-color: var(--ui-accent); }
        .gpu-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; flex-shrink: 0; }
        .gpu-dot.online { background: #10b981; box-shadow: 0 0 8px rgba(16,185,129,0.7); }
        .gpu-dot.busy { background: #f59e0b; box-shadow: 0 0 8px rgba(245,158,11,0.7); animation: micPulse 1s infinite; }
        .gpu-dot.offline { background: #ef4444; }
        #webSearchBtn.is-active { color: #38bdf8 !important; background: rgba(56, 189, 248, 0.14); border-radius: 999px; }
        .studio-bar { background: var(--card-bg); border: 1px solid var(--card-border); border-radius: 14px; padding: 8px 12px; font-size: 0.78rem; }
        .folder-pill { font-size: 0.72rem; padding: 2px 9px; border-radius: 999px; cursor: pointer; }
        .gallery-card { background: var(--card-bg); border: 1px solid var(--card-border); border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; }
        .gallery-thumb { width: 100%; aspect-ratio: 1 / 1; object-fit: cover; background: #090a0d; cursor: pointer; }
        #artifactFrameWrap.mobile-view { max-width: 390px; margin: 0 auto; border: 6px solid #2b303b; border-radius: 26px; overflow: hidden; }
        .markdown-body img, .markdown-body video { max-width: 100%; max-height: 540px; border-radius: 12px; margin: 8px 0; display: block; border: 1px solid rgba(255,255,255,0.12); }

        /* === PERSONNALISATION UI 2030 === */
        :root {
            --ui-chat-width: 840px;
            --ui-font-size: 0.9rem;
            --ui-accent: #0d6efd;
            --ui-user-bg: transparent;
            --ui-ai-bg: transparent;
        }
        #chatMain {
            scrollbar-gutter: stable both-edges;
            scrollbar-width: thin;
        }
        #chatMain::-webkit-scrollbar { width: 6px; }
        #chatMain::-webkit-scrollbar-thumb { background: rgba(128, 128, 128, 0.35); border-radius: 999px; }
        #chatMain::-webkit-scrollbar-track { background: transparent; }

        .chat-container { max-width: var(--ui-chat-width) !important; }
        footer .chat-container { max-width: min(100%, calc(var(--ui-chat-width) + 28px)) !important; }
        .user-prompt-text, .ai-response-body { font-size: var(--ui-font-size) !important; }
        #sendBtn.btn-primary { background-color: var(--ui-accent) !important; border-color: var(--ui-accent) !important; }

        /* Vibes / Presets — Mode Sombre */
        html[data-bs-theme="dark"] body[data-ui-vibe="oled"] { background-color: #000000 !important; }
        html[data-bs-theme="dark"] body[data-ui-vibe="oled"] .exchange-card,
        html[data-bs-theme="dark"] body[data-ui-vibe="oled"] .prompt-box,
        html[data-bs-theme="dark"] body[data-ui-vibe="oled"] header,
        html[data-bs-theme="dark"] body[data-ui-vibe="oled"] footer { background-color: #070709 !important; border-color: rgba(255,255,255,0.1) !important; }

        html[data-bs-theme="dark"] body[data-ui-vibe="glass"] {
            background: radial-gradient(circle at 15% 15%, rgba(56, 189, 248, 0.14), transparent 45%),
                        radial-gradient(circle at 85% 80%, rgba(168, 85, 247, 0.15), transparent 48%),
                        #0b0e17 !important;
        }
        html[data-bs-theme="dark"] body[data-ui-vibe="glass"] .exchange-card,
        html[data-bs-theme="dark"] body[data-ui-vibe="glass"] .prompt-box {
            background: rgba(24, 29, 44, 0.58) !important;
            backdrop-filter: blur(16px) saturate(140%);
            -webkit-backdrop-filter: blur(16px) saturate(140%);
            border: 1px solid rgba(255,255,255,0.14) !important;
        }

        html[data-bs-theme="dark"] body[data-ui-vibe="cyber"] {
            background: radial-gradient(circle at 50% 0%, rgba(0, 240, 255, 0.1), transparent 50%), #070812 !important;
        }
        html[data-bs-theme="dark"] body[data-ui-vibe="cyber"] .exchange-card {
            background: rgba(13, 17, 32, 0.9) !important;
            border: 1px solid rgba(0, 240, 255, 0.24) !important;
            box-shadow: 0 0 18px rgba(0, 240, 255, 0.06) !important;
        }

        html[data-bs-theme="dark"] body[data-ui-vibe="terminal"] { background-color: #050a06 !important; font-family: ui-monospace, SFMono-Regular, Consolas, monospace !important; }
        html[data-bs-theme="dark"] body[data-ui-vibe="terminal"] .exchange-card,
        html[data-bs-theme="dark"] body[data-ui-vibe="terminal"] .prompt-box {
            background-color: #08120a !important;
            border: 1px solid rgba(34, 197, 94, 0.32) !important;
        }

        /* Vibes / Presets — Mode Clair */
        html[data-bs-theme="light"] body[data-ui-vibe="oled"] { background-color: #ffffff !important; }
        html[data-bs-theme="light"] body[data-ui-vibe="oled"] .exchange-card,
        html[data-bs-theme="light"] body[data-ui-vibe="oled"] .prompt-box,
        html[data-bs-theme="light"] body[data-ui-vibe="oled"] header,
        html[data-bs-theme="light"] body[data-ui-vibe="oled"] footer { background-color: #ffffff !important; border-color: rgba(15, 23, 42, 0.12) !important; }

        html[data-bs-theme="light"] body[data-ui-vibe="glass"] {
            background: radial-gradient(circle at 15% 15%, rgba(56, 189, 248, 0.18), transparent 45%),
                        radial-gradient(circle at 85% 80%, rgba(168, 85, 247, 0.16), transparent 48%),
                        #eef2f9 !important;
        }
        html[data-bs-theme="light"] body[data-ui-vibe="glass"] .exchange-card,
        html[data-bs-theme="light"] body[data-ui-vibe="glass"] .prompt-box {
            background: rgba(255, 255, 255, 0.72) !important;
            backdrop-filter: blur(16px) saturate(140%);
            -webkit-backdrop-filter: blur(16px) saturate(140%);
            border: 1px solid rgba(15, 23, 42, 0.12) !important;
        }

        html[data-bs-theme="light"] body[data-ui-vibe="cyber"] {
            background: radial-gradient(circle at 50% 0%, rgba(6, 182, 212, 0.14), transparent 52%), #f1f6fd !important;
        }
        html[data-bs-theme="light"] body[data-ui-vibe="cyber"] .exchange-card {
            background: rgba(255, 255, 255, 0.92) !important;
            border: 1px solid rgba(6, 182, 212, 0.35) !important;
            box-shadow: 0 4px 18px rgba(6, 182, 212, 0.08) !important;
        }

        html[data-bs-theme="light"] body[data-ui-vibe="terminal"] { background-color: #f3f8f4 !important; font-family: ui-monospace, SFMono-Regular, Consolas, monospace !important; }
        html[data-bs-theme="light"] body[data-ui-vibe="terminal"] .exchange-card,
        html[data-bs-theme="light"] body[data-ui-vibe="terminal"] .prompt-box {
            background-color: #ffffff !important;
            border: 1px solid rgba(22, 163, 74, 0.35) !important;
        }

        html[data-bs-theme="light"] body[data-ui-layout="bubbles"] .msg-user-block,
        html[data-bs-theme="light"] body[data-ui-layout="bubbles"] .msg-ai-block {
            border-color: rgba(15, 23, 42, 0.12) !important;
        }

        /* Couleurs personnalisées des messages */
        .msg-user-block { border-radius: 12px; padding: 10px 12px; background: var(--ui-user-bg); transition: background .2s; }
        .msg-ai-block { border-radius: 12px; padding: 10px 12px; background: var(--ui-ai-bg); transition: background .2s; }

        /* Avatars personnalisés (icônes / emojis / image uploadée) */
        .chat-avatar-box {
            width: 32px;
            height: 32px;
            padding: 0 !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            font-size: 0.95rem;
            line-height: 1;
        }
        .chat-avatar-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .avatar-preset-btn {
            width: 30px;
            height: 30px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            font-size: 0.95rem;
            line-height: 1;
        }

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

        /* Alignements indépendants Gauche / Droite (bloc positionné à droite, texte normal aligné à gauche) */
        body[data-ui-user-align="right"] .msg-user-block {
            margin-left: auto;
            max-width: 82%;
            width: fit-content;
            min-width: min(260px, 100%);
            text-align: left;
            background: var(--ui-user-bg, rgba(var(--bs-primary-rgb), 0.10));
            border: 1px solid rgba(var(--bs-primary-rgb), 0.20);
            border-radius: 14px;
            padding: 10px 14px !important;
        }
        body[data-ui-user-align="right"] .msg-user-row {
            flex-direction: row-reverse;
        }
        body[data-ui-user-align="right"] .user-prompt-text {
            text-align: left;
        }
        body[data-ui-user-align="right"] .msg-user-actions {
            justify-content: flex-end !important;
        }
        body[data-ui-ai-align="right"] .msg-ai-block {
            margin-left: auto;
            max-width: 88%;
            width: fit-content;
            min-width: min(280px, 100%);
            text-align: left;
        }
        body[data-ui-ai-align="right"] .msg-ai-row {
            flex-direction: row-reverse;
        }
        body[data-ui-ai-align="right"] .ai-response-body {
            text-align: left;
        }

        /* Toggles d'affichage */
        body[data-show-copy-user="0"] .btn-copy-user { display: none !important; }
        body[data-show-copy-ai="0"] .btn-copy-ai { display: none !important; }
        body[data-show-copy-exchange="0"] .btn-copy-exchange { display: none !important; }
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
        body[data-ui-glow="prism"] .prompt-glow-wrap.is-generating::before {
            background-image: linear-gradient(115deg, #ff2e93, #a855f7, #3b82f6, #06b6d4, #ff9f0a, #ff2e93);
        }
        body[data-ui-glow="prism"] .prompt-glow-wrap.is-generating {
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

        /* Sidebar historique épinglée / ancrée (Desktop >= 992px) */
        @media (min-width: 992px) {
            body[data-sidebar-pinned="1"] {
                padding-left: 300px;
                transition: padding-left 0.2s ease;
            }
            body[data-sidebar-pinned="1"] #sidebarHistory {
                transform: none !important;
                visibility: visible !important;
                width: 300px !important;
                border-right: 1px solid var(--card-border) !important;
                box-shadow: none !important;
                z-index: 1020;
            }
            body[data-sidebar-pinned="1"] .offcanvas-backdrop {
                display: none !important;
            }
            body[data-sidebar-pinned="1"] #sidebarHistory .btn-close {
                display: none !important;
            }
            body[data-sidebar-pinned="1"] .header-brand-el {
                display: none !important;
            }
        }
    </style>
</head>
<body class="d-flex flex-column">

    <!-- HEADER COCKPIT RESPONSIVE -->
    <header class="border-bottom border-secondary border-opacity-25 bg-body px-2 px-md-3 py-2 d-flex align-items-center justify-content-between gap-2 flex-nowrap">

        <!-- Partie Gauche : Menu Historique + Logo + Modèle + Bouton Nouveau -->
        <div class="d-flex align-items-center gap-1 gap-sm-2 min-w-0 flex-grow-1">
            <button type="button" id="sidebarToggleBtn" class="btn btn-sm btn-outline-secondary border-0 flex-shrink-0" onclick="toggleSidebarDrawer()" title="<?= htmlspecialchars(I18n::t('chat_history')) ?>">
                <i class="bi bi-layout-sidebar fs-5"></i>
            </button>

            <span class="fw-bold d-none d-lg-inline me-1 flex-shrink-0 header-brand-el">Vanill-<span class="text-primary">IA</span> <span class="fw-normal text-body-secondary">Chat</span></span>

            <select id="modelSelector" class="form-select form-select-sm bg-body-tertiary border-secondary border-opacity-25 fw-medium model-select" onchange="onModelSelectionChanged()">
                <?php foreach ($models as $m): ?>
                    <option value="<?= (int)$m['id'] ?>"
                            data-provider="<?= htmlspecialchars($m['provider']) ?>"
                            data-identifier="<?= htmlspecialchars($m['model_identifier']) ?>"
                            data-cost-in="<?= round(((float)($m['cost_input_per_1m'] ?? 0)) / 1000000, 2) ?>"
                            data-cost-out="<?= round(((float)($m['cost_output_per_1m'] ?? 0)) / 1000000, 2) ?>"
                            <?= $m['is_default'] ? 'selected' : '' ?>>
                        ✦ <?= htmlspecialchars($m['display_name']) ?><?= ($m['min_role'] ?? 'user') === 'admin' ? ' [Admin]' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <?php if (!empty($showModelPricing)): ?>
                <span id="modelPriceBadge" class="badge rounded-pill font-monospace d-none d-sm-inline-flex align-items-center flex-shrink-0" style="font-size:0.72rem;" title="<?= htmlspecialchars(I18n::t('chat_price_tooltip')) ?>"></span>
                <span id="convCostBadge" class="badge rounded-pill font-monospace d-none bg-secondary bg-opacity-25 text-body border border-secondary border-opacity-25 flex-shrink-0" style="font-size:0.72rem;" title="<?= htmlspecialchars(I18n::t('chat_conv_cost_tooltip')) ?>"></span>
            <?php endif; ?>

            <button class="btn btn-sm btn-outline-primary border-0 flex-shrink-0 px-2" onclick="startNewConversation()" title="<?= htmlspecialchars(I18n::t('chat_new_tooltip')) ?>">
                <i class="bi bi-plus-lg"></i> <span class="d-none d-sm-inline"><?= htmlspecialchars(I18n::t('chat_new')) ?></span>
            </button>
        </div>

        <!-- Partie Droite : Badge GPU + Jauge Quota + Langue + Thème + Actions -->
        <div class="d-flex align-items-center gap-1 gap-sm-2 flex-shrink-0">

            <!-- Mini-Badge GPU RTX en direct -->
            <button type="button" id="gpuStatusPill" class="gpu-pill <?= !empty($hasLocalGpuModel) ? '' : 'd-none' ?> text-body" onclick="openGpuControlModal()" title="Statut GPU & Pilotage VRAM en direct">
                <span id="gpuDot" class="gpu-dot offline"></span>
                <span id="gpuPillText" class="font-monospace d-none d-lg-inline">GPU…</span>
                <span id="gpuPillCompact" class="font-monospace d-lg-none fw-semibold" style="font-size:0.72rem;">GPU</span>
            </button>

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
                <button class="btn btn-sm btn-outline-info border-0 rounded-circle" onclick="openMediaGalleryModal()" title="<?= htmlspecialchars(I18n::t('chat_gallery_title')) ?>">
                    <i class="bi bi-images fs-5"></i>
                </button>

                <button class="btn btn-sm btn-outline-primary border-0 rounded-circle" onclick="openUiCustomModal()" title="<?= htmlspecialchars(I18n::t('chat_ui_custom_title')) ?>">
                    <i class="bi bi-palette2 fs-5"></i>
                </button>

                <button class="btn btn-sm btn-outline-warning border-0 rounded-circle text-warning" onclick="openConvPromptModal()" title="<?= htmlspecialchars(I18n::t('chat_conv_prompt_title')) ?>">
                    <i class="bi bi-sliders2-vertical fs-5"></i>
                </button>

                <button id="compressConvBtnDesktop" class="btn btn-sm btn-outline-success border-0 rounded-circle d-none" onclick="compressCurrentConversation(this)" title="<?= htmlspecialchars(I18n::t('chat_compress_title')) ?>">
                    <i class="bi bi-arrows-angle-contract fs-5"></i>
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
                        <button class="dropdown-item py-2" onclick="openMediaGalleryModal()">
                            <i class="bi bi-images text-info me-2"></i><?= htmlspecialchars(I18n::t('chat_gallery_btn')) ?>
                        </button>
                    </li>
                    <li id="gpuMenuBtnMobile" class="d-none">
                        <button class="dropdown-item py-2" onclick="openGpuControlModal()">
                            <i class="bi bi-gpu-card text-success me-2"></i><?= htmlspecialchars(I18n::t('chat_gpu_menu')) ?>
                        </button>
                    </li>
                    <li>
                        <button class="dropdown-item py-2" onclick="openUiCustomModal()">
                            <i class="bi bi-palette2 text-primary me-2"></i><?= htmlspecialchars(I18n::t('chat_ui_custom_btn')) ?>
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
                    <li id="compressConvBtnMobile" class="d-none">
                        <button class="dropdown-item py-2" onclick="compressCurrentConversation(this)">
                            <i class="bi bi-arrows-angle-contract text-success me-2"></i><?= htmlspecialchars(I18n::t('chat_compress_btn')) ?>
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
            <h6 class="offcanvas-title fw-bold mb-0 text-truncate">Vanill-<span class="text-primary">IA</span> Chat</h6>
            <div class="d-flex align-items-center gap-1 ms-auto flex-shrink-0">
                <button type="button" id="sidebarPinBtn" class="btn btn-sm btn-outline-secondary border-0 d-none d-lg-inline-flex align-items-center justify-content-center" onclick="toggleSidebarPin()" title="<?= htmlspecialchars(I18n::t('chat_sidebar_pin')) ?>">
                    <i class="bi bi-pin-angle"></i>
                </button>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
            </div>
        </div>
        <div class="offcanvas-body d-flex flex-column p-2">
            <button class="btn btn-primary btn-sm w-100 mb-2 fw-semibold py-2" onclick="startNewConversation()">
                <i class="bi bi-plus-circle me-1"></i> <?= htmlspecialchars(I18n::t('chat_new_full')) ?>
            </button>

            <!-- Recherche globale dans l'historique -->
            <div class="input-group input-group-sm mb-2">
                <span class="input-group-text bg-body-tertiary border-secondary border-opacity-25 text-body-secondary"><i class="bi bi-search"></i></span>
                <input type="text" id="convSearchInput" class="form-control bg-body-tertiary border-secondary border-opacity-25" placeholder="<?= htmlspecialchars(I18n::t('chat_search_placeholder')) ?>" oninput="onConversationSearch(this.value)">
                <button type="button" id="convSearchClearBtn" class="btn btn-outline-secondary border-secondary border-opacity-25 d-none" onclick="clearConversationSearch()"><i class="bi bi-x"></i></button>
            </div>

            <!-- Filtres par dossiers / tags -->
            <div id="folderFilterBar" class="d-flex flex-wrap gap-1 mb-2">
                <button type="button" class="btn btn-sm btn-primary folder-pill" data-folder-filter="" onclick="filterByFolder('')"><?= htmlspecialchars(I18n::t('chat_folder_all')) ?></button>
                <button type="button" class="btn btn-sm btn-outline-secondary folder-pill" data-folder-filter="Code" onclick="filterByFolder('Code')"><?= htmlspecialchars(I18n::t('chat_folder_code')) ?></button>
                <button type="button" class="btn btn-sm btn-outline-secondary folder-pill" data-folder-filter="Images" onclick="filterByFolder('Images')"><?= htmlspecialchars(I18n::t('chat_folder_images')) ?></button>
                <button type="button" class="btn btn-sm btn-outline-secondary folder-pill" data-folder-filter="Perso" onclick="filterByFolder('Perso')"><?= htmlspecialchars(I18n::t('chat_folder_personal')) ?></button>
                <button type="button" class="btn btn-sm btn-outline-secondary folder-pill" data-folder-filter="Boulot" onclick="filterByFolder('Boulot')"><?= htmlspecialchars(I18n::t('chat_folder_work')) ?></button>
            </div>

            <div id="convSearchResults" class="list-group list-group-flush overflow-y-auto gap-1 d-none mb-2"></div>

            <div id="conversationList" class="list-group list-group-flush flex-grow-1 overflow-y-auto gap-1">
                <?php foreach ($conversations as $conv):
                    $isPinned = (int)($conv['is_pinned'] ?? 0) === 1;
                    $folderName = trim((string)($conv['folder'] ?? ''));
                    $convCredits = (int)($conv['total_credits'] ?? 0);
                    $convEur = $convCredits / 1000000;
                    $convEurTxt = $convCredits > 0 ? ($convEur < 0.01 ? number_format($convEur, 4, '.', '') : number_format($convEur, 3, '.', '')) . ' €' : '';
                    $convCreatedRaw = (string)($conv['created_at'] ?? '');
                    $convCreatedTxt = $convCreatedRaw !== '' ? date($lang === 'en' ? 'Y-m-d' : 'd/m/y', strtotime($convCreatedRaw)) : '';
                ?>
                    <div class="list-group-item list-group-item-action bg-transparent border-0 rounded d-flex flex-column gap-1 py-2 px-2 conv-item"
                         data-id="<?= htmlspecialchars($conv['id']) ?>"
                         data-pinned="<?= $isPinned ? '1' : '0' ?>"
                         data-folder="<?= htmlspecialchars($folderName) ?>"
                         data-credits="<?= $convCredits ?>"
                         data-created="<?= htmlspecialchars($convCreatedRaw) ?>"
                         data-updated="<?= htmlspecialchars($conv['updated_at'] ?? '') ?>">
                        <div class="d-flex align-items-center min-w-0 conv-main-area"
                             role="button"
                             onclick="loadConversation('<?= htmlspecialchars($conv['id']) ?>')"
                             ondblclick="startRenameConversation('<?= htmlspecialchars($conv['id']) ?>', event)">
                            <i class="bi <?= $isPinned ? 'bi-pin-angle-fill text-warning' : 'bi-chat-left-text text-body-secondary' ?> me-2 flex-shrink-0 conv-icon"></i>
                            <div class="text-truncate small fw-medium flex-grow-1 min-w-0 conv-title-text" title="<?= htmlspecialchars($conv['title']) ?>"><?= htmlspecialchars($conv['title']) ?></div>
                        </div>
                        <div class="d-flex align-items-center justify-content-between gap-1">
                            <div class="d-flex align-items-center gap-1 flex-wrap min-w-0 conv-meta-badges"
                                 role="button"
                                 onclick="loadConversation('<?= htmlspecialchars($conv['id']) ?>')">
                                <?php if ($convCreatedTxt !== ''): ?>
                                    <span class="text-body-secondary conv-date-badge" style="font-size:0.64rem;" title="<?= htmlspecialchars($convCreatedRaw) ?>"><?= htmlspecialchars($convCreatedTxt) ?></span>
                                <?php endif; ?>
                                <?php if ($folderName !== ''): ?>
                                    <span class="badge bg-primary bg-opacity-25 text-primary conv-folder-badge" style="font-size:0.65rem;"><?= htmlspecialchars($folderName) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($showModelPricing) && $convEurTxt !== ''): ?>
                                    <span class="badge bg-success bg-opacity-10 text-success font-monospace conv-cost-badge" style="font-size:0.64rem;"><?= htmlspecialchars($convEurTxt) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="d-flex align-items-center gap-1 flex-shrink-0 conv-actions">
                                <button class="btn btn-sm btn-link p-0 px-1 <?= $folderName !== '' ? 'text-primary' : 'text-body-secondary' ?>"
                                        onclick="assignConversationFolder('<?= htmlspecialchars($conv['id']) ?>', event)"
                                        title="<?= htmlspecialchars(I18n::t('chat_folder_assign_title')) ?>">
                                    <i class="bi bi-folder2 small"></i>
                                </button>
                                <button class="btn btn-sm btn-link p-0 px-1 <?= $isPinned ? 'text-warning' : 'text-body-secondary' ?> conv-pin-btn"
                                        onclick="togglePinConversation('<?= htmlspecialchars($conv['id']) ?>', event)"
                                        title="<?= htmlspecialchars($isPinned ? I18n::t('chat_unpin') : I18n::t('chat_pin')) ?>">
                                    <i class="bi <?= $isPinned ? 'bi-pin-fill' : 'bi-pin-angle' ?> small"></i>
                                </button>
                                <?php if (($user['role'] ?? '') === 'admin'): ?>
                                    <button class="btn btn-sm btn-link text-info p-0 px-1 conv-ai-rename-btn"
                                            onclick="aiRenameConversation('<?= htmlspecialchars($conv['id']) ?>', event, this)"
                                            title="<?= htmlspecialchars(I18n::t('chat_ai_rename')) ?>">
                                        <i class="bi bi-stars small"></i>
                                    </button>
                                <?php endif; ?>
                                <button class="btn btn-sm btn-link text-body-secondary p-0 px-1"
                                        onclick="startRenameConversation('<?= htmlspecialchars($conv['id']) ?>', event)"
                                        title="<?= htmlspecialchars(I18n::t('chat_rename')) ?>">
                                    <i class="bi bi-pencil small"></i>
                                </button>
                                <button class="btn btn-sm btn-link text-body-secondary p-0 px-1"
                                        onclick="exportConversationJson('<?= htmlspecialchars($conv['id']) ?>', event)"
                                        title="<?= htmlspecialchars(I18n::t('chat_export_json_title')) ?>">
                                    <i class="bi bi-download small"></i>
                                </button>
                                <button class="btn btn-sm btn-link text-body-secondary p-0 px-1"
                                        onclick="deleteConversation('<?= htmlspecialchars($conv['id']) ?>', event)"
                                        title="<?= htmlspecialchars(I18n::t('chat_delete')) ?>">
                                    <i class="bi bi-trash3 small"></i>
                                </button>
                            </div>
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
    <footer class="w-100 px-2 px-sm-3 py-2 py-sm-3">
        <div class="chat-container">
        <div id="attachmentPreview" class="d-flex flex-wrap gap-2 mb-2 d-none"></div>

        <!-- Panneau Studio Médias (auto-affiché pour les modèles Image / Vidéo) -->
        <div id="mediaStudioBar" class="studio-bar d-none mb-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge bg-info bg-opacity-25 text-info"><i class="bi bi-sliders me-1"></i><?= htmlspecialchars(I18n::t('studio_badge')) ?></span>
                <div class="d-flex align-items-center gap-1">
                    <label for="studioSizeSel" class="text-body-secondary mb-0"><?= htmlspecialchars(I18n::t('studio_format')) ?></label>
                    <select id="studioSizeSel" class="form-select form-select-sm py-0 bg-body-tertiary border-secondary border-opacity-25" style="width:auto;"></select>
                </div>
                <div class="d-flex align-items-center gap-1">
                    <label for="studioStepsSel" class="text-body-secondary mb-0"><?= htmlspecialchars(I18n::t('studio_steps')) ?></label>
                    <select id="studioStepsSel" class="form-select form-select-sm py-0 bg-body-tertiary border-secondary border-opacity-25" style="width:auto;">
                        <option value=""><?= htmlspecialchars(I18n::t('studio_steps_auto')) ?></option>
                        <option value="4"><?= htmlspecialchars(I18n::t('studio_steps_fast')) ?></option>
                        <option value="8">8</option>
                        <option value="15">15</option>
                        <option value="28">28</option>
                        <option value="40"><?= htmlspecialchars(I18n::t('studio_steps_hd')) ?></option>
                    </select>
                </div>
                <div id="studioFramesWrap" class="d-none align-items-center gap-1">
                    <label for="studioFramesSel" class="text-body-secondary mb-0"><?= htmlspecialchars(I18n::t('studio_duration')) ?></label>
                    <select id="studioFramesSel" class="form-select form-select-sm py-0 bg-body-tertiary border-secondary border-opacity-25" style="width:auto;">
                        <option value="33">~2s (33f)</option>
                        <option value="49">~3s (49f)</option>
                        <option value="65" selected>~4s (65f)</option>
                        <option value="81">~5s (81f)</option>
                    </select>
                </div>
                <div class="d-flex align-items-center gap-1">
                    <label for="studioSeedInput" class="text-body-secondary mb-0"><?= htmlspecialchars(I18n::t('studio_seed')) ?></label>
                    <input type="number" id="studioSeedInput" class="form-control form-control-sm py-0 bg-body-tertiary border-secondary border-opacity-25" style="width: 105px;" placeholder="<?= htmlspecialchars(I18n::t('studio_seed_random')) ?>" min="0">
                    <button type="button" class="btn btn-sm btn-link text-body-secondary p-0" onclick="document.getElementById('studioSeedInput').value=''" title="<?= htmlspecialchars(I18n::t('studio_seed_random_title')) ?>"><i class="bi bi-dice-5"></i></button>
                </div>
            </div>
        </div>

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
            <button id="webSearchBtn" type="button" class="btn btn-sm btn-link text-body-secondary p-1 border-0" onclick="toggleWebSearch()" title="<?= htmlspecialchars(I18n::t('chat_websearch_off')) ?>">
                <i class="bi bi-globe2 fs-5"></i>
            </button>
            <textarea id="promptInput" class="form-control form-control-sm" rows="1" placeholder="<?= htmlspecialchars(I18n::t('chat_input_placeholder')) ?>"></textarea>
            <button id="voiceMicBtn" type="button" class="btn btn-sm btn-link text-body-secondary p-1 border-0" onclick="toggleVoiceDictation()" title="<?= htmlspecialchars(I18n::t('chat_voice_dictation')) ?>">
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
        <?php if (!empty($gdprNotice)): ?>
            <div class="text-center text-body-secondary mt-1" style="font-size: 0.7rem;">
                <i class="bi bi-shield-check text-success me-1"></i><?= htmlspecialchars($gdprNotice) ?>
            </div>
        <?php endif; ?>
        </div>
    </footer>

    <!-- MODALE PERSONNALISATION UI 2030 -->
    <div class="modal fade" id="uiCustomModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-secondary border-opacity-25">
                <div class="modal-header border-secondary border-opacity-25">
                    <h6 class="modal-title fw-bold"><i class="bi bi-palette2 text-primary me-2"></i><?= htmlspecialchars(I18n::t('ui_modal_title')) ?></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body small d-flex flex-column gap-3">
                    <!-- 1. Vibes -->
                    <div>
                        <div class="fw-semibold text-body-secondary mb-2"><?= htmlspecialchars(I18n::t('ui_vibe_label')) ?></div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-vibe-btn" data-vibe="default" onclick="setUiPref('vibe','default')"><?= htmlspecialchars(I18n::t('ui_vibe_default')) ?></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-vibe-btn" data-vibe="oled" onclick="setUiPref('vibe','oled')"><?= htmlspecialchars(I18n::t('ui_vibe_oled')) ?></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-vibe-btn" data-vibe="glass" onclick="setUiPref('vibe','glass')"><?= htmlspecialchars(I18n::t('ui_vibe_glass')) ?></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-vibe-btn" data-vibe="cyber" onclick="setUiPref('vibe','cyber')"><?= htmlspecialchars(I18n::t('ui_vibe_cyber')) ?></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-vibe-btn" data-vibe="terminal" onclick="setUiPref('vibe','terminal')"><?= htmlspecialchars(I18n::t('ui_vibe_terminal')) ?></button>
                        </div>
                    </div>

                    <!-- 2. Halo vivant -->
                    <div>
                        <div class="fw-semibold text-body-secondary mb-2"><?= htmlspecialchars(I18n::t('ui_glow_label')) ?></div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-glow-btn" data-glow="prism" onclick="setUiPref('glow','prism')"><?= htmlspecialchars(I18n::t('ui_glow_prism')) ?></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-glow-btn" data-glow="cyber" onclick="setUiPref('glow','cyber')"><?= htmlspecialchars(I18n::t('ui_glow_cyber')) ?></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-glow-btn" data-glow="aurora" onclick="setUiPref('glow','aurora')"><?= htmlspecialchars(I18n::t('ui_glow_aurora')) ?></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-glow-btn" data-glow="sunset" onclick="setUiPref('glow','sunset')"><?= htmlspecialchars(I18n::t('ui_glow_sunset')) ?></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-glow-btn" data-glow="accent" onclick="setUiPref('glow','accent')"><?= htmlspecialchars(I18n::t('ui_glow_accent')) ?></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary ui-glow-btn" data-glow="none" onclick="setUiPref('glow','none')"><?= htmlspecialchars(I18n::t('ui_glow_none')) ?></button>
                        </div>
                    </div>

                    <!-- 3. Disposition -->
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold text-body-secondary mb-1"><?= htmlspecialchars(I18n::t('ui_layout_label')) ?></label>
                            <select id="uiLayoutSel" class="form-select form-select-sm bg-body-tertiary" onchange="setUiPref('layout', this.value)">
                                <option value="cards"><?= htmlspecialchars(I18n::t('ui_layout_cards')) ?></option>
                                <option value="bubbles"><?= htmlspecialchars(I18n::t('ui_layout_bubbles')) ?></option>
                            </select>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label fw-semibold text-body-secondary mb-1"><?= htmlspecialchars(I18n::t('ui_user_align_label')) ?></label>
                            <select id="uiUserAlignSel" class="form-select form-select-sm bg-body-tertiary" onchange="setUiPref('userAlign', this.value)">
                                <option value="left"><?= htmlspecialchars(I18n::t('ui_align_left')) ?></option>
                                <option value="right"><?= htmlspecialchars(I18n::t('ui_align_right')) ?></option>
                            </select>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label fw-semibold text-body-secondary mb-1"><?= htmlspecialchars(I18n::t('ui_ai_align_label')) ?></label>
                            <select id="uiAiAlignSel" class="form-select form-select-sm bg-body-tertiary" onchange="setUiPref('aiAlign', this.value)">
                                <option value="left"><?= htmlspecialchars(I18n::t('ui_align_left')) ?></option>
                                <option value="right"><?= htmlspecialchars(I18n::t('ui_align_right')) ?></option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold text-body-secondary mb-1"><?= htmlspecialchars(I18n::t('ui_width_label')) ?></label>
                            <select id="uiWidthSel" class="form-select form-select-sm bg-body-tertiary" onchange="setUiPref('chatWidth', this.value)">
                                <option value="720px"><?= htmlspecialchars(I18n::t('ui_width_compact')) ?></option>
                                <option value="840px"><?= htmlspecialchars(I18n::t('ui_width_standard')) ?></option>
                                <option value="1100px"><?= htmlspecialchars(I18n::t('ui_width_wide')) ?></option>
                                <option value="100%"><?= htmlspecialchars(I18n::t('ui_width_full')) ?></option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold text-body-secondary mb-1"><?= htmlspecialchars(I18n::t('ui_font_label')) ?></label>
                            <select id="uiFontSel" class="form-select form-select-sm bg-body-tertiary" onchange="setUiPref('fontSize', this.value)">
                                <option value="0.82rem"><?= htmlspecialchars(I18n::t('ui_font_small')) ?></option>
                                <option value="0.9rem"><?= htmlspecialchars(I18n::t('ui_font_normal')) ?></option>
                                <option value="1.05rem"><?= htmlspecialchars(I18n::t('ui_font_large')) ?></option>
                            </select>
                        </div>
                    </div>

                    <!-- 4. Couleurs -->
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="fw-semibold text-body-secondary mb-1"><?= htmlspecialchars(I18n::t('ui_color_user')) ?></div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="ui-swatch" style="background:transparent" title="<?= htmlspecialchars(I18n::t('ui_color_default')) ?>" onclick="setUiPref('userBg','')"></span>
                                <span class="ui-swatch" style="background:#1e3a5f" onclick="setUiPref('userBg','#1e3a5f')"></span>
                                <span class="ui-swatch" style="background:#144335" onclick="setUiPref('userBg','#144335')"></span>
                                <span class="ui-swatch" style="background:#3b1f5e" onclick="setUiPref('userBg','#3b1f5e')"></span>
                                <span class="ui-swatch" style="background:#4a2511" onclick="setUiPref('userBg','#4a2511')"></span>
                                <input type="color" id="uiUserBgPicker" class="form-control form-control-color form-control-sm" value="#1e3a5f" oninput="setUiPref('userBg', this.value)">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="fw-semibold text-body-secondary mb-1"><?= htmlspecialchars(I18n::t('ui_color_ai')) ?></div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="ui-swatch" style="background:transparent" title="<?= htmlspecialchars(I18n::t('ui_color_default')) ?>" onclick="setUiPref('aiBg','')"></span>
                                <span class="ui-swatch" style="background:#1c1e24" onclick="setUiPref('aiBg','#1c1e24')"></span>
                                <span class="ui-swatch" style="background:#111827" onclick="setUiPref('aiBg','#111827')"></span>
                                <span class="ui-swatch" style="background:#1b1629" onclick="setUiPref('aiBg','#1b1629')"></span>
                                <span class="ui-swatch" style="background:#0f2421" onclick="setUiPref('aiBg','#0f2421')"></span>
                                <input type="color" id="uiAiBgPicker" class="form-control form-control-color form-control-sm" value="#1c1e24" oninput="setUiPref('aiBg', this.value)">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="fw-semibold text-body-secondary mb-1"><?= htmlspecialchars(I18n::t('ui_color_accent')) ?></div>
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

                    <!-- 4b. Avatars (Vous & IA) -->
                    <div class="pt-2 border-top border-secondary border-opacity-25">
                        <div class="fw-semibold text-body-secondary mb-2"><i class="bi bi-person-badge me-1"></i><?= htmlspecialchars(I18n::t('ui_avatars_label')) ?></div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <span class="fw-semibold"><?= htmlspecialchars(I18n::t('ui_avatar_user')) ?></span>
                                    <div id="uiUserAvatarPreview" class="badge bg-primary bg-opacity-25 text-primary rounded-circle chat-avatar-box"></div>
                                </div>
                                <div class="d-flex align-items-center gap-1 flex-wrap mb-2">
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="user" data-avatar-val="" title="<?= htmlspecialchars(I18n::t('ui_avatar_default')) ?>" onclick="setUiPref('userAvatar','')"><i class="bi bi-person-fill"></i></button>
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="user" data-avatar-val="🧑‍💻" onclick="setUiPref('userAvatar','🧑‍💻')">🧑‍💻</button>
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="user" data-avatar-val="🚀" onclick="setUiPref('userAvatar','🚀')">🚀</button>
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="user" data-avatar-val="⚡" onclick="setUiPref('userAvatar','⚡')">⚡</button>
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="user" data-avatar-val="🦊" onclick="setUiPref('userAvatar','🦊')">🦊</button>
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="user" data-avatar-val="🕶️" onclick="setUiPref('userAvatar','🕶️')">🕶️</button>
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="user" data-avatar-val="👑" onclick="setUiPref('userAvatar','👑')">👑</button>
                                </div>
                                <input type="file" id="uiUserAvatarFile" accept="image/*" class="d-none" onchange="handleAvatarUpload('user', this)">
                                <button type="button" class="btn btn-sm btn-outline-primary py-1 px-2 w-100" onclick="document.getElementById('uiUserAvatarFile').click()">
                                    <i class="bi bi-upload me-1"></i><?= htmlspecialchars(I18n::t('ui_avatar_upload')) ?>
                                </button>
                            </div>
                            <div class="col-md-6">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <span class="fw-semibold"><?= htmlspecialchars(I18n::t('ui_avatar_ai')) ?></span>
                                    <div id="uiAiAvatarPreview" class="badge bg-info bg-opacity-25 text-info rounded-circle chat-avatar-box"></div>
                                </div>
                                <div class="d-flex align-items-center gap-1 flex-wrap mb-2">
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="ai" data-avatar-val="" title="<?= htmlspecialchars(I18n::t('ui_avatar_default')) ?>" onclick="setUiPref('aiAvatar','')"><i class="bi bi-stars"></i></button>
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="ai" data-avatar-val="🤖" onclick="setUiPref('aiAvatar','🤖')">🤖</button>
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="ai" data-avatar-val="🧠" onclick="setUiPref('aiAvatar','🧠')">🧠</button>
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="ai" data-avatar-val="🛸" onclick="setUiPref('aiAvatar','🛸')">🛸</button>
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="ai" data-avatar-val="🔮" onclick="setUiPref('aiAvatar','🔮')">🔮</button>
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="ai" data-avatar-val="🦉" onclick="setUiPref('aiAvatar','🦉')">🦉</button>
                                    <button type="button" class="btn btn-outline-secondary avatar-preset-btn ui-avatar-preset" data-avatar-type="ai" data-avatar-val="✨" onclick="setUiPref('aiAvatar','✨')">✨</button>
                                </div>
                                <input type="file" id="uiAiAvatarFile" accept="image/*" class="d-none" onchange="handleAvatarUpload('ai', this)">
                                <button type="button" class="btn btn-sm btn-outline-info py-1 px-2 w-100" onclick="document.getElementById('uiAiAvatarFile').click()">
                                    <i class="bi bi-upload me-1"></i><?= htmlspecialchars(I18n::t('ui_avatar_upload')) ?>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- 5. Interrupteurs -->
                    <div class="row g-2 pt-2 border-top border-secondary border-opacity-25">
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowCopyUser" onchange="setUiPref('showCopyUser', this.checked)"><label class="form-check-label" for="uiShowCopyUser"><?= htmlspecialchars(I18n::t('ui_toggle_copy_user')) ?></label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowCopyAi" onchange="setUiPref('showCopyAi', this.checked)"><label class="form-check-label" for="uiShowCopyAi"><?= htmlspecialchars(I18n::t('ui_toggle_copy_ai')) ?></label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowCopyExchange" onchange="setUiPref('showCopyExchange', this.checked)"><label class="form-check-label" for="uiShowCopyExchange"><?= htmlspecialchars(I18n::t('ui_toggle_copy_exchange')) ?></label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowCopyCode" onchange="setUiPref('showCopyCode', this.checked)"><label class="form-check-label" for="uiShowCopyCode"><?= htmlspecialchars(I18n::t('ui_toggle_copy_code')) ?></label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiAutoCollapse" onchange="setUiPref('autoCollapse', this.checked)"><label class="form-check-label" for="uiAutoCollapse"><?= htmlspecialchars(I18n::t('ui_toggle_auto_collapse')) ?></label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowDates" onchange="setUiPref('showDates', this.checked)"><label class="form-check-label" for="uiShowDates"><?= htmlspecialchars(I18n::t('ui_toggle_dates')) ?></label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowTokens" onchange="setUiPref('showTokens', this.checked)"><label class="form-check-label" for="uiShowTokens"><?= htmlspecialchars(I18n::t('ui_toggle_tokens')) ?></label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowPills" onchange="setUiPref('showPills', this.checked)"><label class="form-check-label" for="uiShowPills"><?= htmlspecialchars(I18n::t('ui_toggle_pills')) ?></label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowVoice" onchange="setUiPref('showVoice', this.checked)"><label class="form-check-label" for="uiShowVoice"><?= htmlspecialchars(I18n::t('ui_toggle_voice')) ?></label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiShowActions" onchange="setUiPref('showActions', this.checked)"><label class="form-check-label" for="uiShowActions"><?= htmlspecialchars(I18n::t('ui_toggle_actions')) ?></label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiFocusMode" onchange="setUiPref('focusMode', this.checked)"><label class="form-check-label" for="uiFocusMode"><?= htmlspecialchars(I18n::t('ui_toggle_focus')) ?></label></div></div>
                        <div class="col-6"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="uiNotifyDone" onchange="setUiPref('notifyDone', this.checked); if(this.checked) requestBrowserNotifPermission();"><label class="form-check-label" for="uiNotifyDone"><?= htmlspecialchars(I18n::t('ui_toggle_notify')) ?></label></div></div>
                    </div>
                </div>
                <div class="modal-footer border-secondary border-opacity-25 justify-content-between">
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="resetUiPrefs()"><i class="bi bi-arrow-counterclockwise me-1"></i><?= htmlspecialchars(I18n::t('ui_reset')) ?></button>
                    <button type="button" class="btn btn-sm btn-primary" data-bs-dismiss="modal"><?= htmlspecialchars(I18n::t('ui_close')) ?></button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODALE ÉTIQUETTES & CLASSEMENT -->
    <div class="modal fade" id="folderTagModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-secondary border-opacity-25">
                <div class="modal-header border-secondary border-opacity-25 py-2">
                    <h6 class="modal-title fw-bold mb-0"><i class="bi bi-tags text-primary me-2"></i><?= htmlspecialchars(I18n::t('folder_modal_title')) ?></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body small d-flex flex-column gap-3">
                    <div id="folderModalConvTitle" class="text-body-secondary text-truncate fw-semibold"></div>
                    <div>
                        <div class="text-body-secondary mb-2" style="font-size:0.75rem;"><?= htmlspecialchars(I18n::t('folder_modal_existing')) ?></div>
                        <div id="folderModalTagsList" class="d-flex flex-wrap gap-2"></div>
                    </div>
                    <form class="input-group input-group-sm" onsubmit="event.preventDefault(); applyNewFolderTag();">
                        <input type="text" id="folderModalNewInput" class="form-control bg-body-tertiary border-secondary border-opacity-25" maxlength="40" placeholder="<?= htmlspecialchars(I18n::t('folder_modal_new_placeholder')) ?>">
                        <button type="submit" class="btn btn-primary fw-semibold"><i class="bi bi-plus-lg me-1"></i><?= htmlspecialchars(I18n::t('folder_modal_apply')) ?></button>
                    </form>
                </div>
                <div class="modal-footer border-secondary border-opacity-25 py-2 justify-content-between">
                    <button type="button" id="folderModalClearBtn" class="btn btn-sm btn-outline-danger d-none" onclick="saveFolderTagForConv('')"><i class="bi bi-x-circle me-1"></i><?= htmlspecialchars(I18n::t('folder_modal_remove')) ?></button>
                    <button type="button" class="btn btn-sm btn-secondary ms-auto" data-bs-dismiss="modal"><?= htmlspecialchars(I18n::t('ui_close')) ?></button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODALE CONFIRMATION SUPPRESSION -->
    <div class="modal fade" id="deleteConvModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-danger border-opacity-25">
                <div class="modal-header border-secondary border-opacity-25 py-2">
                    <h6 class="modal-title fw-bold text-danger mb-0"><i class="bi bi-trash3 me-2"></i><?= htmlspecialchars(I18n::t('delete_modal_title')) ?></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body small">
                    <p class="text-body-secondary mb-2"><?= htmlspecialchars(I18n::t('delete_modal_desc')) ?></p>
                    <div id="deleteModalConvTitle" class="p-2 rounded bg-body-tertiary border border-secondary border-opacity-25 fw-semibold text-truncate"></div>
                </div>
                <div class="modal-footer border-secondary border-opacity-25 py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><?= htmlspecialchars(I18n::t('delete_modal_cancel')) ?></button>
                    <button type="button" id="deleteModalConfirmBtn" class="btn btn-sm btn-danger fw-semibold" onclick="confirmDeleteConversation()"><i class="bi bi-trash3 me-1"></i><?= htmlspecialchars(I18n::t('delete_modal_confirm')) ?></button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODALE GALERIE MÉDIAS -->
    <div class="modal fade" id="mediaGalleryModal" tabindex="-1">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-secondary border-opacity-25">
                <div class="modal-header border-secondary border-opacity-25 flex-wrap gap-2">
                    <h6 class="modal-title fw-bold mb-0"><i class="bi bi-images text-info me-2"></i><?= htmlspecialchars(I18n::t('gallery_title')) ?> <span id="galleryCountBadge" class="badge bg-secondary bg-opacity-25 text-body ms-1">0</span></h6>
                    <div class="d-flex align-items-center gap-2 ms-auto">
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-primary gallery-filter-btn" data-gfilter="all" onclick="setGalleryFilter('all')"><?= htmlspecialchars(I18n::t('gallery_filter_all')) ?></button>
                            <button type="button" class="btn btn-outline-secondary gallery-filter-btn" data-gfilter="image" onclick="setGalleryFilter('image')"><?= htmlspecialchars(I18n::t('gallery_filter_images')) ?></button>
                            <button type="button" class="btn btn-outline-secondary gallery-filter-btn" data-gfilter="video" onclick="setGalleryFilter('video')"><?= htmlspecialchars(I18n::t('gallery_filter_videos')) ?></button>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body">
                    <div id="mediaGalleryGrid" class="row g-3"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODALE APERÇU ARTEFACT LIVE (SPLIT-SCREEN HTML / SVG) -->
    <div class="modal fade" id="artifactPreviewModal" tabindex="-1">
        <div class="modal-dialog modal-xl modal-fullscreen-lg-down modal-dialog-centered">
            <div class="modal-content border-secondary border-opacity-25" style="height: 86vh;">
                <div class="modal-header border-secondary border-opacity-25 py-2 flex-wrap gap-2">
                    <h6 class="modal-title fw-bold mb-0"><i class="bi bi-window-sidebar text-primary me-2"></i><?= htmlspecialchars(I18n::t('chat_artifact_modal_title')) ?></h6>
                    <div class="d-flex align-items-center gap-1 ms-auto flex-wrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setArtifactViewport('desktop')" title="<?= htmlspecialchars(I18n::t('chat_artifact_desktop')) ?>"><i class="bi bi-laptop"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setArtifactViewport('mobile')" title="<?= htmlspecialchars(I18n::t('chat_artifact_mobile')) ?>"><i class="bi bi-phone"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleArtifactSplit()" title="<?= htmlspecialchars(I18n::t('chat_artifact_toggle_code')) ?>"><i class="bi bi-layout-split"></i> <?= htmlspecialchars(I18n::t('chat_artifact_code')) ?></button>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="downloadCurrentArtifact()" title="<?= htmlspecialchars(I18n::t('chat_artifact_download')) ?>"><i class="bi bi-download"></i> .html</button>
                        <button type="button" class="btn-close ms-1" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2 d-flex gap-2 overflow-hidden" style="min-height: 0;">
                    <div id="artifactCodePane" class="d-none flex-column border border-secondary border-opacity-25 rounded overflow-hidden" style="width: 44%; min-width: 260px;">
                        <textarea id="artifactCodeEditor" class="form-control border-0 bg-body-tertiary font-monospace small flex-grow-1" style="resize:none;" oninput="renderArtifactFromEditor()"></textarea>
                    </div>
                    <div id="artifactFrameWrap" class="flex-grow-1 h-100 bg-white rounded overflow-hidden">
                        <iframe id="artifactFrame" sandbox="allow-scripts" class="w-100 h-100 border-0"></iframe>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODALE PILOTAGE GPU / VRAM -->
    <div class="modal fade" id="gpuControlModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-secondary border-opacity-25">
                <div class="modal-header border-secondary border-opacity-25">
                    <h6 class="modal-title fw-bold"><i class="bi bi-gpu-card text-success me-2"></i><?= htmlspecialchars(I18n::t('gpu_modal_title')) ?></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body small d-flex flex-column gap-3">
                    <div class="p-3 rounded bg-body-tertiary border border-secondary border-opacity-25">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span id="gpuModalName" class="fw-bold">RTX GPU</span>
                            <span id="gpuModalStateBadge" class="badge bg-secondary">...</span>
                        </div>
                        <div class="d-flex justify-content-between text-body-secondary mb-1">
                            <span><?= htmlspecialchars(I18n::t('gpu_vram_label')) ?></span>
                            <span id="gpuModalVramText" class="font-monospace fw-semibold">-</span>
                        </div>
                        <div class="progress mb-2" style="height: 8px; background-color: var(--progress-bg);">
                            <div id="gpuModalVramBar" class="progress-bar bg-success" style="width: 0%"></div>
                        </div>
                        <div class="d-flex justify-content-between text-body-secondary">
                            <span><?= htmlspecialchars(I18n::t('gpu_active_model')) ?> <strong id="gpuModalActiveModel" class="text-body">-</strong></span>
                            <span><i class="bi bi-thermometer-half me-1"></i><span id="gpuModalTemp">-</span> · GPU <span id="gpuModalUtil">-</span></span>
                        </div>
                        <div id="gpuModalIdleInfo" class="text-body-secondary mt-1 d-none" style="font-size: 0.74rem;"></div>
                    </div>

                    <div id="gpuControlActions" class="d-flex flex-column gap-2 d-none">
                        <button type="button" class="btn btn-primary btn-sm fw-semibold py-2" onclick="triggerVramAction('preload_qwen4')">
                            <i class="bi bi-lightning-charge-fill me-1"></i><?= htmlspecialchars(I18n::t('gpu_preload_qwen4')) ?>
                        </button>
                        <button type="button" class="btn btn-outline-warning btn-sm fw-semibold py-2" onclick="triggerVramAction('unload_all')">
                            <i class="bi bi-trash3 me-1"></i><?= htmlspecialchars(I18n::t('gpu_unload_all')) ?>
                        </button>
                        <div id="gpuActionFeedback" class="small text-center d-none"></div>
                    </div>
                </div>
                <div class="modal-footer border-secondary border-opacity-25 justify-content-between">
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="refreshGpuStatus(true)"><i class="bi bi-arrow-clockwise me-1"></i><?= htmlspecialchars(I18n::t('gpu_refresh')) ?></button>
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal"><?= htmlspecialchars(I18n::t('ui_close')) ?></button>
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
        const IS_ADMIN = <?= json_encode(($user['role'] ?? '') === 'admin') ?>;

        let currentConversationId = '';
        let currentConversationSystemPrompt = '';
        let currentConversationCredits = 0;

        function formatCreditsEur(credits) {
            const c = Number(credits || 0);
            if (c <= 0) return '0 €';
            const eur = c / 1000000;
            if (eur < 0.01) return eur.toFixed(4) + ' €';
            if (eur < 1) return eur.toFixed(3) + ' €';
            return eur.toFixed(2) + ' €';
        }

        function updateConversationCostDisplay(totalCredits) {
            currentConversationCredits = Math.max(0, Number(totalCredits || 0));
            const badge = document.getElementById('convCostBadge');
            if (badge) {
                if (currentConversationCredits > 0) {
                    badge.textContent = `💬 ${formatCreditsEur(currentConversationCredits)}`;
                    badge.classList.remove('d-none');
                } else {
                    badge.classList.add('d-none');
                }
            }
            if (currentConversationId) {
                const item = document.querySelector(`.conv-item[data-id="${currentConversationId}"]`);
                if (item) {
                    item.dataset.credits = String(currentConversationCredits);
                    if (currentConversationCredits > 0 && document.getElementById('convCostBadge')) {
                        let cBadge = item.querySelector('.conv-cost-badge');
                        if (!cBadge) {
                            let wrap = item.querySelector('.conv-meta-badges') || item.querySelector('.conv-main-area > div');
                            if (wrap) {
                                cBadge = document.createElement('span');
                                cBadge.className = 'badge bg-success bg-opacity-10 text-success font-monospace conv-cost-badge';
                                cBadge.style.fontSize = '0.64rem';
                                wrap.appendChild(cBadge);
                            }
                        }
                        if (cBadge) cBadge.textContent = formatCreditsEur(currentConversationCredits);
                    }
                }
            }
        }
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
                const codeEl = pre.querySelector('code');
                if (!codeEl) return;

                if (!pre.querySelector('.code-copy-btn')) {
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
                }

                // Bouton Aperçu Artefact Live pour HTML / SVG
                if (!pre.querySelector('.code-preview-btn')) {
                    const rawCode = (codeEl.innerText || '').trim();
                    const cls = (codeEl.className || '').toLowerCase();
                    const isSvg = cls.includes('language-svg') || /^<svg[\s>]/i.test(rawCode);
                    const isHtml = cls.includes('language-html') || /^<!doctype\s+html/i.test(rawCode) || /^<html[\s>]/i.test(rawCode)
                        || (/<(div|section|main|canvas|style|script|body|table|form)\b/i.test(rawCode) && /<\/[a-z]+>/i.test(rawCode));
                    if (isSvg || isHtml) {
                        const prevBtn = document.createElement('button');
                        prevBtn.type = 'button';
                        prevBtn.className = 'code-preview-btn';
                        prevBtn.innerHTML = `<i class="bi bi-eye me-1"></i>${escapeHtml(I18N.chat_artifact_preview)}`;
                        prevBtn.onclick = () => openArtifactPreview(codeEl.innerText, isSvg);
                        pre.appendChild(prevBtn);
                    }
                }
            });

            enhanceResponseMedia(container);
        }

        function enhanceResponseMedia(container = document) {
            container.querySelectorAll('.ai-response-body img, img').forEach(img => {
                if (!img.closest('.ai-response-body')) return;
                if (img.dataset.chainEnhanced === '1') return;
                const src = img.getAttribute('src') || '';
                const m = src.match(/\/(?:api\/media|generated)\/((?:img|zimg)_[a-zA-Z0-9_.-]+\.(?:png|jpg|jpeg|webp))/i);
                if (!m) return;
                img.dataset.chainEnhanced = '1';
                const fname = m[1];

                const bar = document.createElement('div');
                bar.className = 'media-chain-bar';
                bar.innerHTML = `
                    <button type="button" class="btn btn-sm btn-outline-info py-0 px-2" style="font-size:0.75rem;" onclick="chainGeneratedImage('${escapeHtml(fname)}', 'edit')">
                        <i class="bi bi-magic me-1"></i>${escapeHtml(I18N.chat_img_edit)}
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-warning py-0 px-2" style="font-size:0.75rem;" onclick="chainGeneratedImage('${escapeHtml(fname)}', 'video')">
                        <i class="bi bi-film me-1"></i>${escapeHtml(I18N.chat_img_animate)}
                    </button>
                    <a href="${escapeHtml(src)}" download="${escapeHtml(fname)}" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:0.75rem;">
                        <i class="bi bi-download me-1"></i>${escapeHtml(I18N.chat_img_download)}
                    </a>
                `;
                img.insertAdjacentElement('afterend', bar);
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

        function formatResponseDuration(ms, startSql = '', endSql = '') {
            const numMs = Number(ms || 0);
            if (numMs > 0 && numMs < 3600000) {
                return `⏱ ${(numMs / 1000).toFixed(1)}s`;
            }
            if (startSql && endSql) {
                const t1 = new Date(String(startSql).replace(' ', 'T')).getTime();
                const t2 = new Date(String(endSql).replace(' ', 'T')).getTime();
                if (!isNaN(t1) && !isNaN(t2)) {
                    const diffSec = Math.max(0, Math.round((t2 - t1) / 1000));
                    if (diffSec <= 3600) {
                        return diffSec < 1 ? '⏱ <1s' : `⏱ ${diffSec}s`;
                    }
                }
            }
            return '';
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
        tx.addEventListener('paste', function(e) {
            const items = e.clipboardData?.items;
            if (!items || !items.length) return;
            const pastedFiles = [];
            for (const item of items) {
                if (item.kind === 'file' && item.type.startsWith('image/')) {
                    const blob = item.getAsFile();
                    if (blob) {
                        const ext = (blob.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
                        const named = new File([blob], `capture_${Date.now()}.${ext}`, { type: blob.type });
                        pastedFiles.push(named);
                    }
                }
            }
            if (pastedFiles.length > 0) {
                e.preventDefault();
                handleFileSelect(pastedFiles);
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
            const cmpDesk = document.getElementById('compressConvBtnDesktop');
            const cmpMob  = document.getElementById('compressConvBtnMobile');
            if (show) {
                btnDesk?.classList.remove('d-none');
                btnMob?.classList.remove('d-none');
                cmpDesk?.classList.remove('d-none');
                cmpMob?.classList.remove('d-none');
            } else {
                btnDesk?.classList.add('d-none');
                btnMob?.classList.add('d-none');
                cmpDesk?.classList.add('d-none');
                cmpMob?.classList.add('d-none');
            }
        }

        async function compressCurrentConversation(btn) {
            if (!currentConversationId || isStreaming) return;
            const origHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
            }
            try {
                const modelId = document.getElementById('modelSelector')?.value || 0;
                const res = await fetch(`${BASE_URL}/api/conversations/${currentConversationId}/compress`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ model_id: modelId })
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Erreur compression');
                if (data.summarized_count > 0) {
                    alert((I18N.chat_compress_success || 'Context compressed!').replace('{count}', data.summarized_count).replace('{tokens}', data.tokens_saved_est));
                } else {
                    alert(data.message || I18N.chat_compress_short);
                }
            } catch (e) {
                alert(e.message);
            } finally {
                if (btn) {
                    btn.innerHTML = origHtml;
                    btn.disabled = false;
                }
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
            card.dataset.attachments = JSON.stringify(attachments || []);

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
                    <div class="card-collapse-bar d-flex align-items-center justify-content-between gap-2" role="button" onclick="this.closest('.exchange-card').classList.add('collapsed-view')" title="${escapeHtml(I18N.card_collapse)}">
                        <div class="d-flex align-items-center gap-2 text-truncate">
                            <i class="bi bi-chevron-down text-body-secondary"></i>
                            <span class="text-body-secondary text-truncate">${escapeHtml(summaryTitle)}</span>
                        </div>
                        <span class="badge bg-secondary bg-opacity-25 text-body-secondary flex-shrink-0"><i class="bi bi-arrows-collapse me-1"></i>${escapeHtml(I18N.card_collapse)}</span>
                    </div>

                    <div class="msg-user-block d-flex align-items-start justify-content-between gap-2 mb-3 pb-3 border-bottom border-secondary border-opacity-10">
                        <div class="msg-user-row d-flex align-items-start gap-2 flex-grow-1" style="min-width: 0;">
                            <div class="badge bg-primary bg-opacity-25 text-primary rounded-circle flex-shrink-0 chat-avatar-box user-avatar-slot">${renderAvatarInner(uiPrefs.userAvatar, 'user')}</div>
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
                                    <button type="button" class="btn btn-sm btn-outline-secondary border-0 text-body-secondary py-0 px-2 btn-copy-user" onclick="copyUserMessage(this)" title="${escapeHtml(I18N.chat_copy_user_title)}">
                                        <i class="bi bi-copy me-1"></i>${escapeHtml(I18N.card_copy)}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary border-0 text-body-secondary py-0 px-2 btn-reuse-prompt" onclick="reuseUserPrompt(this)" title="${escapeHtml(I18N.chat_reuse_title)}">
                                        <i class="bi bi-pencil-square me-1"></i>${escapeHtml(I18N.chat_reuse)}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="msg-ai-block">
                        <div class="msg-ai-row d-flex align-items-start gap-2">
                            <div class="badge bg-info bg-opacity-25 text-info rounded-circle flex-shrink-0 chat-avatar-box ai-avatar-slot">${renderAvatarInner(uiPrefs.aiAvatar, 'ai')}</div>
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
                                    <button type="button" class="btn btn-sm btn-outline-secondary border-0 text-body-secondary py-0 px-2 btn-copy-exchange" onclick="copyExchangePair(this)" title="${escapeHtml(I18N.chat_copy_exchange_title)}">
                                        <i class="bi bi-files me-1"></i>${escapeHtml(I18N.chat_copy_exchange)}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary border-0 text-body-secondary py-0 px-2 btn-regen-ai" onclick="regenerateFromCard(this)" title="${escapeHtml(I18N.chat_regenerate_title)}">
                                        <i class="bi bi-arrow-clockwise me-1"></i>${escapeHtml(I18N.chat_regenerate)}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary border-0 text-body-secondary py-0 px-2 btn-speak-ai" onclick="toggleSpeakResponse(this)" title="${escapeHtml(I18N.chat_listen_title)}">
                                        <i class="bi bi-volume-up me-1"></i>${escapeHtml(I18N.chat_listen)}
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

        function formatShortConvDate(rawDate) {
            if (!rawDate) return '';
            const d = new Date(String(rawDate).replace(' ', 'T'));
            if (isNaN(d.getTime())) return '';
            const pad = n => String(n).padStart(2, '0');
            if (CURRENT_LANG === 'en') {
                return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
            }
            return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${String(d.getFullYear()).slice(-2)}`;
        }

        function buildSidebarItemHtml(id, title, isPinned = false, folder = '', createdAt = null, credits = null) {
            const existingEl = document.querySelector(`.conv-item[data-id="${id}"]`);
            const rawCreated = createdAt !== null ? createdAt : (existingEl?.dataset.created || '');
            const numCredits = credits !== null ? Number(credits || 0) : Number(existingEl?.dataset.credits || 0);
            const shortDate = formatShortConvDate(rawCreated);
            const showPricing = !!document.getElementById('convCostBadge');

            const iconCls = isPinned ? 'bi-pin-angle-fill text-warning' : 'bi-chat-left-text text-body-secondary';
            const pinBtnCls = isPinned ? 'text-warning' : 'text-body-secondary';
            const pinIconCls = isPinned ? 'bi-pin-fill' : 'bi-pin-angle';
            const pinTitle = isPinned ? I18N.chat_unpin : I18N.chat_pin;
            const normFolder = normalizeFolderTag(folder);
            const folderBtnCls = normFolder ? 'text-primary' : 'text-body-secondary';
            const dateBadge = shortDate ? `<span class="text-body-secondary conv-date-badge" style="font-size:0.64rem;" title="${escapeHtml(rawCreated)}">${escapeHtml(shortDate)}</span>` : '';
            const folderBadge = normFolder ? `<span class="badge bg-primary bg-opacity-25 text-primary conv-folder-badge" style="font-size:0.65rem;">${escapeHtml(displayFolderLabel(normFolder))}</span>` : '';
            const costBadge = (showPricing && numCredits > 0) ? `<span class="badge bg-success bg-opacity-10 text-success font-monospace conv-cost-badge" style="font-size:0.64rem;">${escapeHtml(formatCreditsEur(numCredits))}</span>` : '';

            const aiRenameBtnHtml = IS_ADMIN ? `
                    <button class="btn btn-sm btn-link text-info p-0 px-1 conv-ai-rename-btn"
                            onclick="aiRenameConversation('${escapeHtml(id)}', event, this)"
                            title="${escapeHtml(I18N.chat_ai_rename || 'AI Rename')}">
                        <i class="bi bi-stars small"></i>
                    </button>` : '';

            return `
                <div class="d-flex align-items-center min-w-0 conv-main-area"
                     role="button"
                     onclick="loadConversation('${escapeHtml(id)}')"
                     ondblclick="startRenameConversation('${escapeHtml(id)}', event)">
                    <i class="bi ${iconCls} me-2 flex-shrink-0 conv-icon"></i>
                    <div class="text-truncate small fw-medium flex-grow-1 min-w-0 conv-title-text" title="${escapeHtml(title)}">${escapeHtml(title)}</div>
                </div>
                <div class="d-flex align-items-center justify-content-between gap-1">
                    <div class="d-flex align-items-center gap-1 flex-wrap min-w-0 conv-meta-badges"
                         role="button"
                         onclick="loadConversation('${escapeHtml(id)}')">
                        ${dateBadge}${folderBadge}${costBadge}
                    </div>
                    <div class="d-flex align-items-center gap-1 flex-shrink-0 conv-actions">
                        <button class="btn btn-sm btn-link p-0 px-1 ${folderBtnCls}"
                                onclick="assignConversationFolder('${escapeHtml(id)}', event)"
                                title="${escapeHtml(I18N.chat_folder_assign_title)}">
                            <i class="bi bi-folder2 small"></i>
                        </button>
                        <button class="btn btn-sm btn-link p-0 px-1 ${pinBtnCls} conv-pin-btn"
                                onclick="togglePinConversation('${escapeHtml(id)}', event)"
                                title="${escapeHtml(pinTitle)}">
                            <i class="bi ${pinIconCls} small"></i>
                        </button>${aiRenameBtnHtml}
                        <button class="btn btn-sm btn-link text-body-secondary p-0 px-1"
                                onclick="startRenameConversation('${escapeHtml(id)}', event)"
                                title="${escapeHtml(I18N.chat_rename)}">
                            <i class="bi bi-pencil small"></i>
                        </button>
                        <button class="btn btn-sm btn-link text-body-secondary p-0 px-1"
                                onclick="exportConversationJson('${escapeHtml(id)}', event)"
                                title="${escapeHtml(I18N.chat_export_json_title)}">
                            <i class="bi bi-download small"></i>
                        </button>
                        <button class="btn btn-sm btn-link text-body-secondary p-0 px-1"
                                onclick="deleteConversation('${escapeHtml(id)}', event)"
                                title="${escapeHtml(I18N.chat_delete)}">
                            <i class="bi bi-trash3 small"></i>
                        </button>
                    </div>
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
                item.className = 'list-group-item list-group-item-action bg-transparent border-0 rounded d-flex flex-column gap-1 py-2 px-2 conv-item active-conv';
                item.dataset.id = convId;
                item.dataset.pinned = '0';
                item.dataset.folder = '';
                item.dataset.credits = '0';
                item.dataset.created = ts;
                item.dataset.updated = ts;
                item.innerHTML = buildSidebarItemHtml(convId, title, false, '', ts, 0);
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
            item.innerHTML = buildSidebarItemHtml(convId, currentTitle, isPinned, item.dataset.folder || '');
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
                const folder = item.dataset.folder || '';

                if (!save || !newTitle || newTitle === oldTitle) {
                    item.innerHTML = buildSidebarItemHtml(convId, oldTitle, isPinned, folder);
                    return;
                }

                item.innerHTML = buildSidebarItemHtml(convId, newTitle, isPinned, folder);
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

        async function aiRenameConversation(convId, event, btn) {
            if (event) event.stopPropagation();
            if (!IS_ADMIN || !convId) return;
            const item = document.querySelector(`.conv-item[data-id="${convId}"]`);
            if (!item) return;

            const origHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm" style="width:0.75rem;height:0.75rem;" role="status"></span>';
            }
            try {
                const res = await fetch(`${BASE_URL}/api/conversations/${convId}/auto-rename`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({})
                });
                const data = await res.json();
                if (!res.ok || !data.title) {
                    throw new Error(data.error || I18N.chat_ai_rename_error || 'Erreur renommage IA');
                }
                const isPinned = item.dataset.pinned === '1';
                const folder = item.dataset.folder || '';
                item.innerHTML = buildSidebarItemHtml(convId, data.title, isPinned, folder);
            } catch (e) {
                alert(e.message || I18N.chat_ai_rename_error || 'Erreur renommage IA');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
            }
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
                btn.title = I18N.chat_stop_btn;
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
            const expectedCardsCount = document.querySelectorAll('#cardsContainer .exchange-card').length;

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
                        attachments: attachmentIds,
                        web_search: webSearchEnabled,
                        media_options: collectMediaOptions()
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
                        } else if (eventType === 'web_search') {
                            const existingBadge = responseBody.parentElement?.querySelector('.web-search-status-banner');
                            if (existingBadge) existingBadge.remove();
                            const banner = document.createElement('div');
                            banner.className = 'web-search-status-banner mt-2 mb-1';
                            if (payload.ok) {
                                const txt = (I18N.chat_ws_badge_ok || 'Web Search OK — {count} ({provider})')
                                    .replace('{count}', payload.count)
                                    .replace('{provider}', payload.provider || 'Web');
                                const qPart = payload.query ? ` · « ${payload.query} »` : '';
                                banner.innerHTML = `<span class="badge bg-success bg-opacity-25 text-success border border-success border-opacity-25 fw-normal text-wrap text-start"><i class="bi bi-shield-check me-1"></i>${escapeHtml(txt + qPart)}</span>`;
                            } else {
                                const msg = payload.has_api
                                    ? (I18N.chat_ws_badge_fail_api || 'Web Search: no results.')
                                    : (I18N.chat_ws_badge_fail_free || 'Free Web Search failed — add a Tavily or Brave key in Admin → BYOK.');
                                banner.innerHTML = `<div class="alert alert-warning py-1 px-2 mb-0 small d-inline-flex align-items-center gap-1" style="font-size:0.78rem;"><i class="bi bi-exclamation-triangle-fill"></i><span>${escapeHtml(msg)}</span></div>`;
                            }
                            responseBody.insertAdjacentElement('beforebegin', banner);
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
                            const durStr = formatResponseDuration(payload.duration_ms || (Date.now() - startedAt));
                            costLabel.innerHTML += `${payload.tokens_in + payload.tokens_out} ${I18N.card_tokens}${durStr ? ' · ' + durStr : ''}`;
                            if (aiTimeEl) {
                                const aiTs = payload.ai_created_at || nowSqlString();
                                aiTimeEl.innerHTML = `<i class="bi bi-clock me-1"></i>${escapeHtml(formatMessageDateTime(aiTs))}`;
                                bumpConversationInSidebar(currentConversationId, null, aiTs);
                            }
                            updateQuotaDisplay(payload.credits_balance, payload.credits_limit);
                            if (payload.credits_deducted) {
                                updateConversationCostDisplay(currentConversationCredits + Number(payload.credits_deducted || 0));
                            }
                            highlightCodeBlocks(responseBody);
                            const totalSec = Math.round((Date.now() - startedAt) / 1000);
                            if (totalSec >= 8) {
                                notifyGenerationComplete(modelLabel.textContent || 'IA', totalSec);
                            }
                            refreshGpuStatus(false);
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
                        responseBody.innerHTML = renderMarkdown(accumulatedText) + `<div class="text-warning small mt-2"><i class="bi bi-stop-circle me-1"></i>${escapeHtml(I18N.chat_stopped)}</div>`;
                        highlightCodeBlocks(responseBody);
                    } else {
                        responseBody.innerHTML = `<div class="alert alert-warning py-2 small mb-0"><i class="bi bi-stop-circle me-1"></i>${escapeHtml(I18N.chat_cancelled)}</div>`;
                    }
                } else if (currentConversationId && /failed to fetch|load failed|network|aborted|fetch/i.test(String(err.message || ''))) {
                    // Connexion interrompue (ex: téléphone passé en veille ou changement d'app sur Edge) -> reprise auto sans recharger !
                    startAutoRecovery({
                        conversationId: currentConversationId,
                        expectedAssistantIndex: expectedCardsCount - 1,
                        responseBody,
                        costLabel,
                        aiTimeEl,
                        modelLabel,
                        startedAt
                    });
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

            closeSidebarIfUnpinned();

            const container = document.getElementById('cardsContainer');
            container.innerHTML = '';

            const res = await fetch(`${BASE_URL}/api/conversations/${convId}`);
            const data = await res.json();
            if (!res.ok) return;

            currentConversationSystemPrompt = data.conversation.system_prompt || '';
            document.getElementById('convSystemPromptInput').value = currentConversationSystemPrompt;

            const msgs = data.messages || [];
            let convCreditsSum = 0;
            for (let i = 0; i < msgs.length; i++) {
                convCreditsSum += Number(msgs[i].credits_deducted || 0);
                if (msgs[i].role === 'user') {
                    const userText = msgs[i].content;
                    const userDate = msgs[i].created_at || '';
                    const nextMsg = (msgs[i + 1] && msgs[i + 1].role === 'assistant') ? msgs[i + 1] : null;
                    if (nextMsg) convCreditsSum += Number(nextMsg.credits_deducted || 0);
                    const aiText = nextMsg ? nextMsg.content : '';
                    const aiDate = nextMsg ? (nextMsg.created_at || '') : '';
                    const durStr = nextMsg ? formatResponseDuration(nextMsg.response_time_ms, userDate, aiDate) : '';
                    const tokens = nextMsg ? `${(parseInt(nextMsg.tokens_input || 0) + parseInt(nextMsg.tokens_output || 0))} ${I18N.card_tokens}${durStr ? ' · ' + durStr : ''}` : '';
                    createExchangeCard(userText, msgs[i].attachments || [], aiText, tokens, userDate, aiDate);
                    if (nextMsg) i++;
                }
            }
            updateConversationCostDisplay(convCreditsSum);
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

        async function exportConversationJson(convId, event) {
            if (event) event.stopPropagation();
            try {
                const res = await fetch(`${BASE_URL}/api/conversations/${convId}`);
                const data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Export error');

                const conv = data.conversation || {};
                const title = conv.title || 'conversation';
                const payload = {
                    format: 'vanill-ia-chat-export-v1',
                    exported_at: new Date().toISOString(),
                    conversation: {
                        id: conv.id || convId,
                        title: title,
                        folder: conv.folder || null,
                        system_prompt: conv.custom_system_prompt || null,
                        context_summary: conv.context_summary || null,
                        created_at: conv.created_at || null,
                        updated_at: conv.updated_at || null
                    },
                    messages: (data.messages || []).map(m => {
                        const entry = {
                            role: m.role,
                            content: m.content || '',
                            created_at: m.created_at || null
                        };
                        if (m.model_name) entry.model = m.model_name;
                        if (Array.isArray(m.attachments) && m.attachments.length > 0) {
                            entry.attachments = m.attachments.map(a => a.name || a.filename || a);
                        }
                        return entry;
                    })
                };

                const slug = title.toLowerCase().replace(/[^a-z0-9]+/gi, '-').replace(/^-+|-+$/g, '').slice(0, 48) || 'conversation';
                const dateTag = new Date().toISOString().slice(0, 10);
                const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json;charset=utf-8' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = `${slug}_${dateTag}.json`;
                document.body.appendChild(a);
                a.click();
                a.remove();
                setTimeout(() => URL.revokeObjectURL(url), 1000);
            } catch (e) {
                alert(e.message || 'Export error');
            }
        }

        let pendingDeleteConvId = '';

        function deleteConversation(convId, event) {
            if (event) event.stopPropagation();
            pendingDeleteConvId = convId;
            const item = document.querySelector(`.conv-item[data-id="${convId}"]`);
            const title = item?.querySelector('.conv-title-text')?.textContent?.trim() || 'Conversation';
            const titleEl = document.getElementById('deleteModalConvTitle');
            if (titleEl) titleEl.textContent = title;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteConvModal')).show();
        }

        async function confirmDeleteConversation() {
            const convId = pendingDeleteConvId;
            if (!convId) return;
            pendingDeleteConvId = '';
            const modalEl = document.getElementById('deleteConvModal');
            bootstrap.Modal.getInstance(modalEl)?.hide();
            await fetch(`${BASE_URL}/api/conversations/${convId}/delete`, { method: 'POST' });
            document.querySelector(`.conv-item[data-id="${convId}"]`)?.remove();
            rebuildFolderFilterBar();
            if (currentConversationId === convId) startNewConversation();
        }

        function startNewConversation() {
            closeSidebarIfUnpinned();
            currentConversationId = '';
            currentConversationSystemPrompt = '';
            updateConversationCostDisplay(0);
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

        async function copyExchangePair(btn) {
            const card = btn.closest('.exchange-card');
            if (!card) return;
            const userText = (card.querySelector('.user-prompt-text')?.innerText || '').trim();
            const modelName = (card.querySelector('.ai-model-label')?.innerText || 'AI').trim();
            const bodyClone = card.querySelector('.ai-response-body')?.cloneNode(true);
            let aiText = '';
            if (bodyClone) {
                bodyClone.querySelectorAll('.code-copy-btn, .code-preview-btn, .media-chain-bar').forEach(el => el.remove());
                aiText = bodyClone.innerText.trim();
            }
            const combined = `**${I18N.card_you || 'Vous'} :**\n${userText}\n\n**${modelName} :**\n${aiText}`;
            await copyTextToClipboard(combined);
            btn.innerHTML = `<i class="bi bi-check2 text-success me-1"></i> ${escapeHtml(I18N.card_copied)}`;
            setTimeout(() => btn.innerHTML = `<i class="bi bi-files me-1"></i>${escapeHtml(I18N.chat_copy_exchange)}`, 1800);
        }

        async function copyCardResponse(btn) {
            const body = btn.closest('.flex-grow-1').querySelector('.ai-response-body').cloneNode(true);
            body.querySelectorAll('.code-copy-btn, .code-preview-btn, .media-chain-bar').forEach(el => el.remove());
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
            glow: 'prism',
            layout: 'cards',
            userAlign: 'left',
            aiAlign: 'left',
            chatWidth: '840px',
            fontSize: '0.9rem',
            userBg: '',
            aiBg: '',
            userAvatar: '',
            aiAvatar: '',
            accent: '#0d6efd',
            showCopyUser: true,
            showCopyAi: true,
            showCopyExchange: true,
            showCopyCode: true,
            autoCollapse: true,
            showDates: true,
            showTokens: true,
            showPills: true,
            showVoice: true,
            showActions: true,
            focusMode: false,
            notifyDone: true,
            sidebarPinned: false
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

        function renderAvatarInner(val, type) {
            const v = (typeof val === 'string') ? val.trim() : '';
            if (v.startsWith('data:image/')) {
                return `<img src="${escapeHtml(v)}" class="chat-avatar-img" alt="">`;
            }
            if (v) {
                return `<span style="font-size:1rem;line-height:1;">${escapeHtml(v)}</span>`;
            }
            return `<i class="bi ${type === 'user' ? 'bi-person-fill' : 'bi-stars'}"></i>`;
        }

        function handleAvatarUpload(type, input) {
            const file = input?.files?.[0];
            if (!file) return;
            if (!file.type || !file.type.startsWith('image/')) {
                input.value = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = (ev) => {
                const img = new Image();
                img.onload = () => {
                    const size = 96;
                    const canvas = document.createElement('canvas');
                    canvas.width = size;
                    canvas.height = size;
                    const ctx = canvas.getContext('2d');
                    const minDim = Math.min(img.width, img.height);
                    const sx = (img.width - minDim) / 2;
                    const sy = (img.height - minDim) / 2;
                    ctx.drawImage(img, sx, sy, minDim, minDim, 0, 0, size, size);
                    let dataUrl = '';
                    try {
                        dataUrl = canvas.toDataURL('image/webp', 0.82);
                    } catch (e) {}
                    if (!dataUrl || !dataUrl.startsWith('data:image/webp')) {
                        dataUrl = canvas.toDataURL('image/jpeg', 0.84);
                    }
                    setUiPref(type === 'user' ? 'userAvatar' : 'aiAvatar', dataUrl);
                };
                img.src = ev.target.result;
            };
            reader.readAsDataURL(file);
            input.value = '';
        }

        function applyUiPrefs() {
            const b = document.body;
            const root = document.documentElement;
            const isLight = root.getAttribute('data-bs-theme') === 'light';

            if (uiPrefs.glow === 'apple') uiPrefs.glow = 'prism';
            b.setAttribute('data-ui-vibe', uiPrefs.vibe || 'default');
            b.setAttribute('data-ui-glow', uiPrefs.glow || 'prism');
            b.setAttribute('data-ui-layout', uiPrefs.layout || 'cards');
            b.setAttribute('data-ui-user-align', uiPrefs.userAlign || 'left');
            b.setAttribute('data-ui-ai-align', uiPrefs.aiAlign || 'left');
            b.setAttribute('data-show-copy-user', uiPrefs.showCopyUser ? '1' : '0');
            b.setAttribute('data-show-copy-ai', uiPrefs.showCopyAi ? '1' : '0');
            b.setAttribute('data-show-copy-exchange', uiPrefs.showCopyExchange !== false ? '1' : '0');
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

            const userAvHtml = renderAvatarInner(uiPrefs.userAvatar, 'user');
            const aiAvHtml = renderAvatarInner(uiPrefs.aiAvatar, 'ai');
            document.querySelectorAll('.user-avatar-slot').forEach(el => { el.innerHTML = userAvHtml; });
            document.querySelectorAll('.ai-avatar-slot').forEach(el => { el.innerHTML = aiAvHtml; });

            applySidebarPinState();
            syncUiModalControls();
        }

        function isSidebarDocked() {
            return !!uiPrefs.sidebarPinned && window.innerWidth >= 992;
        }

        function closeSidebarIfUnpinned() {
            if (isSidebarDocked()) return;
            const offcanvasEl = document.getElementById('sidebarHistory');
            if (offcanvasEl) {
                const instance = bootstrap.Offcanvas.getInstance(offcanvasEl);
                if (instance) instance.hide();
            }
        }

        function applySidebarPinState() {
            const docked = isSidebarDocked();
            document.body.setAttribute('data-sidebar-pinned', docked ? '1' : '0');
            const offcanvasEl = document.getElementById('sidebarHistory');
            if (docked && offcanvasEl) {
                const instance = bootstrap.Offcanvas.getInstance(offcanvasEl);
                if (instance) {
                    try { instance.hide(); } catch (e) {}
                }
                offcanvasEl.classList.remove('show', 'hiding', 'showing');
                document.querySelectorAll('.offcanvas-backdrop').forEach(el => el.remove());
                document.body.style.overflow = '';
                document.body.style.paddingRight = '';
            }
            const pinBtn = document.getElementById('sidebarPinBtn');
            if (pinBtn) {
                pinBtn.innerHTML = docked
                    ? '<i class="bi bi-pin-angle-fill text-primary"></i>'
                    : '<i class="bi bi-pin-angle"></i>';
                pinBtn.title = docked ? (I18N.chat_sidebar_unpin || 'Unpin') : (I18N.chat_sidebar_pin || 'Pin');
            }
            const toggleBtn = document.getElementById('sidebarToggleBtn');
            if (toggleBtn) {
                toggleBtn.classList.toggle('text-primary', docked);
            }
        }

        function toggleSidebarPin() {
            setUiPref('sidebarPinned', !uiPrefs.sidebarPinned, true);
        }

        function toggleSidebarDrawer() {
            if (isSidebarDocked()) {
                setUiPref('sidebarPinned', false, true);
                return;
            }
            const offcanvasEl = document.getElementById('sidebarHistory');
            if (offcanvasEl) {
                bootstrap.Offcanvas.getOrCreateInstance(offcanvasEl).toggle();
            }
        }

        window.addEventListener('resize', () => {
            if (typeof applySidebarPinState === 'function') applySidebarPinState();
        });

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
            setChk('uiShowCopyExchange', uiPrefs.showCopyExchange !== false);
            setChk('uiShowCopyCode', uiPrefs.showCopyCode);
            setChk('uiAutoCollapse', uiPrefs.autoCollapse);
            setChk('uiShowDates', uiPrefs.showDates);
            setChk('uiShowTokens', uiPrefs.showTokens);
            setChk('uiShowPills', uiPrefs.showPills);
            setChk('uiShowVoice', uiPrefs.showVoice);
            setChk('uiShowActions', uiPrefs.showActions);
            setChk('uiFocusMode', uiPrefs.focusMode);
            setChk('uiNotifyDone', uiPrefs.notifyDone !== false);

            const uPrev = document.getElementById('uiUserAvatarPreview');
            if (uPrev) uPrev.innerHTML = renderAvatarInner(uiPrefs.userAvatar, 'user');
            const aPrev = document.getElementById('uiAiAvatarPreview');
            if (aPrev) aPrev.innerHTML = renderAvatarInner(uiPrefs.aiAvatar, 'ai');
            document.querySelectorAll('.ui-avatar-preset').forEach(btn => {
                const cur = btn.dataset.avatarType === 'user' ? (uiPrefs.userAvatar || '') : (uiPrefs.aiAvatar || '');
                const active = cur === (btn.dataset.avatarVal || '');
                btn.classList.toggle('btn-primary', active);
                btn.classList.toggle('btn-outline-secondary', !active);
            });
        }

        function saveUiPrefsToServer(immediate = false) {
            clearTimeout(uiSaveTimer);
            const send = async () => {
                try {
                    await fetch(`${BASE_URL}/api/preferences`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        keepalive: true,
                        body: JSON.stringify({ ui_prefs: uiPrefs })
                    });
                } catch (e) {}
            };
            if (immediate) {
                send();
            } else {
                uiSaveTimer = setTimeout(send, 400);
            }
        }

        function setUiPref(key, val, immediate = false) {
            uiPrefs[key] = val;
            try { localStorage.setItem(UI_STORAGE_KEY, JSON.stringify(uiPrefs)); } catch (e) {}
            applyUiPrefs();
            saveUiPrefsToServer(immediate);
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

        function restoreCardAttachments(card) {
            if (!card || !card.dataset.attachments) return [];
            try {
                const list = JSON.parse(card.dataset.attachments);
                if (!Array.isArray(list) || list.length === 0) return [];
                list.forEach(a => {
                    if (a && a.id && !pendingAttachments.some(p => p.id === a.id)) {
                        pendingAttachments.push({
                            id: a.id,
                            original_name: a.original_name || 'fichier',
                            mime_type: a.mime_type || '',
                            file_size: a.file_size || 0
                        });
                    }
                });
                renderPendingAttachments();
                return list;
            } catch (e) {
                return [];
            }
        }

        function reuseUserPrompt(btn) {
            const card = btn.closest('.exchange-card');
            const text = card?.dataset.userPrompt || card?.querySelector('.user-prompt-text')?.innerText.trim() || '';
            const restored = restoreCardAttachments(card);
            if (!text && restored.length === 0) return;
            tx.value = text;
            tx.focus();
            tx.dispatchEvent(new Event('input'));
        }

        function regenerateFromCard(btn) {
            if (isStreaming) return;
            const card = btn.closest('.exchange-card');
            const text = card?.dataset.userPrompt || card?.querySelector('.user-prompt-text')?.innerText.trim() || '';
            const restored = restoreCardAttachments(card);
            if (!text && restored.length === 0) return;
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
                alert(I18N.chat_voice_unsupported);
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
                btn.innerHTML = `<i class="bi bi-volume-up me-1"></i>${escapeHtml(I18N.chat_listen)}`;
                speakingBtn = null;
                return;
            }
            window.speechSynthesis.cancel();
            if (speakingBtn) {
                speakingBtn.innerHTML = `<i class="bi bi-volume-up me-1"></i>${escapeHtml(I18N.chat_listen)}`;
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
                btn.innerHTML = `<i class="bi bi-volume-up me-1"></i>${escapeHtml(I18N.chat_listen)}`;
                if (speakingBtn === btn) speakingBtn = null;
            };
            window.speechSynthesis.speak(utter);
        }

        // === STUDIO MÉDIAS (PARAMÈTRES RAPIDES IMAGE & VIDÉO) ===
        let webSearchEnabled = false;

        function getSelectedModelProvider() {
            const sel = document.getElementById('modelSelector');
            const opt = sel?.options[sel.selectedIndex];
            return opt ? (opt.dataset.provider || '') : '';
        }

        function isSelectedModelLocal() {
            const p = getSelectedModelProvider();
            return p === 'local' || p === 'local_image' || p === 'local_video';
        }

        function onModelSelectionChanged() {
            const provider = getSelectedModelProvider();
            const studioBar = document.getElementById('mediaStudioBar');
            const sizeSel = document.getElementById('studioSizeSel');
            const framesWrap = document.getElementById('studioFramesWrap');
            const webBtn = document.getElementById('webSearchBtn');
            const gpuPill = document.getElementById('gpuStatusPill');
            const gpuMob = document.getElementById('gpuMenuBtnMobile');

            const localSelected = isSelectedModelLocal();
            if (gpuPill) gpuPill.classList.toggle('d-none', !localSelected);
            if (gpuMob) gpuMob.classList.toggle('d-none', !localSelected);
            if (localSelected) refreshGpuStatus(false);

            const priceBadge = document.getElementById('modelPriceBadge');
            if (priceBadge) {
                const sel = document.getElementById('modelSelector');
                const opt = sel?.options[sel.selectedIndex];
                const cIn  = parseFloat(opt?.dataset?.costIn || '0') || 0;
                const cOut = parseFloat(opt?.dataset?.costOut || '0') || 0;
                if (cIn === 0 && cOut === 0) {
                    priceBadge.className = 'badge rounded-pill font-monospace d-none d-sm-inline-flex align-items-center flex-shrink-0 bg-success bg-opacity-25 text-success border border-success border-opacity-25';
                    priceBadge.textContent = I18N.chat_price_free || '0 € (Local)';
                } else {
                    const isExpensive = cOut >= 20;
                    const isMid = cOut >= 5 && cOut < 20;
                    const cls = isExpensive
                        ? 'bg-danger bg-opacity-25 text-danger border border-danger border-opacity-25'
                        : (isMid
                            ? 'bg-warning bg-opacity-25 text-warning border border-warning border-opacity-25'
                            : 'bg-info bg-opacity-25 text-info border border-info border-opacity-25');
                    priceBadge.className = `badge rounded-pill font-monospace d-none d-sm-inline-flex align-items-center flex-shrink-0 ${cls}`;
                    const prefix = isExpensive ? '🔥 ' : '';
                    priceBadge.textContent = `${prefix}${cIn}€ / ${cOut}€ · 1M`;
                }
            }

            if (provider === 'local_image' || provider === 'local_video') {
                studioBar?.classList.remove('d-none');
                webBtn?.classList.add('d-none');
                if (provider === 'local_video') {
                    framesWrap?.classList.remove('d-none');
                    framesWrap?.classList.add('d-flex');
                    if (sizeSel) {
                        sizeSel.innerHTML = `
                            <option value="1280x704">16:9 (1280×704)</option>
                            <option value="704x1280">9:16 (704×1280)</option>
                            <option value="960x960">1:1 (960×960)</option>
                        `;
                    }
                } else {
                    framesWrap?.classList.add('d-none');
                    framesWrap?.classList.remove('d-flex');
                    if (sizeSel) {
                        sizeSel.innerHTML = `
                            <option value="1024x1024">1:1 (1024×1024)</option>
                            <option value="1280x720">16:9 (1280×720)</option>
                            <option value="720x1280">9:16 (720×1280)</option>
                            <option value="1152x896">4:3 (1152×896)</option>
                            <option value="896x1152">3:4 (896×1152)</option>
                        `;
                    }
                }
            } else {
                studioBar?.classList.add('d-none');
                webBtn?.classList.remove('d-none');
            }
        }

        function collectMediaOptions() {
            const provider = getSelectedModelProvider();
            if (provider !== 'local_image' && provider !== 'local_video') return {};
            const opts = {};
            const sizeVal = document.getElementById('studioSizeSel')?.value || '';
            const stepsVal = document.getElementById('studioStepsSel')?.value || '';
            const seedVal = document.getElementById('studioSeedInput')?.value?.trim() || '';
            if (sizeVal) opts.size = sizeVal;
            if (stepsVal) opts.steps = parseInt(stepsVal, 10);
            if (seedVal !== '') opts.seed = parseInt(seedVal, 10);
            if (provider === 'local_video') {
                const framesVal = document.getElementById('studioFramesSel')?.value || '65';
                opts.num_frames = parseInt(framesVal, 10);
            }
            return opts;
        }

        function toggleWebSearch() {
            webSearchEnabled = !webSearchEnabled;
            const btn = document.getElementById('webSearchBtn');
            if (btn) {
                btn.classList.toggle('is-active', webSearchEnabled);
                btn.title = webSearchEnabled ? I18N.chat_websearch_on : I18N.chat_websearch_off;
            }
        }

        // === GALERIE MÉDIAS & ENCHAÎNEMENT 1-CLIC ===
        let galleryItems = [];
        let galleryFilter = 'all';

        async function openMediaGalleryModal() {
            const modalEl = document.getElementById('mediaGalleryModal');
            new bootstrap.Modal(modalEl).show();
            const grid = document.getElementById('mediaGalleryGrid');
            grid.innerHTML = '<div class="col-12 text-center text-body-secondary py-5"><span class="spinner-border spinner-border-sm me-2"></span>Chargement de la galerie…</div>';
            try {
                const res = await fetch(`${BASE_URL}/api/media/list`);
                const data = await res.json();
                galleryItems = Array.isArray(data.items) ? data.items : [];
                renderMediaGallery();
            } catch (e) {
                grid.innerHTML = '<div class="col-12 text-center text-danger py-4">Impossible de charger la galerie.</div>';
            }
        }

        function setGalleryFilter(filter) {
            galleryFilter = filter;
            document.querySelectorAll('.gallery-filter-btn').forEach(btn => {
                const active = btn.dataset.gfilter === filter;
                btn.classList.toggle('btn-primary', active);
                btn.classList.toggle('btn-outline-secondary', !active);
            });
            renderMediaGallery();
        }

        function renderMediaGallery() {
            const grid = document.getElementById('mediaGalleryGrid');
            const badge = document.getElementById('galleryCountBadge');
            const filtered = galleryItems.filter(it => galleryFilter === 'all' || it.type === galleryFilter);
            if (badge) badge.textContent = String(filtered.length);

            if (filtered.length === 0) {
                grid.innerHTML = `<div class="col-12 text-center text-body-secondary py-5">${escapeHtml(I18N.gallery_empty)}</div>`;
                return;
            }

            grid.innerHTML = filtered.map(it => {
                const sizeKb = Math.round((it.size || 0) / 1024);
                const sizeLabel = sizeKb > 1024 ? `${(sizeKb / 1024).toFixed(1)} MB` : `${sizeKb} KB`;
                const mediaHtml = it.type === 'video'
                    ? `<video class="gallery-thumb" controls muted playsinline preload="metadata" src="${escapeHtml(it.url)}"></video>`
                    : `<img class="gallery-thumb" src="${escapeHtml(it.url)}" alt="${escapeHtml(it.filename)}" loading="lazy" onclick="window.open('${escapeHtml(it.url)}','_blank')">`;
                const chainBtns = it.type === 'image'
                    ? `
                        <button type="button" class="btn btn-sm btn-outline-info py-0 px-2" style="font-size:0.72rem;" onclick="chainGeneratedImage('${escapeHtml(it.filename)}','edit', true)" title="${escapeHtml(I18N.chat_img_edit)}"><i class="bi bi-magic"></i> ${escapeHtml(I18N.chat_img_edit)}</button>
                        <button type="button" class="btn btn-sm btn-outline-warning py-0 px-2" style="font-size:0.72rem;" onclick="chainGeneratedImage('${escapeHtml(it.filename)}','video', true)" title="${escapeHtml(I18N.chat_img_animate)}"><i class="bi bi-film"></i> ${escapeHtml(I18N.chat_img_animate)}</button>
                      `
                    : '';

                return `
                    <div class="col-6 col-md-4 col-lg-3">
                        <div class="gallery-card h-100">
                            ${mediaHtml}
                            <div class="p-2 d-flex flex-column gap-1 flex-grow-1 justify-content-between">
                                <div>
                                    <div class="text-truncate fw-semibold" style="font-size:0.76rem;" title="${escapeHtml(it.conversation_title)}">
                                        <a href="javascript:void(0)" class="text-decoration-none text-body" onclick="jumpFromGalleryToConv('${escapeHtml(it.conversation_id)}')">${escapeHtml(it.conversation_title)}</a>
                                    </div>
                                    <div class="text-body-secondary d-flex justify-content-between" style="font-size:0.68rem;">
                                        <span>${escapeHtml(formatMessageDateTime(it.created_at))}</span>
                                        <span>${sizeLabel}</span>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-1 pt-1">
                                    ${chainBtns}
                                    <a href="${escapeHtml(it.url)}" download="${escapeHtml(it.filename)}" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:0.72rem;" title="${escapeHtml(I18N.chat_img_download)}"><i class="bi bi-download"></i></a>
                                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 ms-auto" style="font-size:0.72rem;" onclick="deleteGalleryMedia('${escapeHtml(it.filename)}')" title="${escapeHtml(I18N.chat_delete)}"><i class="bi bi-trash3"></i></button>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        }

        function jumpFromGalleryToConv(convId) {
            const modal = bootstrap.Modal.getInstance(document.getElementById('mediaGalleryModal'));
            if (modal) modal.hide();
            if (convId) loadConversation(convId);
        }

        async function deleteGalleryMedia(filename) {
            if (!confirm(I18N.gallery_delete_confirm)) return;
            const res = await fetch(`${BASE_URL}/api/media/delete`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ filename })
            });
            if (res.ok) {
                galleryItems = galleryItems.filter(it => it.filename !== filename);
                renderMediaGallery();
            }
        }

        async function chainGeneratedImage(filename, targetMode, closeGallery = false) {
            try {
                const res = await fetch(`${BASE_URL}/api/media/reattach`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ filename })
                });
                const data = await res.json();
                if (!res.ok || !data.file) throw new Error(data.error || I18N.chat_img_chain_error);

                pendingAttachments.push(data.file);
                renderPendingAttachments();
                document.getElementById('attachmentPreview')?.classList.remove('d-none');

                // Sélectionne automatiquement le meilleur modèle cible (FLUX.2 pour edit, Wan 2.2 pour video)
                const sel = document.getElementById('modelSelector');
                if (sel) {
                    const opts = Array.from(sel.options);
                    let targetOpt = null;
                    if (targetMode === 'video') {
                        targetOpt = opts.find(o => o.dataset.provider === 'local_video');
                    } else {
                        targetOpt = opts.find(o => o.dataset.provider === 'local_image' && (o.dataset.identifier || '').toLowerCase().includes('flux'))
                            || opts.find(o => o.dataset.provider === 'local_image');
                    }
                    if (targetOpt) {
                        sel.value = targetOpt.value;
                        onModelSelectionChanged();
                    }
                }

                if (closeGallery) {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('mediaGalleryModal'));
                    if (modal) modal.hide();
                }

                tx.focus();
                tx.placeholder = targetMode === 'video'
                    ? I18N.chat_img_animate_placeholder
                    : I18N.chat_img_edit_placeholder;
            } catch (e) {
                alert(e.message);
            }
        }

        // === APERÇU ARTEFACTS LIVE (HTML / SVG SPLIT-SCREEN) ===
        let currentArtifactHtml = '';

        function buildArtifactDoc(rawCode, isSvg = false) {
            if (isSvg) {
                return `<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#111318;padding:16px;box-sizing:border-box;}svg{max-width:100%;max-height:90vh;height:auto;}</style></head><body>${rawCode}</body></html>`;
            }
            if (/^<!doctype\s+html/i.test(rawCode.trim()) || /^<html[\s>]/i.test(rawCode.trim())) {
                return rawCode;
            }
            return `<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font-family:system-ui,-apple-system,sans-serif;padding:16px;margin:0;}</style></head><body>${rawCode}</body></html>`;
        }

        function openArtifactPreview(code, isSvg = false) {
            currentArtifactHtml = buildArtifactDoc(code, isSvg);
            const editor = document.getElementById('artifactCodeEditor');
            const frame = document.getElementById('artifactFrame');
            if (editor) editor.value = currentArtifactHtml;
            if (frame) frame.srcdoc = currentArtifactHtml;
            setArtifactViewport('desktop');
            new bootstrap.Modal(document.getElementById('artifactPreviewModal')).show();
        }

        function renderArtifactFromEditor() {
            const editor = document.getElementById('artifactCodeEditor');
            const frame = document.getElementById('artifactFrame');
            if (!editor || !frame) return;
            currentArtifactHtml = editor.value;
            frame.srcdoc = currentArtifactHtml;
        }

        function toggleArtifactSplit() {
            const pane = document.getElementById('artifactCodePane');
            if (!pane) return;
            const hidden = pane.classList.contains('d-none');
            pane.classList.toggle('d-none', !hidden);
            pane.classList.toggle('d-flex', hidden);
        }

        function setArtifactViewport(mode) {
            const wrap = document.getElementById('artifactFrameWrap');
            if (!wrap) return;
            wrap.classList.toggle('mobile-view', mode === 'mobile');
        }

        function downloadCurrentArtifact() {
            const blob = new Blob([currentArtifactHtml], { type: 'text/html;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `vanillia-artifact-${Date.now()}.html`;
            a.click();
            setTimeout(() => URL.revokeObjectURL(url), 2000);
        }

        // === RECHERCHE GLOBALE & DOSSIERS / ÉTIQUETTES SIDEBAR ===
        const BUILTIN_FOLDERS = ['Code', 'Images', 'Perso', 'Boulot'];
        let activeFolderFilter = '';
        let convSearchTimer = null;
        let folderModalConvId = '';

        function normalizeFolderTag(raw) {
            const s = String(raw || '').trim().replace(/\s+/g, ' ').substring(0, 40);
            if (!s) return '';
            const low = s.toLowerCase();
            if (low === 'code') return 'Code';
            if (low === 'images' || low === 'image') return 'Images';
            if (low === 'perso' || low === 'personal') return 'Perso';
            if (low === 'boulot' || low === 'work') return 'Boulot';
            return s;
        }

        function displayFolderLabel(canonical) {
            const norm = normalizeFolderTag(canonical);
            if (norm === 'Code') return I18N.chat_folder_code || 'Code';
            if (norm === 'Images') return I18N.chat_folder_images || 'Images';
            if (norm === 'Perso') return I18N.chat_folder_personal || 'Perso';
            if (norm === 'Boulot') return I18N.chat_folder_work || 'Boulot';
            return norm;
        }

        function getAllKnownTags() {
            const map = new Map();
            BUILTIN_FOLDERS.forEach(t => map.set(t.toLowerCase(), t));
            document.querySelectorAll('#conversationList .conv-item').forEach(item => {
                const norm = normalizeFolderTag(item.dataset.folder || '');
                if (norm && !map.has(norm.toLowerCase())) {
                    map.set(norm.toLowerCase(), norm);
                }
            });
            return Array.from(map.values());
        }

        function rebuildFolderFilterBar() {
            document.querySelectorAll('#conversationList .conv-item').forEach(item => {
                const norm = normalizeFolderTag(item.dataset.folder || '');
                item.dataset.folder = norm;
                const badge = item.querySelector('.conv-folder-badge');
                if (badge && norm) {
                    badge.textContent = displayFolderLabel(norm);
                }
            });

            const bar = document.getElementById('folderFilterBar');
            if (!bar) return;
            const tags = getAllKnownTags();
            if (activeFolderFilter && !tags.some(t => t.toLowerCase() === activeFolderFilter.toLowerCase())) {
                activeFolderFilter = '';
            }
            bar.innerHTML = '';

            const allBtn = document.createElement('button');
            allBtn.type = 'button';
            allBtn.className = `btn btn-sm ${activeFolderFilter === '' ? 'btn-primary' : 'btn-outline-secondary'} folder-pill`;
            allBtn.dataset.folderFilter = '';
            allBtn.textContent = I18N.chat_folder_all || 'Tous';
            allBtn.onclick = () => filterByFolder('');
            bar.appendChild(allBtn);

            tags.forEach(tag => {
                const btn = document.createElement('button');
                btn.type = 'button';
                const isActive = activeFolderFilter.toLowerCase() === tag.toLowerCase();
                btn.className = `btn btn-sm ${isActive ? 'btn-primary' : 'btn-outline-secondary'} folder-pill`;
                btn.dataset.folderFilter = tag;
                btn.textContent = displayFolderLabel(tag);
                btn.onclick = () => filterByFolder(tag);
                bar.appendChild(btn);
            });

            filterByFolder(activeFolderFilter);
        }

        function filterByFolder(folder) {
            activeFolderFilter = normalizeFolderTag(folder);
            document.querySelectorAll('#folderFilterBar .folder-pill').forEach(btn => {
                const f = normalizeFolderTag(btn.dataset.folderFilter || '');
                const active = f.toLowerCase() === activeFolderFilter.toLowerCase();
                btn.classList.toggle('btn-primary', active);
                btn.classList.toggle('btn-outline-secondary', !active);
            });
            document.querySelectorAll('#conversationList .conv-item').forEach(item => {
                const f = normalizeFolderTag(item.dataset.folder || '');
                const show = !activeFolderFilter || f.toLowerCase() === activeFolderFilter.toLowerCase();
                item.classList.toggle('d-none', !show);
                item.classList.toggle('d-flex', show);
            });
        }

        function assignConversationFolder(convId, event) {
            if (event) event.stopPropagation();
            const item = document.querySelector(`.conv-item[data-id="${convId}"]`);
            if (!item) return;
            folderModalConvId = convId;
            const title = item.querySelector('.conv-title-text')?.textContent?.trim() || 'Conversation';
            const titleEl = document.getElementById('folderModalConvTitle');
            if (titleEl) titleEl.textContent = title;
            const input = document.getElementById('folderModalNewInput');
            if (input) input.value = '';
            renderFolderModalTags(normalizeFolderTag(item.dataset.folder || ''));
            bootstrap.Modal.getOrCreateInstance(document.getElementById('folderTagModal')).show();
        }

        function renderFolderModalTags(currentTag) {
            const list = document.getElementById('folderModalTagsList');
            const clearBtn = document.getElementById('folderModalClearBtn');
            if (clearBtn) clearBtn.classList.toggle('d-none', !currentTag);
            if (!list) return;

            const tags = getAllKnownTags();
            list.innerHTML = '';
            tags.forEach(tag => {
                const isBuiltIn = BUILTIN_FOLDERS.includes(tag);
                const isSelected = currentTag.toLowerCase() === tag.toLowerCase();
                const group = document.createElement('div');
                group.className = 'btn-group btn-group-sm';

                const pickBtn = document.createElement('button');
                pickBtn.type = 'button';
                pickBtn.className = `btn ${isSelected ? 'btn-primary' : 'btn-outline-secondary'} rounded-pill${isBuiltIn ? '' : ' rounded-end-0'}`;
                pickBtn.innerHTML = `${isSelected ? '<i class="bi bi-check2 me-1"></i>' : ''}${escapeHtml(displayFolderLabel(tag))}`;
                pickBtn.onclick = () => saveFolderTagForConv(tag);
                group.appendChild(pickBtn);

                if (!isBuiltIn) {
                    const delBtn = document.createElement('button');
                    delBtn.type = 'button';
                    delBtn.className = 'btn btn-outline-danger rounded-pill rounded-start-0 px-2';
                    delBtn.title = I18N.folder_modal_delete_tag_title || 'Remove tag';
                    delBtn.innerHTML = '<i class="bi bi-x"></i>';
                    delBtn.onclick = (e) => { e.stopPropagation(); deleteCustomTagEverywhere(tag); };
                    group.appendChild(delBtn);
                }
                list.appendChild(group);
            });
        }

        async function saveFolderTagForConv(rawTag) {
            const convId = folderModalConvId;
            if (!convId) return;
            const item = document.querySelector(`.conv-item[data-id="${convId}"]`);
            if (!item) return;
            const clean = normalizeFolderTag(rawTag);

            const res = await fetch(`${BASE_URL}/api/conversations/${convId}/folder`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ folder: clean })
            });
            if (!res.ok) return;
            item.dataset.folder = clean;
            const title = item.querySelector('.conv-title-text')?.textContent || 'Conversation';
            item.innerHTML = buildSidebarItemHtml(convId, title, item.dataset.pinned === '1', clean);
            rebuildFolderFilterBar();
            bootstrap.Modal.getInstance(document.getElementById('folderTagModal'))?.hide();
        }

        function applyNewFolderTag() {
            const input = document.getElementById('folderModalNewInput');
            const val = (input?.value || '').trim();
            if (!val) return;
            saveFolderTagForConv(val);
        }

        async function deleteCustomTagEverywhere(tag) {
            const targetLow = normalizeFolderTag(tag).toLowerCase();
            if (!targetLow) return;
            const matching = Array.from(document.querySelectorAll('#conversationList .conv-item'))
                .filter(it => normalizeFolderTag(it.dataset.folder || '').toLowerCase() === targetLow);
            for (const item of matching) {
                const cid = item.dataset.id;
                const res = await fetch(`${BASE_URL}/api/conversations/${cid}/folder`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ folder: '' })
                });
                if (res.ok) {
                    item.dataset.folder = '';
                    const title = item.querySelector('.conv-title-text')?.textContent || 'Conversation';
                    item.innerHTML = buildSidebarItemHtml(cid, title, item.dataset.pinned === '1', '');
                }
            }
            rebuildFolderFilterBar();
            const curItem = document.querySelector(`.conv-item[data-id="${folderModalConvId}"]`);
            renderFolderModalTags(normalizeFolderTag(curItem?.dataset.folder || ''));
        }

        rebuildFolderFilterBar();

        function clearConversationSearch() {
            const inp = document.getElementById('convSearchInput');
            if (inp) inp.value = '';
            onConversationSearch('');
        }

        function onConversationSearch(rawQuery) {
            const q = (rawQuery || '').trim();
            const clearBtn = document.getElementById('convSearchClearBtn');
            const resBox = document.getElementById('convSearchResults');
            const list = document.getElementById('conversationList');

            clearBtn?.classList.toggle('d-none', q === '');
            clearTimeout(convSearchTimer);

            if (!q) {
                resBox?.classList.add('d-none');
                list?.classList.remove('d-none');
                filterByFolder(activeFolderFilter);
                return;
            }

            convSearchTimer = setTimeout(async () => {
                try {
                    const res = await fetch(`${BASE_URL}/api/conversations/search?q=${encodeURIComponent(q)}`);
                    const data = await res.json();
                    const hits = Array.isArray(data.results) ? data.results : [];
                    list?.classList.add('d-none');
                    resBox?.classList.remove('d-none');
                    if (hits.length === 0) {
                        resBox.innerHTML = `<div class="text-body-secondary small text-center py-3">${escapeHtml(I18N.chat_search_no_results)}</div>`;
                        return;
                    }
                    resBox.innerHTML = hits.map(h => `
                        <button type="button" class="list-group-item list-group-item-action bg-transparent border-0 rounded py-2 px-2 text-start" onclick="loadConversation('${escapeHtml(h.id)}')">
                            <div class="d-flex align-items-center justify-content-between gap-1">
                                <span class="small fw-semibold text-truncate">${escapeHtml(h.title)}</span>
                                ${h.folder ? `<span class="badge bg-primary bg-opacity-25 text-primary" style="font-size:0.62rem;">${escapeHtml(h.folder)}</span>` : ''}
                            </div>
                            ${h.match_snippet ? `<div class="text-body-secondary text-truncate" style="font-size:0.72rem;">${escapeHtml(h.match_snippet)}</div>` : ''}
                        </button>
                    `).join('');
                } catch (e) {}
            }, 260);
        }

        // === PILOTAGE MATÉRIEL GPU RTX 3090 EN DIRECT ===
        let lastGpuData = null;

        async function refreshGpuStatus(showSpinner = false) {
            try {
                const res = await fetch(`${BASE_URL}/api/system/gpu`);
                if (!res.ok) return;
                const data = await res.json();
                lastGpuData = data;

                const pill = document.getElementById('gpuStatusPill');
                const mobBtn = document.getElementById('gpuMenuBtnMobile');
                const showGpu = !!data.configured && isSelectedModelLocal();
                if (!showGpu) {
                    pill?.classList.add('d-none');
                    mobBtn?.classList.add('d-none');
                    if (!data.configured) return;
                } else {
                    pill?.classList.remove('d-none');
                    mobBtn?.classList.remove('d-none');
                }

                const dot = document.getElementById('gpuDot');
                const pillText = document.getElementById('gpuPillText');
                const pillCompact = document.getElementById('gpuPillCompact');

                if (!data.online) {
                    if (dot) dot.className = 'gpu-dot offline';
                    if (pillText) pillText.textContent = 'GPU hors ligne';
                    if (pillCompact) pillCompact.textContent = 'OFF';
                } else {
                    const usedGb = ((data.gpu?.vram_used_mb || 0) / 1024).toFixed(1);
                    const totalGb = ((data.gpu?.vram_total_mb || 0) / 1024).toFixed(0);
                    const temp = data.gpu?.temp_c ?? 0;
                    if (dot) dot.className = data.busy ? 'gpu-dot busy' : 'gpu-dot online';
                    if (pillText) pillText.textContent = `${data.active_label || 'GPU'} · ${usedGb}/${totalGb}G · ${temp}°C`;
                    if (pillCompact) pillCompact.textContent = `${Math.round((data.gpu?.vram_used_mb || 0) / 1024)}G·${temp}°`;
                }

                renderGpuModal(data);
            } catch (e) {}
        }

        function renderGpuModal(data) {
            if (!data) return;
            const nameEl = document.getElementById('gpuModalName');
            const badgeEl = document.getElementById('gpuModalStateBadge');
            const vramTxt = document.getElementById('gpuModalVramText');
            const vramBar = document.getElementById('gpuModalVramBar');
            const activeEl = document.getElementById('gpuModalActiveModel');
            const tempEl = document.getElementById('gpuModalTemp');
            const utilEl = document.getElementById('gpuModalUtil');
            const idleEl = document.getElementById('gpuModalIdleInfo');
            const actBox = document.getElementById('gpuControlActions');

            if (actBox) actBox.classList.toggle('d-none', !data.can_control);

            if (!data.online) {
                if (nameEl) nameEl.textContent = I18N.gpu_local_server;
                if (badgeEl) { badgeEl.className = 'badge bg-danger'; badgeEl.textContent = I18N.gpu_status_offline; }
                if (vramTxt) vramTxt.textContent = '-';
                if (vramBar) vramBar.style.width = '0%';
                if (activeEl) activeEl.textContent = '-';
                if (tempEl) tempEl.textContent = '-';
                if (utilEl) utilEl.textContent = '-';
                idleEl?.classList.add('d-none');
                return;
            }

            const usedMb = data.gpu?.vram_used_mb || 0;
            const totalMb = data.gpu?.vram_total_mb || 24576;
            const pct = Math.min(100, Math.round((usedMb / Math.max(1, totalMb)) * 100));

            if (nameEl) nameEl.textContent = data.gpu?.name || 'NVIDIA GPU';
            if (badgeEl) {
                badgeEl.className = data.busy ? 'badge bg-warning text-dark' : 'badge bg-success';
                badgeEl.textContent = data.busy ? I18N.gpu_status_busy : I18N.gpu_status_online;
            }
            if (vramTxt) vramTxt.textContent = `${(usedMb / 1024).toFixed(1)} Go / ${(totalMb / 1024).toFixed(0)} Go (${pct}%)`;
            if (vramBar) {
                vramBar.style.width = pct + '%';
                vramBar.className = 'progress-bar ' + (pct > 85 ? 'bg-danger' : (pct > 55 ? 'bg-warning' : 'bg-success'));
            }
            if (activeEl) activeEl.textContent = data.active_label || 'Libre';
            if (tempEl) tempEl.textContent = `${data.gpu?.temp_c ?? 0}°C`;
            if (utilEl) utilEl.textContent = `${data.gpu?.util_pct ?? 0}%`;

            if (idleEl) {
                if (data.idle_remaining_seconds != null) {
                    const mins = Math.floor(data.idle_remaining_seconds / 60);
                    const secs = data.idle_remaining_seconds % 60;
                    idleEl.textContent = (I18N.gpu_idle_countdown || '{mins}m {secs}s').replace('{mins}', mins).replace('{secs}', secs);
                    idleEl.classList.remove('d-none');
                } else {
                    idleEl.classList.add('d-none');
                }
            }
        }

        function openGpuControlModal() {
            const fb = document.getElementById('gpuActionFeedback');
            fb?.classList.add('d-none');
            refreshGpuStatus(true);
            new bootstrap.Modal(document.getElementById('gpuControlModal')).show();
        }

        async function triggerVramAction(action) {
            const fb = document.getElementById('gpuActionFeedback');
            if (fb) {
                fb.className = 'small text-center text-info';
                fb.textContent = I18N.gpu_cmd_sent;
            }
            try {
                const res = await fetch(`${BASE_URL}/api/system/vram`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action })
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.detail || data.error || 'Erreur commande GPU');
                if (fb) {
                    fb.className = 'small text-center text-success';
                    fb.textContent = data.message || I18N.gpu_cmd_success;
                }
                setTimeout(() => refreshGpuStatus(false), 1800);
            } catch (e) {
                if (fb) {
                    fb.className = 'small text-center text-danger';
                    fb.textContent = e.message;
                }
            }
        }

        // === NOTIFICATIONS & ALERTE FIN DE GÉNÉRATION ===
        function requestBrowserNotifPermission() {
            if ('Notification' in window && Notification.permission === 'default') {
                Notification.requestPermission().catch(() => {});
            }
        }

        function playSoftChime() {
            try {
                const Ctx = window.AudioContext || window.webkitAudioContext;
                if (!Ctx) return;
                const ctx = new Ctx();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(587.33, ctx.currentTime);
                osc.frequency.exponentialRampToValueAtTime(880, ctx.currentTime + 0.14);
                gain.gain.setValueAtTime(0.06, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.25);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start();
                osc.stop(ctx.currentTime + 0.26);
            } catch (e) {}
        }

        function notifyGenerationComplete(modelName, seconds) {
            if (uiPrefs.notifyDone === false) return;
            if (navigator.vibrate) {
                try { navigator.vibrate([100, 50, 100]); } catch (e) {}
            }
            if (document.hidden) {
                playSoftChime();
                if ('Notification' in window && Notification.permission === 'granted') {
                    try {
                        new Notification(I18N.chat_notif_done_title, {
                            body: (I18N.chat_notif_done_body || '{model} ({seconds}s)').replace('{model}', modelName).replace('{seconds}', seconds),
                            icon: `${BASE_URL}/assets/icon-192.png`
                        });
                    } catch (e) {}
                }
            }
        }

        // === REPRISE AUTOMATIQUE MOBILE (APP EN ARRIÈRE-PLAN / VEILLE) ===
        let activeRecovery = null;

        function startAutoRecovery(ctx) {
            if (activeRecovery && activeRecovery.timer) {
                clearInterval(activeRecovery.timer);
            }
            const maxWaitMs = 240000; // 4 min max (vidéo Wan 2.2)
            activeRecovery = Object.assign({}, ctx, { running: true, checking: false });

            const renderRecoveryStatus = () => {
                if (!activeRecovery || !activeRecovery.running) return;
                const sec = Math.floor((Date.now() - activeRecovery.startedAt) / 1000);
                activeRecovery.responseBody.innerHTML = `
                    <div class="d-flex align-items-center flex-wrap gap-2 text-info small py-1">
                        <span class="spinner-border spinner-border-sm" role="status"></span>
                        <span>${escapeHtml(I18N.chat_recovery_resuming)}</span>
                        <span class="badge bg-info bg-opacity-25 text-info font-monospace">${sec}s</span>
                    </div>`;
            };

            const checkOnce = async () => {
                if (!activeRecovery || !activeRecovery.running || activeRecovery.checking) return;
                if (currentConversationId !== activeRecovery.conversationId) {
                    clearInterval(activeRecovery.timer);
                    activeRecovery = null;
                    return;
                }
                if ((Date.now() - activeRecovery.startedAt) > maxWaitMs) {
                    clearInterval(activeRecovery.timer);
                    activeRecovery.responseBody.innerHTML = `<div class="alert alert-warning py-2 small mb-0"><i class="bi bi-wifi-off me-1"></i>${escapeHtml(I18N.chat_recovery_interrupted)} <a href="javascript:void(0)" class="alert-link" onclick="loadConversation('${escapeHtml(activeRecovery.conversationId)}')">${escapeHtml(I18N.chat_recovery_reload)}</a></div>`;
                    activeRecovery = null;
                    return;
                }
                activeRecovery.checking = true;
                try {
                    const res = await fetch(`${BASE_URL}/api/conversations/${activeRecovery.conversationId}`);
                    if (res.ok) {
                        const data = await res.json();
                        const msgs = data.messages || [];
                        const assistantMsgs = msgs.filter(m => m.role === 'assistant');
                        if (assistantMsgs.length > activeRecovery.expectedAssistantIndex) {
                            const lastAi = assistantMsgs[assistantMsgs.length - 1];
                            clearInterval(activeRecovery.timer);
                            activeRecovery.running = false;
                            activeRecovery.responseBody.innerHTML = renderMarkdown(lastAi.content || '');
                            highlightCodeBlocks(activeRecovery.responseBody);
                            if (activeRecovery.costLabel) {
                                const toks = parseInt(lastAi.tokens_input || 0, 10) + parseInt(lastAi.tokens_output || 0, 10);
                                const durStr = formatResponseDuration(lastAi.response_time_ms || (Date.now() - activeRecovery.startedAt));
                                if (toks > 0) activeRecovery.costLabel.textContent = `${toks} ${I18N.card_tokens}${durStr ? ' · ' + durStr : ''}`;
                            }
                            if (activeRecovery.aiTimeEl && lastAi.created_at) {
                                activeRecovery.aiTimeEl.innerHTML = `<i class="bi bi-clock me-1"></i>${escapeHtml(formatMessageDateTime(lastAi.created_at))}`;
                            }
                            scrollToBottom();
                            refreshGpuStatus(false);
                            activeRecovery = null;
                            return;
                        }
                    }
                } catch (e) {}
                if (activeRecovery) {
                    activeRecovery.checking = false;
                    renderRecoveryStatus();
                }
            };

            renderRecoveryStatus();
            activeRecovery.checkOnce = checkOnce;
            activeRecovery.timer = setInterval(checkOnce, 2500);
            checkOnce();
        }

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) {
                refreshGpuStatus(false);
                if (activeRecovery && typeof activeRecovery.checkOnce === 'function') {
                    activeRecovery.checkOnce();
                }
            }
        });

        // Initialisation complète + PWA Service Worker
        if (typeof rebuildFolderFilterBar === 'function') rebuildFolderFilterBar();
        applyUiPrefs();
        onModelSelectionChanged();
        refreshGpuStatus(false);
        setInterval(() => {
            if (!document.hidden) refreshGpuStatus(false);
        }, 20000);

        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register(`${BASE_URL}/sw.js`).catch(() => {});
            });
        }
    </script>
</body>
</html>
