<?php

declare(strict_types=1);

return [
    'version' => 'Version :version',
    'skip_to_content' => 'Skip to content',
    'nav' => [
        'label' => 'Main menu',
        'toggle' => 'Show or hide menu',
        'collapse' => 'Shrink menu',
        'expand' => 'Widen menu',
    ],
    // Point 64: the microphone in the main menu.
    // Point 68: the light/dark switch in the main menu.
    'theme' => ['label' => 'Appearance', 'light' => 'Light', 'dark' => 'Dark'],
    'voice' => [
        'idle' => 'Voice note',
        'recording' => 'Listening … press to stop',
        'working' => 'Writing the text …',
        'loading' => 'Speech recognition is starting. The first time the browser loads it once (about 80 MB).',
        'no_field' => 'Please click into a text field first.',
        'denied' => 'The browser does not allow the microphone.',
        'nothing' => 'Nothing understood.',
        'failed' => 'Speech recognition did not work.',
    ],
    'more' => 'More',
    'copy' => 'Copy',
    'copied' => 'Copied.',
    'pager' => ['label' => 'Pages', 'previous' => 'Previous page', 'next' => 'Next page', 'page_of' => 'Page :page of :last', 'page' => 'Page :page'],
    // Foldable card (point 125): the chevron in the card head.
    'card_fold' => 'Collapse',
    'card_unfold' => 'Expand',
    'edit_in_place' => [
        'apply' => 'Apply',
        'hint' => 'Click to edit',
        'saved' => 'Saved.',
        'failed' => 'Saving failed.',
    ],
    'menu_window' => [
        'display' => 'Display',
        'list' => 'List',
        'tiles' => 'Tiles',
    ],
    'menu_sections' => [
        'team' => 'Me and team', 'receipts' => 'Receipts', 'inbox' => 'Inbox', 'bank' => 'Bank', 'extras' => 'Extras', 'system' => 'System',
    ],
    'texts' => ['undo' => 'Undo', 'cancel' => 'Cancel', 'close' => 'Close'],
    'window' => [
        'open' => 'Open: :title',
        'remove' => 'Remove :title from the history',
        'remove_short' => 'Remove from the history',
        'close' => 'Close',
        'back' => 'Back',
        'fold' => 'Minimise',
        'minimise' => 'Minimise',
        'maximise' => 'Maximise',
        'restore' => 'Restore',
        'search_clear' => 'Close the search',
        'search_run' => 'Search',
        'search_options' => 'Advanced search',
        'search_reset' => 'Reset all',
        'search_reset_short' => 'Reset',
        'resize' => 'Change the window width',
        'rename' => 'Rename',
        'rename_hint' => 'Click to rename',
        'resize_hint' => 'Drag to change the width, double-click resets',
    ],
];
