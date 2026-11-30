<?php

declare(strict_types=1);

use App\Domain\Documents\DocumentIntake;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// A139 (2026-11-30): titles that are a full file path (print jobs, folder imports) become their file name once.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('documents')->where(static fn ($q) => $q->where('title', 'like', '_:%')->orWhere('title', 'like', '/%')->orWhere('title', 'like', 'file:/%'))
            ->select(['id', 'title'])->orderBy('id')->chunk(500, static function ($rows): void {
                foreach ($rows as $row) {
                    $title = DocumentIntake::readableTitle((string) $row->title);
                    if ($title !== $row->title) {
                        DB::table('documents')->where('id', $row->id)->update(['title' => $title]);
                    }
                }
            });
    }

    public function down(): void {}
};
