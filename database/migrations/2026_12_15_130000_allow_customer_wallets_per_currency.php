<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Create the replacement first: MySQL's user_id FK needs a covering index.
        Schema::table('wallets', function (Blueprint $table): void {
            $table->unique(['user_id', 'currency']);
        });
        Schema::table('wallets', function (Blueprint $table): void {
            $table->dropUnique(['user_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('wallets')->select('user_id')->groupBy('user_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Cannot restore a single wallet per account while currency pockets exist.');
        }

        Schema::table('wallets', function (Blueprint $table): void {
            $table->unique('user_id');
        });
        Schema::table('wallets', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'currency']);
        });
    }
};
