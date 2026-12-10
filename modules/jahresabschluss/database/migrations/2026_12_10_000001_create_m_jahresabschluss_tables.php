<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The Jahresabschluss module's own tables (prefix m_jahresabschluss_, D-041): the tax rate, which Grund/tag goes on
// which line, a line chosen for one booking or receipt, the opening balances per year and the year-end entries.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m_jahresabschluss_settings', static function (Blueprint $table): void {
            $table->ulid('org_id')->primary();
            $table->unsignedInteger('rate_bp')->default(0);
            $table->string('currency', 3)->default('EUR');
            $table->timestamps();
        });
        Schema::create('m_jahresabschluss_rules', static function (Blueprint $table): void {
            $table->ulid('org_id');
            $table->string('kind', 10);
            $table->ulid('source_id');
            $table->string('line', 30);
            $table->primary(['org_id', 'kind', 'source_id']);
        });
        Schema::create('m_jahresabschluss_choices', static function (Blueprint $table): void {
            $table->ulid('org_id');
            $table->ulid('subject_id');
            $table->string('line', 30);
            $table->primary(['org_id', 'subject_id']);
        });
        Schema::create('m_jahresabschluss_openings', static function (Blueprint $table): void {
            $table->ulid('org_id');
            $table->unsignedSmallInteger('year');
            $table->string('line', 40);
            $table->bigInteger('amount_minor');
            $table->primary(['org_id', 'year', 'line']);
        });
        Schema::create('m_jahresabschluss_entries', static function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->ulid('org_id');
            $table->unsignedSmallInteger('year');
            $table->string('text', 200);
            $table->bigInteger('amount_minor');
            $table->string('debit', 30);
            $table->string('credit', 30);
            $table->timestamps();
            $table->index(['org_id', 'year']);
        });
    }

    public function down(): void
    {
        foreach (['entries', 'openings', 'choices', 'rules', 'settings'] as $name) {
            Schema::dropIfExists('m_jahresabschluss_'.$name);
        }
    }
};
