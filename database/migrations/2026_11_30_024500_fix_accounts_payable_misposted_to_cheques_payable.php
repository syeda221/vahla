<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Move Vendor Payable entries accidentally posted to 'Cheques Payable' (CHQ-002)
     * into the proper 'Accounts Payable' (AP) control account and recalculate balances.
     */
    public function up(): void
    {
        DB::transaction(function () {
            $apAccount = DB::table('accounts')->where('account_code', 'AP')->first()
                ?? DB::table('accounts')->where('title', 'Accounts Payable')->first();

            if (! $apAccount) {
                $apId = DB::table('accounts')->insertGetId([
                    'head_id' => null,
                    'title' => 'Accounts Payable',
                    'account_code' => 'AP',
                    'opening_balance' => 0.00,
                    'current_balance' => 0.00,
                    'type' => 'Credit',
                    'status' => 1,
                    'is_active' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $apAccount = DB::table('accounts')->where('id', $apId)->first();
            }

            $chqPayable = DB::table('accounts')
                ->where('account_code', 'CHQ-002')
                ->orWhereRaw('LOWER(title) = ?', ['cheques payable'])
                ->first();

            if (! $chqPayable || (int) $chqPayable->id === (int) $apAccount->id) {
                return;
            }

            // Reassign misposted AP journal entries (never touch genuine cheque entries)
            DB::table('journal_entries')
                ->where('account_id', $chqPayable->id)
                ->where(function ($q) {
                    $q->where('party_type', \App\Models\Vendor::class)
                        ->orWhere('description', 'Debit Payable')
                        ->orWhere('description', 'like', 'Payable to Vendor%')
                        ->orWhere('description', 'like', 'Payment for Purchase%')
                        ->orWhere('description', 'like', 'Debit Note for Return%');
                })
                ->where(function ($q) {
                    $q->whereNull('description')
                        ->orWhere(function ($sq) {
                            $sq->where('description', 'not like', 'Cheques Payable%')
                                ->where('description', 'not like', 'Clear Cheques Payable%');
                        });
                })
                ->update(['account_id' => $apAccount->id]);

            // Reassign misposted AP voucher_details (never touch genuine cheque credit/clearing lines)
            DB::table('voucher_details')
                ->where('account_id', $chqPayable->id)
                ->where(function ($q) {
                    $q->where('narration', 'Debit Payable')
                        ->orWhere('narration', 'like', 'Payable to Vendor%')
                        ->orWhere('narration', 'like', 'Payment for Purchase%')
                        ->orWhere('narration', 'like', 'Debit Note for Return%');
                })
                ->where(function ($q) {
                    $q->whereNull('narration')
                        ->orWhere(function ($sq) {
                            $sq->where('narration', 'not like', 'Cheques Payable%')
                                ->where('narration', 'not like', 'Clear Cheques Payable%');
                        });
                })
                ->update(['account_id' => $apAccount->id]);

            // Recalculate current_balance on both accounts from journal entries
            foreach ([$apAccount->id, $chqPayable->id] as $accId) {
                $acc = DB::table('accounts')->where('id', $accId)->first();
                if ($acc) {
                    $jeNet = (float) DB::table('journal_entries')
                        ->where('account_id', $accId)
                        ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as net')
                        ->value('net');

                    DB::table('accounts')
                        ->where('id', $accId)
                        ->update([
                            'current_balance' => (float) ($acc->opening_balance ?? 0) + $jeNet,
                            'updated_at' => now(),
                        ]);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Intentionally left as a non-destructive data repair migration
    }
};
