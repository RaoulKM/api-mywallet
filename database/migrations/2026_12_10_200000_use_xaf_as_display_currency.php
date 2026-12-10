<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Business records are always in the app currency (XAF). Rows created while the sandbox
 * currency (EUR) was used for display are switched to XAF. momo_operations keeps the
 * currency actually sent to MoMo.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cur = config('mywallet.currency', 'XAF');
        foreach (['savings_accounts', 'savings_transactions', 'transfers', 'refunds'] as $table) {
            DB::table($table)->where('currency', '!=', $cur)->update(['currency' => $cur]);
        }
    }

    public function down(): void {}
};
