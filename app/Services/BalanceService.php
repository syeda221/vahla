<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountHead;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\VoucherDetail;
use App\Models\VoucherMaster;
use Illuminate\Support\Facades\DB;

class BalanceService
{
    /**
     * Get customer balance from journal entries
     * Positive = Customer owes money (Dr)
     * Negative = Customer has advance/credit (Cr)
     */
    public function getCustomerBalance($customer): float
    {
        if (!($customer instanceof Customer)) {
            $customer = Customer::find($customer);
        }

        if (! $customer) {
            return 0;
        }

        $this->ensureCustomerOpeningBalance($customer);

        // Sum of all journal entries for this customer (includes Opening Balance journal entry)
        $journalBalance = JournalEntry::where('party_type', Customer::class)
            ->where('party_id', $customer->id)
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->value('balance') ?? 0;

        return (float) $journalBalance;
    }

    /**
     * Ensure Opening Balance Journal Entry and CustomerLedger exist if customer has opening_balance > 0.
     */
    public function ensureCustomerOpeningBalance(Customer $customer): void
    {
        $opening = (float) ($customer->opening_balance ?? 0);
        if ($opening <= 0) {
            return;
        }

        $hasObJournal = JournalEntry::where(function ($q) use ($customer) {
            $q->where('source_type', Customer::class)->where('source_id', $customer->id)
              ->orWhere(function ($sq) use ($customer) {
                  $sq->where('party_type', Customer::class)->where('party_id', $customer->id);
              });
        })
        ->where(function ($q) {
            $q->where('description', 'Opening Balance')
              ->orWhere('description', 'LIKE', 'Opening Balance%');
        })
        ->exists();

        if (! $hasObJournal) {
            try {
                $journalService = app(JournalEntryService::class);
                $arId = $this->getAccountsReceivableId();
                $entryDate = $customer->created_at ? $customer->created_at->format('Y-m-d') : now()->format('Y-m-d');

                $journalService->recordEntry(
                    $customer,
                    $arId,
                    $opening,
                    0,
                    'Opening Balance',
                    $entryDate,
                    $customer
                );

                \App\Models\CustomerLedger::firstOrCreate(
                    [
                        'customer_id' => $customer->id,
                        'previous_balance' => 0,
                        'opening_balance' => $opening,
                    ],
                    [
                        'admin_or_user_id' => auth()->id() ?? 1,
                        'closing_balance' => $opening,
                        'description' => 'Opening Balance',
                        'created_at' => $customer->created_at ?? now(),
                    ]
                );
            } catch (\Exception $e) {
                \Log::error('ensureCustomerOpeningBalance error: ' . $e->getMessage());
            }
        }
    }

    /**
     * Get customer balance before a specific date
     */
    public function getCustomerBalanceBeforeDate(int $customerId, string $date): float
    {
        $journalBalance = JournalEntry::where('party_type', Customer::class)
            ->where('party_id', $customerId)
            ->where('entry_date', '<', $date)
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->value('balance') ?? 0;

        return (float) $journalBalance;
    }

    /**
     * Get customer ledger entries for a date range
     */
    public function getCustomerLedger(int $customerId, string $startDate, string $endDate): array
    {
        $customer = Customer::find($customerId);
        if (! $customer) {
            return [
                'customer' => null,
                'opening_balance' => 0,
                'transactions' => [],
            ];
        }

        $this->ensureCustomerOpeningBalance($customer);

        $startDateStr = \Carbon\Carbon::parse($startDate)->format('Y-m-d');
        $endDateStr = \Carbon\Carbon::parse($endDate)->format('Y-m-d');

        // Get opening balance (balance before start date)
        $openingBalance = $this->getCustomerBalanceBeforeDate($customerId, $startDateStr);

        // Get journal entries in range (strict chronological: date, opening entries first, then ID)
        $entries = JournalEntry::where('party_type', Customer::class)
            ->where('party_id', $customerId)
            ->whereBetween('entry_date', [$startDateStr, $endDateStr])
            ->orderByRaw('DATE(entry_date) ASC')
            ->orderByRaw('CASE WHEN source_type = ? THEN 0 ELSE 1 END ASC', [Customer::class])
            ->orderBy('id', 'asc')
            ->get();

        // Calculate running balance
        $runningBalance = $openingBalance;
        $transactions = $entries->map(function ($entry) use (&$runningBalance) {
            $runningBalance += ($entry->debit - $entry->credit);

            return [
                'id' => $entry->id,
                'date' => $entry->entry_date,
                'description' => $entry->description,
                'debit' => $entry->debit,
                'credit' => $entry->credit,
                'balance' => $runningBalance,
                'source_type' => $entry->source_type,
                'source_id' => $entry->source_id,
            ];
        });

        return [
            'customer' => $customer,
            'opening_balance' => $openingBalance,
            'closing_balance' => $runningBalance,
            'transactions' => $transactions,
        ];
    }

    /**
     * Get vendor balance directly from purchases & payments
     * Positive = We owe vendor (Payable)
     * Logic: Opening + Purchases - Payments - Purchase Returns
     */
    public function getVendorBalance(int $vendorId): float
    {
        $vendor = \App\Models\Vendor::find($vendorId);
        if ($vendor) {
            $this->ensureVendorOpeningBalance($vendor);
        }

        $apId = $this->getAccountsPayableId();
        
        $balance = JournalEntry::where('party_type', \App\Models\Vendor::class)
            ->where('party_id', $vendorId)
            ->where('account_id', $apId)
            ->selectRaw('COALESCE(SUM(credit) - SUM(debit), 0) as balance')
            ->value('balance') ?? 0;

        return (float) $balance;
    }

    /**
     * Ensure Opening Balance Journal Entry and VendorLedger exist if vendor has opening_balance > 0.
     */
    public function ensureVendorOpeningBalance(\App\Models\Vendor $vendor): void
    {
        $opening = (float) ($vendor->opening_balance ?? 0);
        if ($opening <= 0) {
            return;
        }

        $hasObJournal = JournalEntry::where(function ($q) use ($vendor) {
            $q->where('source_type', \App\Models\Vendor::class)->where('source_id', $vendor->id)
              ->orWhere(function ($sq) use ($vendor) {
                  $sq->where('party_type', \App\Models\Vendor::class)->where('party_id', $vendor->id);
              });
        })
        ->where(function ($q) {
            $q->where('description', 'Opening Balance')
              ->orWhere('description', 'LIKE', 'Opening Balance%');
        })
        ->exists();

        if (! $hasObJournal) {
            try {
                $journalService = app(JournalEntryService::class);
                $apId = $this->getAccountsPayableId();
                $entryDate = $vendor->created_at ? $vendor->created_at->format('Y-m-d') : now()->format('Y-m-d');

                $journalService->recordEntry(
                    $vendor,
                    $apId,
                    0,
                    $opening,
                    'Opening Balance',
                    $entryDate,
                    $vendor
                );

                \App\Models\VendorLedger::firstOrCreate(
                    [
                        'vendor_id' => $vendor->id,
                        'previous_balance' => 0,
                        'opening_balance' => $opening,
                    ],
                    [
                        'admin_or_user_id' => auth()->id() ?? 1,
                        'closing_balance' => $opening,
                        'description' => 'Opening Balance',
                        'created_at' => $vendor->created_at ?? now(),
                    ]
                );
            } catch (\Exception $e) {
                \Log::error('ensureVendorOpeningBalance error: ' . $e->getMessage());
            }
        }
    }

    /**
     * Get vendor balance before a specific date
     */
    public function getVendorBalanceBeforeDate(int $vendorId, string $date): float
    {
        $vendor = \App\Models\Vendor::find($vendorId);
        if ($vendor) {
            $this->ensureVendorOpeningBalance($vendor);
        }

        $dateStr = \Carbon\Carbon::parse($date)->format('Y-m-d');
        $apId = $this->getAccountsPayableId();

        $balance = JournalEntry::where('party_type', \App\Models\Vendor::class)
            ->where('party_id', $vendorId)
            ->where('account_id', $apId)
            ->where(function ($q) use ($dateStr) {
                $q->whereDate('entry_date', '<', $dateStr)
                  ->orWhere('entry_date', '<', $dateStr);
            })
            ->selectRaw('COALESCE(SUM(credit) - SUM(debit), 0) as balance')
            ->value('balance') ?? 0;

        return (float) $balance;
    }

    /**
     * Get Financial Summary for Dashboard
     */
    public function getFinancialSummary(string $startDate, string $endDate): array
    {
        // 1. Sales Revenue (Credit entries in Sales Account)
        // Assuming Sales Account ID is 4 (Standard) or fetch by code
        $salesHeadId = 4; // Income
        $sales = JournalEntry::whereHas('account', function ($q) use ($salesHeadId) {
            $q->where('head_id', $salesHeadId);
        })
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->sum('credit');

        // 2. Purchase Expense (Debit entries in Expense Account)
        $expenseHeadId = 3; // Expense
        $purchases = JournalEntry::whereHas('account', function ($q) use ($expenseHeadId) {
            $q->where('head_id', $expenseHeadId);
        })
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->sum('debit');

        // 3. Total Receivables (Money people owe us)
        $receivables = \App\Models\CustomerLedger::sum('closing_balance'); // Use legacy for now or calculate from journals

        // 4. Total Payables (Money we owe vendors)
        // Calculate from Journal Entries since we just implemented it
        $payables = JournalEntry::where('party_type', \App\Models\Vendor::class)
            ->selectRaw('COALESCE(SUM(credit) - SUM(debit), 0) as balance')
            ->value('balance') ?? 0;

        return [
            'sales' => $sales,
            'purchases' => $purchases,
            'receivables' => $receivables,
            'payables' => $payables,
            'net_cash_flow' => $sales - $purchases, // Rough estimate
        ];
    }

    /**
     * Get vendor ledger entries for a date range
     * Builds from purchases + payment journal entries directly
     */
    public function getVendorLedger(int $vendorId, string $startDate, string $endDate): array
    {
        $vendor = \App\Models\Vendor::find($vendorId);
        if (! $vendor) {
            return ['vendor' => null, 'opening_balance' => 0, 'closing_balance' => 0, 'transactions' => []];
        }

        $startDateStr = \Carbon\Carbon::parse($startDate)->format('Y-m-d');
        $endDateStr = \Carbon\Carbon::parse($endDate)->format('Y-m-d');
        $startDay = \Carbon\Carbon::parse($startDate)->startOfDay()->format('Y-m-d H:i:s');
        $endDay = \Carbon\Carbon::parse($endDate)->endOfDay()->format('Y-m-d H:i:s');

        $openingBalance = $this->getVendorBalanceBeforeDate($vendorId, $startDateStr);

        // Purchases in range (Increase payable - they go in Credit column = money we owe vendor)
        // Include direct purchases, approved/received/posted purchase invoices, while excluding draft purchase orders
        $purchases = DB::table('purchases')->whereNull('deleted_at')
            ->where('vendor_id', $vendorId)
            ->where(function ($q) {
                $q->whereIn('status_purchase', ['approved', 'Approved', 'posted', 'Posted', 'received', 'Received', 'partial', 'Partial', 'Returned', 'returned'])
                  ->orWhere(function ($sq) {
                      $sq->where('purchase_type', '!=', 'purchase_order')
                         ->where('status_purchase', '!=', 'draft');
                  });
            })
            ->where(function ($q) use ($startDateStr, $endDateStr, $startDay, $endDay) {
                $q->whereBetween('purchase_date', [$startDateStr, $endDateStr])
                  ->orWhereBetween('purchase_date', [$startDay, $endDay])
                  ->orWhere(function ($sq) use ($startDateStr, $endDateStr) {
                      $sq->whereDate('purchase_date', '>=', $startDateStr)
                         ->whereDate('purchase_date', '<=', $endDateStr);
                  });
            })
            ->select('id', 'invoice_no', 'net_amount', 'purchase_date')
            ->get()
            ->map(function ($p) {
                $d = $p->purchase_date ? \Carbon\Carbon::parse($p->purchase_date)->format('Y-m-d') : now()->format('Y-m-d');
                return [
                    'source_type'   => 'Purchase',
                    'source_id'     => $p->id,
                    'date'          => $d,
                    'description'   => 'Purchase Invoice #' . ($p->invoice_no ?? 'PINV-' . str_pad($p->id, 4, '0', STR_PAD_LEFT)),
                    'debit'         => 0,
                    'credit'        => (float) $p->net_amount, // Cr = we owe vendor more
                    'sort_date'     => $d,
                    'sort_priority' => 1,
                    'sort_id'       => (int) $p->id,
                ];
            });

        // Purchase Returns in range (Reduce payable)
        $returns = DB::table('purchase_returns')
            ->where('vendor_id', $vendorId)
            ->where(function ($q) use ($startDateStr, $endDateStr, $startDay, $endDay) {
                $q->whereBetween('return_date', [$startDateStr, $endDateStr])
                  ->orWhereBetween('return_date', [$startDay, $endDay])
                  ->orWhere(function ($sq) use ($startDateStr, $endDateStr) {
                      $sq->whereDate('return_date', '>=', $startDateStr)
                         ->whereDate('return_date', '<=', $endDateStr);
                  });
            })
            ->select('id', 'return_invoice', 'net_amount', 'return_date')
            ->get()
            ->map(function ($r) {
                $d = $r->return_date ? \Carbon\Carbon::parse($r->return_date)->format('Y-m-d') : now()->format('Y-m-d');
                return [
                    'source_type'   => 'PurchaseReturn',
                    'source_id'     => $r->id,
                    'date'          => $d,
                    'description'   => 'Purchase Return #' . ($r->return_invoice ?? 'PRET-' . str_pad($r->id, 4, '0', STR_PAD_LEFT)),
                    'debit'         => (float) $r->net_amount, // Dr = reduces what we owe
                    'credit'        => 0,
                    'sort_date'     => $d,
                    'sort_priority' => 2,
                    'sort_id'       => (int) $r->id,
                ];
            });

        // Payments in range: AP debit journal entries against this vendor (excluding duplicate purchase/return voucher entries)
        $apId = $this->getAccountsPayableId();
        $payments = JournalEntry::where('party_type', \App\Models\Vendor::class)
            ->where('party_id', $vendorId)
            ->where('account_id', $apId)
            ->whereNot('description', 'like', 'Payable to Vendor%')
            ->whereNot('description', 'like', 'Debit Note for Return%')
            ->where(function ($q) use ($startDateStr, $endDateStr, $startDay, $endDay) {
                $q->whereBetween('entry_date', [$startDateStr, $endDateStr])
                  ->orWhereBetween('entry_date', [$startDay, $endDay])
                  ->orWhere(function ($sq) use ($startDateStr, $endDateStr) {
                      $sq->whereDate('entry_date', '>=', $startDateStr)
                         ->whereDate('entry_date', '<=', $endDateStr);
                  });
            })
            ->orderByRaw('DATE(entry_date) ASC')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function ($e) {
                $d = $e->entry_date instanceof \Carbon\Carbon
                    ? $e->entry_date->format('Y-m-d')
                    : ($e->entry_date ? \Carbon\Carbon::parse($e->entry_date)->format('Y-m-d') : now()->format('Y-m-d'));
                $isOpening = ($e->source_type === \App\Models\Vendor::class);
                return [
                    'source_type'   => $e->source_type,
                    'source_id'     => $e->source_id,
                    'date'          => $d,
                    'description'   => $e->description,
                    'debit'         => (float) $e->debit,   // Dr = reduces what we owe
                    'credit'        => (float) $e->credit,  // Cr = increases what we owe (e.g. refunds/adjustments)
                    'sort_date'     => $d,
                    'sort_priority' => $isOpening ? 0 : 3,
                    'sort_id'       => (int) $e->id,
                ];
            });

        // Merge & sort strictly by date, priority (opening -> purchase -> return -> payment), then ID
        $all = collect([])
            ->merge($purchases)
            ->merge($returns)
            ->merge($payments)
            ->sort(function ($a, $b) {
                $cmp = strcmp((string) ($a['sort_date'] ?? ''), (string) ($b['sort_date'] ?? ''));
                if ($cmp !== 0) {
                    return $cmp;
                }
                $pCmp = ((int) ($a['sort_priority'] ?? 9)) <=> ((int) ($b['sort_priority'] ?? 9));
                if ($pCmp !== 0) {
                    return $pCmp;
                }
                return ((int) ($a['sort_id'] ?? 0)) <=> ((int) ($b['sort_id'] ?? 0));
            })
            ->values();

        $runningBalance = $openingBalance;
        $transactions = $all->map(function ($row) use (&$runningBalance) {
            // Credit = payable increases | Debit = payable decreases
            $runningBalance += $row['credit'] - $row['debit'];
            return array_merge($row, ['balance' => $runningBalance]);
        });

        return [
            'vendor'          => $vendor,
            'opening_balance' => $openingBalance,
            'closing_balance' => $runningBalance,
            'transactions'    => $transactions,
        ];
    }

    /**
     * Create a Receipt Voucher using VoucherMaster + JournalEntry
     */
    public function createReceiptVoucher(
        Customer $customer,
        float $amount,
        int $cashAccountId,
        string $date,
        ?string $description = null,
        $source = null
    ): VoucherMaster {
        return DB::transaction(function () use ($customer, $amount, $cashAccountId, $date, $description) {

            // 1. Generate voucher number
            $voucherNo = $this->generateVoucherNo('receipt');

            // 2. Create VoucherMaster
            $voucher = VoucherMaster::create([
                'voucher_type' => VoucherMaster::TYPE_RECEIPT,
                'voucher_no' => $voucherNo,
                'date' => $date,
                'party_type' => Customer::class,
                'party_id' => $customer->id,
                'total_amount' => $amount,
                'remarks' => $description ?? "Receipt from {$customer->customer_name}",
                'status' => VoucherMaster::STATUS_POSTED,
                'created_by' => auth()->id(),
                'posted_at' => now(),
            ]);

            // 3. Create VoucherDetails (Dr Cash, Cr Receivable)
            $receivableAccountId = $this->getAccountsReceivableId();

            // Debit Cash/Bank
            VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id' => $cashAccountId,
                'debit' => $amount,
                'credit' => 0,
                'narration' => 'Cash/Bank received',
            ]);

            // Credit Accounts Receivable
            VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id' => $receivableAccountId,
                'debit' => 0,
                'credit' => $amount,
                'narration' => 'Customer payment received',
            ]);

            // 4. Create Journal Entries
            $journalService = app(JournalEntryService::class);

            // Dr Cash
            $journalService->recordEntry(
                $voucher,
                $cashAccountId,
                $amount,
                0,
                $description ?? "Receipt #{$voucherNo}",
                $date
            );

            // Cr Receivable (with Customer party)
            $journalService->recordEntry(
                $voucher,
                $receivableAccountId,
                0,
                $amount,
                $description ?? "Receipt #{$voucherNo}",
                $date,
                $customer
            );

            return $voucher;
        });
    }

    /**
     * Create a Sale Invoice Voucher
     */
    public function createSaleVoucher(
        Customer $customer,
        float $amount,
        ?string $invoiceNo,
        string $date
    ): VoucherMaster {
        $invoiceNo = $invoiceNo ?: 'INV-N/A';
        return DB::transaction(function () use ($customer, $amount, $invoiceNo, $date) {

            $voucherNo = $this->generateVoucherNo('journal');

            $voucher = VoucherMaster::create([
                'voucher_type' => VoucherMaster::TYPE_JOURNAL,
                'voucher_no' => $voucherNo,
                'date' => $date,
                'party_type' => Customer::class,
                'party_id' => $customer->id,
                'total_amount' => $amount,
                'remarks' => "Sale Invoice #{$invoiceNo}",
                'status' => VoucherMaster::STATUS_POSTED,
                'created_by' => auth()->id(),
                'posted_at' => now(),
            ]);

            $receivableAccountId = $this->getAccountsReceivableId();
            $salesAccountId = $this->getSalesRevenueId();

            // Dr Receivable
            VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id' => $receivableAccountId,
                'debit' => $amount,
                'credit' => 0,
                'narration' => "Sale Invoice #{$invoiceNo}",
            ]);

            // Cr Sales Revenue
            VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id' => $salesAccountId,
                'debit' => 0,
                'credit' => $amount,
                'narration' => "Sale Invoice #{$invoiceNo}",
            ]);

            // Journal Entries
            $journalService = app(JournalEntryService::class);

            // Dr Receivable with customer party
            $journalService->recordEntry(
                $voucher,
                $receivableAccountId,
                $amount,
                0,
                "Sale Invoice #{$invoiceNo}",
                $date,
                $customer
            );

            // Cr Sales
            $journalService->recordEntry(
                $voucher,
                $salesAccountId,
                0,
                $amount,
                "Sale Invoice #{$invoiceNo}",
                $date
            );

            return $voucher;
        });
    }

    /**
     * Generate unique voucher number
     */
    private function generateVoucherNo(string $type): string
    {
        $prefix = match ($type) {
            'receipt' => 'RV',
            'payment' => 'PV',
            'expense' => 'EV',
            'journal' => 'JV',
            default => 'V',
        };

        $year = date('Y');
        $lastVoucher = VoucherMaster::where('voucher_type', $type)
            ->where('voucher_no', 'like', "{$prefix}-{$year}-%")
            ->orderBy('id', 'desc')
            ->first();

        if ($lastVoucher) {
            $lastNum = (int) substr($lastVoucher->voucher_no, -4);
            $nextNum = $lastNum + 1;
        } else {
            $nextNum = 1;
        }

        return "{$prefix}-{$year}-".str_pad($nextNum, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Get Accounts Receivable account ID
     */
    public function getAccountsReceivableId(): int
    {
        $account = Account::where('account_code', 'AR')->first()
            ?? Account::where('title', 'Accounts Receivable')->first();

        if (! $account) {
            $account = Account::create([
                'title' => 'Accounts Receivable',
                'account_code' => 'AR',
                'type' => 'Debit',
                'head_id' => null,
                'opening_balance' => 0,
                'status' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Sales Revenue account ID
     */
    public function getSalesRevenueId(): int
    {
        $account = Account::where('account_code', 'SALES')->first()
            ?? Account::where('title', 'Sales Revenue')->first()
            ?? Account::where('title', 'like', '%Sales%')->first();

        if (! $account) {
            $account = Account::create([
                'title' => 'Sales Revenue',
                'account_code' => 'SALES',
                'type' => 'Credit', // Income is Credit nature
                'head_id' => null,
                'opening_balance' => 0,
                'status' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Cash account ID
     */
    public function getCashAccountId(): int
    {
        $account = Account::where('account_code', 'CASH')->first()
            ?? Account::where('title', 'Cash IN HAND')->first()
            ?? Account::where('title', 'Cash Account')->first()
            ?? Account::where('title', 'like', '%Cash%')->first();

        if (! $account) {
            $account = Account::create([
                'title' => 'Cash Account',
                'account_code' => 'CASH',
                'type' => 'Debit', // Asset is Debit nature
                'head_id' => null,
                'opening_balance' => 0,
                'status' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Accounts Payable account ID (Liability)
     * Auto-creates if missing. Must never match 'Cheques Payable' (CHQ-002).
     */
    public function getAccountsPayableId(): int
    {
        $account = Account::where('account_code', 'AP')->first()
            ?? Account::where('title', 'Accounts Payable')->first();

        if (! $account) {
            \Log::info("BalanceService: 'Accounts Payable' missing, creating it.");
            $account = Account::create([
                'title' => 'Accounts Payable',
                'account_code' => 'AP',
                'type' => 'Credit', // Liability is Cr nature
                'head_id' => null,
                'opening_balance' => 0,
                'status' => 1,
                'is_active' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Purchase Expense account ID (Expense)
     * Auto-creates if missing.
     */
    public function getPurchaseExpenseId(): int
    {
        $account = Account::whereIn('account_code', ['PUR-EXP', 'PURCHASE', 'COGS'])->first()
            ?? Account::where('title', 'Purchase Expense')->first()
            ?? Account::where('title', 'like', '%Purchase%')->first()
            ?? Account::where('title', 'like', '%Cost of Goods%')->first();

        if (! $account) {
            \Log::info("BalanceService: 'Purchase Expense' missing, creating it.");
            $account = Account::create([
                'title' => 'Purchase Expense',
                'account_code' => 'PURCHASE',
                'type' => 'Debit', // Expense is Dr nature
                'head_id' => null, // Or look for Expense head
                'opening_balance' => 0,
                'status' => 1,
                'is_active' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Discount Allowed account ID (Expense - Dr)
     */
    public function getDiscountAllowedAccountId(): int
    {
        $account = Account::where('account_code', 'DISC-EXP')
            ->orWhere('title', 'like', '%Discount Allowed%')
            ->orWhere('title', 'like', '%Discount Expense%')
            ->first();

        if (! $account) {
            $head = AccountHead::whereRaw('LOWER(name) LIKE ?', ['%expense%'])->first();
            $account = Account::create([
                'title' => 'Discount Allowed',
                'account_code' => 'DISC-EXP',
                'type' => 'Debit',
                'head_id' => $head ? $head->id : null,
                'opening_balance' => 0,
                'status' => 1,
                'is_active' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Discount Received account ID (Income - Cr)
     */
    public function getDiscountReceivedAccountId(): int
    {
        $account = Account::where('account_code', 'DISC-INC')
            ->orWhere('title', 'like', '%Discount Received%')
            ->orWhere('title', 'like', '%Discount Income%')
            ->first();

        if (! $account) {
            $head = AccountHead::whereRaw('LOWER(name) LIKE ?', ['%income%'])
                ->orWhereRaw('LOWER(name) LIKE ?', ['%revenue%'])
                ->first();
            $account = Account::create([
                'title' => 'Discount Received',
                'account_code' => 'DISC-INC',
                'type' => 'Credit',
                'head_id' => $head ? $head->id : null,
                'opening_balance' => 0,
                'status' => 1,
                'is_active' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Tax Deducted Receivable account ID (Advance Tax / Asset - Dr)
     */
    public function getTaxDeductedReceivableAccountId(): int
    {
        $account = Account::where('account_code', 'TAX-REC')
            ->orWhere('title', 'like', '%Advance Tax%')
            ->orWhere('title', 'like', '%Tax Deducted%')
            ->orWhere('title', 'like', '%WHT Receivable%')
            ->first();

        if (! $account) {
            $head = AccountHead::whereRaw('LOWER(name) LIKE ?', ['%asset%'])->first();
            $account = Account::create([
                'title' => 'Advance Income Tax / WHT Deducted',
                'account_code' => 'TAX-REC',
                'type' => 'Debit',
                'head_id' => $head ? $head->id : null,
                'opening_balance' => 0,
                'status' => 1,
                'is_active' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Tax Withheld Payable account ID (WHT Payable / Liability - Cr)
     */
    public function getTaxWithheldPayableAccountId(): int
    {
        $account = Account::where('account_code', 'WHT-PAY')
            ->orWhere('title', 'like', '%Tax Payable%')
            ->orWhere('title', 'like', '%WHT Payable%')
            ->orWhere('title', 'like', '%Withholding Tax%')
            ->first();

        if (! $account) {
            $head = AccountHead::whereRaw('LOWER(name) LIKE ?', ['%liabilit%'])->first();
            $account = Account::create([
                'title' => 'Withholding Tax Payable',
                'account_code' => 'WHT-PAY',
                'type' => 'Credit',
                'head_id' => $head ? $head->id : null,
                'opening_balance' => 0,
                'status' => 1,
                'is_active' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Format balance with Dr/Cr indicator
     */
    public static function formatBalance(float $balance): string
    {
        $formatted = number_format(abs($balance), 2);
        $suffix = $balance >= 0 ? 'Dr' : 'Cr';

        return "{$formatted} {$suffix}";
    }
}
