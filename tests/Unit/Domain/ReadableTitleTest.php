<?php

declare(strict_types=1);

use App\Domain\Documents\DocumentIntake;

/*
| Point 59, A138: a title that is a full path becomes the file name; every other title stays.
*/

it('keeps only the file name of a full path', function (string $title, string $expected): void {
    expect(DocumentIntake::readableTitle($title))->toBe($expected);
})->with([
    'Windows' => ['C:\Users\Max Mustermann\Documents\registration certificate.jpg', 'registration certificate.jpg'],
    'forward slashes' => ['C:/Scans/Rechnung 2026.pdf', 'Rechnung 2026.pdf'],
    'network share' => ['\\server\Belege\Quittung.pdf', 'Quittung.pdf'],
    'Unix' => ['/home/max/scan.jpg', 'scan.jpg'],
    'file URL' => ['file:///C:/Temp/Brief.pdf', 'Brief.pdf'],
    'plain title' => ['Rechnung Muster GmbH 03/2026', 'Rechnung Muster GmbH 03/2026'],
    'date with colon' => ['Kassenbon 12:30', 'Kassenbon 12:30'],
]);
