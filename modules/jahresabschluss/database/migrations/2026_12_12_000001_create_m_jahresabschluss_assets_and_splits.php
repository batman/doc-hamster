<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Point 82: assets with their useful life, depreciated year by year (A184), and bookings split over lines (A185).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m_jahresabschluss_assets', static function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->ulid('org_id')->index();
            $table->string('name', 120);
            $table->unsignedBigInteger('cost_minor');
            $table->unsignedSmallInteger('first_year');
            $table->unsignedSmallInteger('years');
            $table->timestamps();
        });
        Schema::create('m_jahresabschluss_splits', static function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->ulid('org_id')->index();
            $table->ulid('subject_id')->index();
            $table->string('line', 40);
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('m_jahresabschluss_splits');
        Schema::dropIfExists('m_jahresabschluss_assets');
    }
};
