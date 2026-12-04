<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Mail\MailInbox;
use App\Domain\Org\CurrentOrg;
use App\Http\Badges;
use App\Http\DataStamp;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * The menu badge numbers, fetched by app.js about once a minute – with the data stamp the windows follow (point 39).
 * A143: without cron every open page fetches the Mail-Eingang – the header says when it is due (core/badges.js then
 * posts "Postfach abrufen" quietly), so the Posteingang count shows new e-mails on every page.
 */
final class BadgeController
{
    public function __invoke(CurrentOrg $org): JsonResponse
    {
        $headers = ['Cache-Control' => 'no-store', 'X-DocHamster-Stamp' => DataStamp::of($org)];
        if (Gate::allows('documents.upload') && MailInbox::current()->due()) {
            $headers['X-DocHamster-Mail-Due'] = '1';
        }

        return response()->json(Badges::counts($org), 200, $headers);
    }
}
