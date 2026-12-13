<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ukuran seragam per karyawan (PR #18).
 * shirt_size  : XS, S, M, L, XL, 2XL … 5XL (XXL dari data lama disamakan ke 2XL)
 * pants_size  : lingkar pinggang dalam inci (26–50)
 * sizes_source: dari mana data terakhir — self (karyawan), admin, import (Excel "Data Seragam")
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('shirt_size', 5)->nullable()->index();
            $table->unsignedTinyInteger('pants_size')->nullable()->index();
            $table->timestamp('sizes_updated_at')->nullable();
            $table->string('sizes_source', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['shirt_size']);
            $table->dropIndex(['pants_size']);
            $table->dropColumn(['shirt_size', 'pants_size', 'sizes_updated_at', 'sizes_source']);
        });
    }
};
