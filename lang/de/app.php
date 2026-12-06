<?php

declare(strict_types=1);

return [
    'version' => 'Version :version',
    'skip_to_content' => 'Zum Inhalt springen',
    'nav' => [
        'label' => 'Hauptmenü',
        'toggle' => 'Menü ein- und ausblenden',
        'collapse' => 'Menü verkleinern',
        'expand' => 'Menü vergrößern',
    ],
    // Point 64: the microphone in the main menu.
    // Point 68: the light/dark switch in the main menu.
    'theme' => ['label' => 'Darstellung', 'light' => 'Hell', 'dark' => 'Dunkel'],
    'voice' => [
        'idle' => 'Sprachnotiz',
        'recording' => 'Hört zu … zum Beenden drücken',
        'working' => 'Schreibt den Text …',
        'loading' => 'Die Spracherkennung startet. Beim ersten Mal lädt der Browser sie einmal (etwa 80 MB).',
        'no_field' => 'Bitte zuerst in ein Textfeld klicken.',
        'denied' => 'Das Mikrofon ist im Browser nicht erlaubt.',
        'nothing' => 'Nichts verstanden.',
        'failed' => 'Die Spracherkennung hat nicht geklappt.',
    ],
    'more' => 'Mehr',
    'copy' => 'Kopieren',
    'copied' => 'Kopiert.',
    // Blättern (point 4): ‹ Seite 2 von 12 ›
    'pager' => ['label' => 'Seiten', 'previous' => 'Vorige Seite', 'next' => 'Nächste Seite', 'page_of' => 'Seite :page von :last', 'page' => 'Seite :page'],
    // Foldable card (point 125): the chevron in the card head.
    'card_fold' => 'Zuklappen',
    'card_unfold' => 'Aufklappen',
    'edit_in_place' => [
        'hint' => 'Zum Bearbeiten klicken',
        'saved' => 'Gespeichert.',
        'failed' => 'Speichern fehlgeschlagen.',
        'apply' => 'Übernehmen',
    ],
    'menu_window' => [
        'display' => 'Anzeige',
        'list' => 'Liste',
        'tiles' => 'Kacheln',
    ],
    // Point 21, A68: the foldable groups of the Einstellungen window.
    'menu_sections' => [
        'team' => 'Ich und Team', 'receipts' => 'Belege', 'inbox' => 'Posteingang', 'bank' => 'Bank', 'extras' => 'Extras', 'system' => 'System',
    ],
    // PO 2026-11-16: the framework's own words (core/toasts.js, core/dialogs.js).
    'texts' => ['undo' => 'Rückgängig', 'cancel' => 'Abbrechen', 'close' => 'Schließen'],
    'window' => [
        'open' => 'Öffnen: :title',
        'remove' => ':title aus dem Verlauf entfernen',
        'remove_short' => 'Aus dem Verlauf entfernen',
        'close' => 'Schließen',
        'back' => 'Zurück',
        'fold' => 'Minimieren',
        'minimise' => 'Minimieren',
        'maximise' => 'Maximieren',
        'restore' => 'Wiederherstellen',
        'search_clear' => 'Suche schließen',
        'search_run' => 'Suchen',
        'search_options' => 'Erweiterte Suche',
        'search_reset' => 'Alle zurücksetzen',
        'search_reset_short' => 'Zurücksetzen',
        'resize' => 'Fensterbreite ändern',
        'rename' => 'Umbenennen',
        'rename_hint' => 'Zum Umbenennen klicken',
        'resize_hint' => 'Ziehen ändert die Breite, Doppelklick setzt zurück',
    ],
];
