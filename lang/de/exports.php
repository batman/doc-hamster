<?php

declare(strict_types=1);

return [
    'title' => 'Export',
    'text' => 'Laden Sie alle Dokumente eines Zeitraums als ZIP-Datei herunter, zum Beispiel für Ihren Steuerberater. Sie enthält die Originale und eine Übersicht als Tabelle.',
    'from' => 'Von',
    'to' => 'Bis',
    'submit' => 'ZIP herunterladen',
    'empty' => 'In diesem Zeitraum gibt es keine Dokumente.',
    // Point 73: index.csv and the ZIP name in the language of the person it is for.
    'csv' => ['Belegdatum', 'Titel', 'Datei', 'Typ', 'Größe (Bytes)', 'SHA-256', 'Tags', 'Buchung', 'Buchungsnotiz'],
    'file_missing' => 'Datei fehlt',
    'file_name' => 'belege_:from_bis_:to.zip',
    'folder' => 'belege',
];
