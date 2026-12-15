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
        Schema::table('wallets', function (Blueprint $table): void {
            $table->longText('topup_fx_remainder')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('wallets')->whereNotNull('topup_fx_remainder')->exists()) {
            throw new RuntimeException('Cannot drop unapplied customer top-up FX remainders.');
        }

        Schema::table('wallets', function (Blueprint $table): void {
            $table->dropColumn('topup_fx_remainder');
        });
    }
};
