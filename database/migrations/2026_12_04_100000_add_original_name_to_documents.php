<?php

declare(strict_types=1);

use App\Jobs\Local\FindTextTwins;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Point 55: the file's own name as it came in (older documents have none). A132: of two open duplicate proposals
     * naming the same pair the other way round (point 49), the later one is withdrawn. A137: documents with nearly
     * the same text are looked for once in the background (FindTextTwins, the cron worker runs it).
     */
    public function up(): void
    {
        Schema::table('documents', static function (Blueprint $table): void {
            $table->string('original_name', 255)->nullable();
        });

        $seen = [];
        foreach (DB::table('assistant_proposals')->where('kind', 'duplicate')->where('status', 'open')->orderBy('created_at')->orderBy('id')->get(['id', 'org_id', 'payload']) as $row) {
            $payload = json_decode((string) $row->payload, true);
            $pair = [(string) ($payload['keep_id'] ?? ''), (string) ($payload['remove_id'] ?? '')];
            sort($pair);
            $key = $row->org_id.'|'.implode('|', $pair);
            if (isset($seen[$key])) {
                DB::table('assistant_proposals')->where('id', $row->id)->update(['status' => 'withdrawn', 'decided_at' => now(), 'updated_at' => now()]);
            }
            $seen[$key] = true;
        }

        if (DB::table('documents')->where('ocr_status', 'done')->exists()) {
            try {
                FindTextTwins::dispatch();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    public function down(): void
    {
        Schema::table('documents', static function (Blueprint $table): void {
            $table->dropColumn('original_name');
        });
    }
};
