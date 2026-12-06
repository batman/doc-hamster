<?php

declare(strict_types=1);

/*
 * The app's own stylesheets and scripts, in load order (A216). No build step (D-004): every file is linked
 * as it is. core/ = the framework (docs/design/FRAMEWORK.md), modules/ = one file per module.
 * CSS order matters (later files win on equal specificity); public/design/styleguide.html links the same list.
 * JS: core/bus.js first (window.DocHamster), core/start.js after the core setups; everything loads in <head>,
 * so new code waits for DOMContentLoaded or uses DocHamster.on('window:open', …).
 */
return [
    'css' => [
        'core/base', 'core/layout', 'core/forms', 'core/components', 'core/buttons', 'core/menus', 'core/lists',
        'core/windows', 'core/menu-window', 'core/pane-edge', 'core/upload',
        'modules/bank', 'modules/documents', 'modules/notes', 'modules/text-editor', 'modules/ocr', 'modules/log', 'modules/updates',
        'modules/palette', 'modules/pages', 'modules/properties', 'modules/ocr-text', 'modules/girocode', 'modules/dnd', 'modules/doc-fullscreen', 'modules/dashboard', 'core/layout-debug',
    ],
    'js' => [
        'core/theme', 'core/bus', 'core/error-report', 'core/menu', 'core/dropdowns', 'core/folder-menu', 'core/card-fold', 'core/button-choice', 'core/expand-plus', 'modules/documents-filter', 'core/sortable', 'core/tabs',
        'core/tooltips', 'core/dialogs', 'core/window-cache', 'core/windows', 'core/window-rename', 'core/window-search', 'core/window-refresh', 'core/menu-window', 'core/scroll-hint',
        'core/badges', 'core/upload', 'modules/notes', 'modules/tags-search', 'core/toasts', 'core/selection-bar', 'core/ajax-forms',
        'modules/updates-preview-pick', 'core/color-field', 'modules/folder-import', 'core/start',
        'core/pane-edge', 'modules/document-viewer', 'modules/doc-fullscreen', 'modules/doc-transform', 'modules/ocr-text', 'modules/translate', 'modules/palette', 'modules/ocr-ink', 'modules/ocr-browser', 'modules/documents', 'modules/documents-rows', 'modules/documents-forms',
        'modules/documents-rename', 'modules/documents-trash', 'modules/documents-select', 'modules/documents-pick', 'modules/mail-send', 'modules/documents-columns', 'modules/documents-dnd', 'modules/documents-dnd-native', 'modules/documents-upload', 'modules/documents-search',
        'modules/updates',
        'modules/text-editor', 'core/edit-in-place', 'modules/ocr-progress', 'modules/ocr-live', 'modules/ocr-server', 'modules/optimize', 'modules/note-options',
        'modules/properties', 'modules/girocode', 'modules/bank', 'modules/inbox', 'modules/proposals', 'core/window-edge', 'core/top-layer', 'core/layout-debug',
        'core/pwa', 'modules/share', 'modules/speed', 'core/window-pin', 'modules/dashboard', 'modules/notes-pins', 'modules/devices', 'modules/backup',
        'core/accordion', 'modules/people', 'modules/voice',
        'modules/doc-viewer-pdf', 'modules/doc-viewer-touch', 'modules/ocr-popup', 'modules/ocr-block', 'modules/mark-as',
        'core/confirm',
    ],
];
