<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Point 78: "nicht abzugsfähig" for a Grund/tag or a single booking or receipt (A170), the tax rate per year (A171).
return new class extends Migration
{
    public function up(): void
    {
        foreach (['m_jahresabschluss_rules', 'm_jahresabschluss_choices'] as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->boolean('nondeductible')->default(false);
            });
        }
        Schema::create('m_jahresabschluss_rates', static function (Blueprint $table): void {
            $table->ulid('org_id');
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('rate_bp');
            $table->primary(['org_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m_jahresabschluss_rates');
        foreach (['m_jahresabschluss_rules', 'm_jahresabschluss_choices'] as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->dropColumn('nondeductible');
            });
        }
    }
};
