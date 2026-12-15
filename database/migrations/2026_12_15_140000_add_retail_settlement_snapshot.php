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
        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->json('settlement_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('wallet_transactions')->whereNotNull('settlement_snapshot')->exists()) {
            throw new RuntimeException('Cannot drop recorded retail settlement snapshots.');
        }

        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->dropColumn('settlement_snapshot');
        });
    }
};
