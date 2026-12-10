<?php

declare(strict_types=1);

return [
    'title' => 'Export',
    'text' => 'Download all documents of a period as a ZIP file, for example for your tax advisor. It contains the originals and an overview table.',
    'from' => 'From',
    'to' => 'To',
    'submit' => 'Download ZIP',
    'empty' => 'There are no documents in this period.',
    // Point 73: index.csv and the ZIP name in the language of the person it is for.
    'csv' => ['Receipt date', 'Title', 'File', 'Type', 'Size (bytes)', 'SHA-256', 'Tags', 'Booking', 'Booking note'],
    'file_missing' => 'File missing',
    'file_name' => 'receipts_:from_to_:to.zip',
    'folder' => 'receipts',
];
