<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Point 73 (2026-12-10): a receipt pack is built in one language – by default the one of the people it is for (F33).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipt_packs', static function (Blueprint $table): void {
            $table->string('locale', 5)->default('de');
        });
    }

    public function down(): void
    {
        Schema::table('receipt_packs', static function (Blueprint $table): void {
            $table->dropColumn('locale');
        });
    }
};
