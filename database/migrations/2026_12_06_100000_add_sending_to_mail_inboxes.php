<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Points 65, 66 (2026-12-04): sending documents by e-mail – the contacts ("Name <address>" per line, A145), where answers
// go (A147), the text under every sent e-mail (A149) – and the answer to rejected senders (point 66).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_inboxes', static function (Blueprint $table): void {
            $table->text('contacts')->nullable();
            $table->string('reply_to', 254)->nullable();
            $table->text('footer_text')->nullable();
            $table->boolean('reject_reply')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('mail_inboxes', static function (Blueprint $table): void {
            $table->dropColumn(['contacts', 'reply_to', 'footer_text', 'reject_reply']);
        });
    }
};
