<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AccountHead;
use App\Models\ExpenseCategory;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\ExpenseVoucher;
use App\Models\Narration;
use App\Models\PaymentVoucher;
use App\Models\ReceiptsVoucher;
use App\Models\VendorLedger;
use App\Models\Voucher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VoucherController extends Controller
{
    public function index($type)
    {

        // Sirf selected type ka data laa lo
        $vouchers = Voucher::where('voucher_type', $type)->latest()->get();
        $narration = Narration::where('expense_head', $type)->get();

        return view('admin_panel.accounts.expenses', [
            'vouchers' => $vouchers,
            'type' => $type,
            'narration' => $narration,
        ]);
    }

    public function store(Request $request)
    {
        // Validate that arrays are present and match in length
        $request->validate([
            'date' => 'required',
            'type' => 'required',
            'person' => 'required',
            'narration' => 'required',
            'amount' => 'required',
        ]);

        // Loop through each row and create a voucher
        foreach ($request->date as $index => $date) {
            Voucher::create([
                'voucher_type' => $request->sub_head,
                'sales_officer' => auth()->user()->name,
                'date' => $date,
                'type' => $request->type[$index],
                'person' => $request->person[$index],
                'sub_head' => $request->sub_head[$index] ?? null,
                'narration' => $request->narration[$index],
                'amount' => $request->amount[$index],
                'status' => 'draft',
            ]);
        }

        return back()->with('success', 'Vouchers saved successfully!');
    }

    /**
     * Display the specified resource.
     */
    public function show(Voucher $voucher)
    {
        //
    }

    public function receipt($id)
    {
        $voucher = Voucher::findOrFail($id);

        $customerName = $voucher->person; // Default
        $customerAddress = '-';
        $closingBalance = 0;

        // yahan accounts bhi show karwayn all heads
        // bank cash
        if ($voucher->type === 'Main Customer' && $voucher->mainCustomer) {
            $customerName = $voucher->mainCustomer->customer_name;
            $customerAddress = $voucher->mainCustomer->address;
            $closingBalance = $voucher->mainCustomer->closing_balance;
        } elseif ($voucher->type === 'Sub Customer' && $voucher->subCustomer) {
            $customerName = $voucher->subCustomer->customer_name;
            $customerAddress = $voucher->subCustomer->address;
            $closingBalance = $voucher->subCustomer->closing_balance;
        }

        return view('admin_panel.accounts.receipt', compact('voucher', 'customerName', 'customerAddress', 'closingBalance'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Voucher $voucher)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Voucher $voucher)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Voucher $voucher)
    {
        //
    }

    public function all_recepit_vochers()
    {
        // V2: Fetch Receipt Vouchers only
        $receipts = \App\Models\VoucherMaster::where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
            ->with('party') // Eager load the polymorphic party
            ->orderBy('id', 'DESC')
            ->get();

        // Batch map Auto-Receipt sale invoice numbers -> Sale IDs (zero N+1)
        $autoSaleInvNos = [];
        foreach ($receipts as $v) {
            if (preg_match('/Auto-Receipt\s+for\s+Sale\s+Invoice\s+#([A-Za-z0-9_-]+)/i', (string) ($v->remarks ?? ''), $m)) {
                $autoSaleInvNos[] = $m[1];
            }
        }
        $saleIdByInvNo = !empty($autoSaleInvNos)
            ? DB::table('sales')->whereIn('invoice_no', array_unique($autoSaleInvNos))->pluck('id', 'invoice_no')->all()
            : [];

        $user = auth()->user();
        $isSuper = $user ? ($user->hasRole('Super Admin') || $user->hasRole('superAdmin') || $user->hasRole('admin')) : false;
        $canEditSale = $user ? ($isSuper || $user->can('sales.edit')) : false;

        foreach ($receipts as $voucher) {
            $typeLabel = '-';
            $partyName = '-';

            if ($voucher->party) {
                // Determine Label from Class Name
                $class = get_class($voucher->party);
                if (str_contains($class, 'Customer')) {
                    $typeLabel = 'Customer';
                    $partyName = $voucher->party->customer_name ?? $voucher->party->name ?? '-';
                } elseif (str_contains($class, 'Vendor')) {
                    $typeLabel = 'Vendor';
                    $partyName = $voucher->party->name ?? '-';
                } elseif (str_contains($class, 'Account')) {
                    $typeLabel = 'Account';
                    $partyName = $voucher->party->title ?? '-';
                } else {
                    $typeLabel = class_basename($class);
                    $partyName = $voucher->party->name ?? '-';
                }
            }

            // Attach for View
            $voucher->type_label = $typeLabel;
            $voucher->party_name = $partyName;

            // Map old fields to new fields for View compatibility (or update View)
            // View uses: rvid, receipt_date, entry_date
            $voucher->rvid = $voucher->voucher_no;
            $voucher->receipt_date = $voucher->date ? $voucher->date->format('Y-m-d') : '-';
            $voucher->entry_date = $voucher->created_at ? $voucher->created_at->format('Y-m-d') : '-';

            if ($this->isEditableReceivePaymentVoucher($voucher)) {
                $voucher->can_edit = true;
                $voucher->edit_url = route('vouchers.receive_payment.edit', $voucher->id);
                $voucher->edit_title = 'Edit Receive Payment';
                $voucher->edit_is_linked_doc = false;
            } elseif ($canEditSale && preg_match('/Auto-Receipt\s+for\s+Sale\s+Invoice\s+#([A-Za-z0-9_-]+)/i', (string) ($voucher->remarks ?? ''), $m) && !empty($saleIdByInvNo[$m[1]])) {
                $voucher->can_edit = true;
                $voucher->edit_url = route('sales.edit', $saleIdByInvNo[$m[1]]);
                $voucher->edit_title = 'Edit Sale Invoice #' . $m[1];
                $voucher->edit_is_linked_doc = true;
            } else {
                $voucher->can_edit = false;
                $voucher->edit_url = null;
                $voucher->edit_title = '';
                $voucher->edit_is_linked_doc = false;
            }

            // Fix: Map total_amount to amount for View compatibility
            if (! isset($voucher->amount)) {
                $voucher->amount = $voucher->total_amount;
            }
        }

        return view('admin_panel.vochers.all_recepit_vochers', compact('receipts'));
    }

    public function print($id)
    {
        \Log::info('Print Voucher Requested. ID: '.$id);

        // 1. Try V2 VoucherMaster of type receipt by ID
        $voucherV2 = \App\Models\VoucherMaster::where('id', $id)
            ->where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
            ->first();

        // 2. If not found by VoucherMaster ID, check if $id is from legacy ReceiptsVoucher or by RVID reference
        if (! $voucherV2) {
            $legacyRec = ReceiptsVoucher::find($id);
            if ($legacyRec) {
                $voucherV2 = \App\Models\VoucherMaster::where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
                    ->where(function($q) use ($legacyRec) {
                        $q->where('remarks', 'like', "%(Ref: {$legacyRec->rvid})%")
                          ->orWhere('remarks', 'like', "%#{$legacyRec->rvid}%")
                          ->orWhere('voucher_no', $legacyRec->rvid);
                    })
                    ->first();
            }
        }

        if ($voucherV2) {
            \Log::info('Found V2 Voucher: '.$voucherV2->voucher_no);

            // Lazy load relationships to avoid eager loading weirdness
            $voucherV2->load(['details.account', 'party']);

            $debitSum = (float) $voucherV2->details->where('debit', '>', 0)->sum('debit');
            $voucherAmount = $debitSum > 0 ? $debitSum : (float) ($voucherV2->total_amount ?: $voucherV2->amount);

            // -- Adapter for V2 to V1 View --
            $voucher = (object) [
                'rvid' => $voucherV2->voucher_no,
                'receipt_date' => $voucherV2->date ? $voucherV2->date->format('Y-m-d') : now()->format('Y-m-d'),
                'total_amount' => $voucherAmount,
                'remarks' => $voucherV2->remarks,
                'type' => 'unknown', // Default
                'source' => $voucherV2->voucher_type ?? 'receipt',
            ];

            $rows = [];
            foreach ($voucherV2->details as $detail) {
                // Receipt Voucher: Only show DEBIT rows (Cash/Bank received into)
                // Skip Credit rows (Accounts Receivable / AR) — they are the accounting offset, not useful for print
                if ($voucherV2->voucher_type === 'receipt' && $detail->credit > 0) {
                    continue; // Skip Cr side (AR)
                }

                $accTitle  = $detail->account->title ?? '-';
                $accCode   = $detail->account->account_code ?? '-';
                $headName  = $detail->account->accountHead->name ?? '-';

                $rows[] = [
                    'narration'    => $detail->narration,
                    'reference'    => '-',
                    'account_head' => $headName,
                    'account_name' => $accTitle,
                    'account_code' => $accCode,
                    'amount'       => $detail->debit > 0 ? $detail->debit : $detail->credit,
                ];
            }

            // Party Logic
            $party = $voucherV2->party;
            $previousBalance = 0;

            if ($party) {
                if ($party instanceof \App\Models\Customer) {
                    $voucher->type = ($party->customer_type == 'Walking Customer') ? 'walkin' : 'customer';

                    $party->name = $party->customer_name;
                    $party->address = $party->address ?? '-';
                    $party->mobile = $party->mobile ?? '-';

                    // Find CustomerLedger entry associated with this voucher
                    $ledgerEntry = \App\Models\CustomerLedger::where('customer_id', $party->id)
                        ->where(function($q) use ($voucherV2) {
                            $q->where('description', 'like', "%{$voucherV2->voucher_no}%");
                            if (preg_match('/Ref:\s*([^)]+)/', $voucherV2->remarks, $matches)) {
                                $q->orWhere('description', 'like', "%{$matches[1]}%");
                            }
                        })
                        ->orderBy('id', 'desc')
                        ->first();

                    if ($ledgerEntry) {
                        $previousBalance = (float) $ledgerEntry->previous_balance;
                    } else {
                        $previousBalance = (float) (\App\Models\CustomerLedger::where('customer_id', $party->id)
                            ->where('created_at', '<', $voucherV2->created_at)
                            ->orderBy('id', 'desc')
                            ->value('closing_balance') ?? ($party->opening_balance ?? 0));
                    }

                } elseif ($party instanceof \App\Models\Vendor) {
                    $voucher->type = 'vendor';
                    $party->address = $party->address ?? '-';
                    $party->phone = $party->phone ?? '-';

                    $ledgerEntry = \App\Models\VendorLedger::where('vendor_id', $party->id)
                        ->where(function($q) use ($voucherV2) {
                            $q->where('description', 'like', "%{$voucherV2->voucher_no}%");
                            if (preg_match('/Ref:\s*([^)]+)/', $voucherV2->remarks, $matches)) {
                                $q->orWhere('description', 'like', "%{$matches[1]}%");
                            }
                        })
                        ->orderBy('id', 'desc')
                        ->first();

                    if ($ledgerEntry) {
                        $previousBalance = (float) $ledgerEntry->previous_balance;
                    } else {
                        $previousBalance = (float) (\App\Models\VendorLedger::where('vendor_id', $party->id)
                            ->where('created_at', '<', $voucherV2->created_at)
                            ->orderBy('id', 'desc')
                            ->value('closing_balance') ?? ($party->opening_balance ?? 0));
                    }

                } elseif ($party instanceof \App\Models\Account) {
                    $voucher->type = '1';
                    $party->name = $party->title;
                    $party->phone = $party->account_code;
                    $party->head_name = $party->accountHead->name ?? 'Account';

                    $previousBalance = (float) ($party->opening_balance ?? 0);
                }
            } else {
                $previousBalance = 0;
            }

            $voucherSource = $voucher->source ?? ($voucherV2->voucher_type ?? '');
            $voucherTitle = ($voucherSource === 'payment_out' || $voucherSource === 'payment' || isset($voucher->pvid) || str_contains($voucher->rvid ?? '', 'PV-')) ? 'PAYMENT VOUCHER' : (($voucherSource === 'expense' || isset($voucher->evid) || str_contains($voucher->rvid ?? '', 'EV-')) ? 'EXPENSE VOUCHER' : 'RECEIPT VOUCHER');
            return view('admin_panel.vochers.print', compact('voucher', 'rows', 'party', 'previousBalance', 'voucherTitle'));
        }

        // 2. Fallback to V1 Legacy (Original Code)
        $voucher = ReceiptsVoucher::findOrFail($id);

        // Decode JSON arrays
        $narrations = json_decode($voucher->narration_id, true) ?? [];
        $references = json_decode($voucher->reference_no, true) ?? [];
        $accountHeads = json_decode($voucher->row_account_head, true) ?? [];
        $accounts = json_decode($voucher->row_account_id, true) ?? [];
        $amounts = json_decode($voucher->amount, true) ?? [];

        // Rows build
        $rows = [];
        foreach ($narrations as $index => $narrId) {
            $narration = DB::table('narrations')->where('id', $narrId)->value('narration');
            $ref = $references[$index] ?? null;
            $accountHead = DB::table('account_heads')->where('id', $accountHeads[$index] ?? null)->value('name');
            $account = DB::table('accounts')->where('id', $accounts[$index] ?? null)->first();
            $amount = (float) ($amounts[$index] ?? 0);

            $rows[] = [
                'narration' => $narration,
                'reference' => $ref,
                'account_head' => $accountHead,
                'account_name' => $account->title ?? null,
                'account_code' => $account->account_code ?? null,
                'amount' => $amount,
            ];
        }

        // 🧩 Party setup — dynamic based on type
        $party = null;
        $previousBalance = 0;

        // ✅ If type is numeric → means from Account Head
        if (is_numeric($voucher->type)) {
            $accountHead = DB::table('account_heads')->where('id', $voucher->type)->first();
            $account = DB::table('accounts')->where('id', $voucher->party_id)->first();

            if ($account) {
                $party = (object) [
                    'name' => $account->title ?? '—',
                    'address' => '—',
                    'phone' => $account->account_code ?? '—',
                    'head_name' => $accountHead->name ?? '—',
                ];
            }

            // ✅ If vendor
        } elseif ($voucher->type === 'vendor') {
            $party = DB::table('vendors')->where('id', $voucher->party_id)->first();
            $previousBalance = DB::table('vendor_ledgers')
                ->where('vendor_id', $voucher->party_id)
                ->orderByDesc('id')
                ->value('closing_balance') ?? 0;

            // ✅ If customer
        } elseif ($voucher->type === 'customer') {
            $party = DB::table('customers')->where('id', $voucher->party_id)->first();
            $previousBalance = DB::table('customer_ledgers')
                ->where('customer_id', $voucher->party_id)
                ->orderByDesc('id')
                ->value('closing_balance') ?? 0;

            // ✅ If walkin
        } elseif ($voucher->type === 'walkin') {
            $party = DB::table('customers')
                ->where('id', $voucher->party_id)
                ->where('customer_type', 'Walking Customer')
                ->first();
        }

        $voucherSource = $voucher->source ?? '';
        $voucherTitle = ($voucherSource === 'payment_out' || $voucherSource === 'payment' || isset($voucher->pvid) || str_contains($voucher->rvid ?? '', 'PV-')) ? 'PAYMENT VOUCHER' : (($voucherSource === 'expense' || isset($voucher->evid) || str_contains($voucher->rvid ?? '', 'EV-')) ? 'EXPENSE VOUCHER' : 'RECEIPT VOUCHER');
        return view('admin_panel.vochers.print', compact('voucher', 'rows', 'party', 'previousBalance', 'voucherTitle'));
    }

    public function getAccountsByHead($headId)
    {
        $accounts = Account::where('head_id', $headId)->where('status', 1)->get();

        // echo "<pre>";
        // print_r($accounts);
        // echo "</pre>";
        // dd();
        return response()->json($accounts);
    }

    public function getOpeningBalance($type, $id)
    {
        if ($type === 'customer' || $type === 'walkin') {
            $customer = Customer::find($id);

            // echo "<pre>";
            // print_r($customer);
            // echo "<pre>";
            // dd();
            return response()->json([
                'opening_balance' => $customer->opening_balance ?? 0,
            ]);
        }

        // Account case
        $account = AccountHead::find($id);

        return response()->json([
            'opening_balance' => $account->opening_balance ?? 0,
        ]);
    }

    public function recepit_vochers()
    {
        $narrations = \App\Models\Narration::where('expense_head', 'Receipts Voucher')
            ->pluck('narration', 'id');
        $AccountHeads = AccountHead::whereIn('name', ['Cash', 'bank', 'cash', 'Bank'])->get();

        // echo "<pre>";
        // print_r($AccountHeads) ;
        // echo "<pre>";
        // dd();

        // Last RVID nikalna
        $lastVoucher = \App\Models\ReceiptsVoucher::latest('id')->first();

        // Next ID generate karna
        $nextId = $lastVoucher ? $lastVoucher->id + 1 : 1;
        $nextRvid = 'RVID-'.str_pad($nextId, 3, '0', STR_PAD_LEFT);

        return view('admin_panel.vochers.reciepts_vouchers', compact('narrations', 'AccountHeads', 'nextRvid'));
    }

    public function store_rec_vochers(Request $request)
    {
        DB::beginTransaction();
        try {
            $rvid = $request->rvid ?: \App\Models\ReceiptsVoucher::generateRVID(auth()->id());
            $narrationIds = [];

            if ($request->narration_id && is_array($request->narration_id)) {
                foreach ($request->narration_id as $index => $narrId) {
                    $manualText = $request->narration_text[$index] ?? null;
                    $manualType = $request->narration_type_text[$index] ?? 'Manual';

                    if (empty($narrId) && ! empty($manualText)) {
                        // Auto expense_head set based on voucher type
                        $expenseHead = 'Receipts Voucher';
                        if (stripos($manualType, 'Receipt') !== false || $request->voucher_type == 'receipt') {
                            $expenseHead = 'Receipts Voucher';
                        }

                        $new = \App\Models\Narration::create([
                            'expense_head' => $expenseHead,
                            'narration' => $manualText,
                        ]);

                        $narrationIds[] = (string) $new->id; // store as string → ["7"]
                    } else {
                        $narrationIds[] = (string) $narrId; // force string format
                    }
                }
            }

            $voucherData = [
                'rvid' => $rvid,
                'receipt_date' => $request->receipt_date,
                'entry_date' => $request->entry_date,
                'type' => $request->vendor_type,
                'party_id' => $request->vendor_id,
                'tel' => $request->tel,
                'remarks' => $request->remarks,

                'narration_id' => json_encode($narrationIds),
                'reference_no' => json_encode($request->reference_no),
                'row_account_head' => json_encode($request->row_account_head),
                'row_account_id' => json_encode($request->row_account_id),
                'discount_value' => json_encode($request->discount_value),
                // 'kg'               => json_encode($request->kg),
                'rate' => json_encode($request->rate),
                'amount' => json_encode($request->amount),
                'total_amount' => $request->total_amount,
                'processed' => true,
            ];

            $rec = ReceiptsVoucher::create($voucherData);
            // ✅ V2 VOUCHER INTEGRATION (Primary Logic Now)
            try {
                \Log::info('V2 Integration Start. Type: '.$request->vendor_type.', ID: '.$request->vendor_id);

                $vType = strtolower($request->vendor_type);
                $partyType = null;
                $creditAccountId = null;
                $balanceService = app(\App\Services\BalanceService::class);

                if ($vType == 'customer' || $vType == 'walkin') {
                    $partyType = \App\Models\Customer::class;
                    $creditAccountId = $balanceService->getAccountsReceivableId();
                } elseif ($vType == 'vendor') {
                    $partyType = \App\Models\Vendor::class;
                    $creditAccountId = $balanceService->getAccountsPayableId();
                } else {
                    $partyType = \App\Models\Account::class;
                    $creditAccountId = $request->vendor_id;
                }

                if ($creditAccountId) {
                    $v2Lines = [];
                    // DEBIT SIDE (Cash/Bank) - From Row Inputs
                    if ($request->row_account_id && $request->amount) {
                        foreach ($request->row_account_id as $idx => $accId) {
                            $amt = (float) ($request->amount[$idx] ?? 0);
                            if ($amt > 0) {
                                $v2Lines[] = [
                                    'account_id' => $accId,
                                    'debit' => $amt,
                                    'credit' => 0,
                                    'narration' => $request->narration_text[$idx] ?? 'Receipt',
                                ];
                            }
                        }
                    }

                    // ✅ Check if specific Sale Invoice(s) were selected (multi-invoice support)
                    $selectedInvoiceIds = $request->input('selected_invoice_ids', []);
                    $invoiceAllocations = $request->input('invoice_allocations', []);
                    if (empty($selectedInvoiceIds) && $request->filled('selected_invoice_id')) {
                        $singleInv = $request->input('selected_invoice_id');
                        $selectedInvoiceIds = [$singleInv];
                        $invoiceAllocations[$singleInv] = (float) $request->total_amount;
                    }

                    $invoiceNumbers = [];
                    if (!empty($selectedInvoiceIds)) {
                        foreach ($selectedInvoiceIds as $invId) {
                            $saleItem = \App\Models\Sale::find($invId);
                            if ($saleItem) {
                                $invoiceNumbers[] = $saleItem->invoice_no ?: ('INV-' . str_pad($saleItem->id, 4, '0', STR_PAD_LEFT));
                            }
                        }
                    }

                    if (!empty($invoiceNumbers)) {
                        $invListStr = implode(', ', $invoiceNumbers);
                        $receiptNarration = "Receipt against Invoices: {$invListStr} (Ref: {$rvid})";
                        if (!empty($request->remarks)) {
                            $receiptNarration = $request->remarks . " - " . $receiptNarration;
                        }
                    } else {
                        $receiptNarration = !empty($request->remarks) ? $request->remarks . " (Ref: {$rvid})" : "Receipt Voucher (Ref: {$rvid})";
                    }

                    // CREDIT SIDE (Customer/AR) - Total Amount
                    $totalAmt = (float) $request->total_amount;
                    if ($totalAmt > 0) {
                        $v2Lines[] = [
                            'account_id' => $creditAccountId,
                            'debit' => 0,
                            'credit' => $totalAmt,
                            'narration' => $receiptNarration,
                        ];
                    }

                    $v2Master = null;
                    if (! empty($v2Lines)) {
                        $v2Master = app(\App\Services\VoucherService::class)->createVoucher([
                            'voucher_type' => 'receipt',
                            'date' => $request->receipt_date,
                            'status' => 'posted',
                            'party_type' => $partyType,
                            'party_id' => $request->vendor_id,
                            'remarks' => $receiptNarration,
                        ], $v2Lines, auth()->id());

                        \Log::info('V2 Voucher Created Successfully.');

                        // ✅ Also update CustomerLedger for correct balance display on form
                        if (($vType == 'customer' || $vType == 'walkin') && $totalAmt > 0) {
                            $latestLedger = CustomerLedger::where('customer_id', $request->vendor_id)->latest()->first();
                            $prevBal = $latestLedger ? $latestLedger->closing_balance : (
                                \App\Models\Customer::find($request->vendor_id)->opening_balance ?? 0
                            );
                            $ledgerDesc = !empty($invoiceNumbers) 
                                ? "Receipt Voucher {$rvid} (Invoices: " . implode(', ', $invoiceNumbers) . ")" 
                                : "Receipt Voucher {$rvid}";

                            CustomerLedger::create([
                                'customer_id'      => $request->vendor_id,
                                'admin_or_user_id' => auth()->id(),
                                'previous_balance' => $prevBal,
                                'opening_balance'  => 0,
                                'closing_balance'  => $prevBal - $totalAmt, // Payment received → balance reduces
                                'description'      => $ledgerDesc,
                            ]);
                        }

                        // ✅ Update specific Sale Invoice(s) if selected
                        if (!empty($selectedInvoiceIds)) {
                            $remainingToDistribute = $totalAmt;
                            foreach ($selectedInvoiceIds as $invId) {
                                $saleModel = \App\Models\Sale::find($invId);
                                if ($saleModel) {
                                    if (isset($invoiceAllocations[$invId]) && (float) $invoiceAllocations[$invId] > 0) {
                                        $allocAmt = (float) $invoiceAllocations[$invId];
                                    } else {
                                        $grandTotal = (float) ($saleModel->grand_total ?? 0);
                                        $cashPaid = (float) ($saleModel->cash ?? 0);
                                        $invDue = max(0, $grandTotal - $cashPaid);
                                        if (count($selectedInvoiceIds) === 1) {
                                            $allocAmt = $remainingToDistribute;
                                        } else {
                                            $allocAmt = min($remainingToDistribute, $invDue > 0 ? $invDue : $remainingToDistribute);
                                        }
                                        $remainingToDistribute = max(0, $remainingToDistribute - $allocAmt);
                                    }
                                    if ($allocAmt > 0) {
                                        $saleModel->cash = (float) ($saleModel->cash ?? 0) + $allocAmt;
                                        $saleModel->save();
                                        \Log::info("Sale Invoice ID {$saleModel->id} updated with payment of {$allocAmt}. New cash: {$saleModel->cash}");
                                    }
                                }
                            }
                        }

                    } else {
                        \Log::warning('V2 Lines Empty. Total Amt: '.$totalAmt);
                    }
                } else {
                    \Log::warning("Credit Account ID missing for type: $vType");
                }
            } catch (\Exception $e) {
                \Log::error('V2 Sync Error: '.$e->getMessage());
                // Silently fail or return error message if preferred, but usually we log.
            }

            DB::commit();

            $targetPrintId = isset($v2Master) && $v2Master ? $v2Master->id : $rec->id;

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Receipt Voucher saved successfully!',
                    'voucher_id' => $targetPrintId,
                    'print_url' => route('print', $targetPrintId),
                    'all_vouchers_url' => route('all_recepit_vochers'),
                ]);
            }

            return redirect()->route('print', $targetPrintId)->with('success', 'Receipt Voucher saved successfully!');
        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function Payment_vochers()
    {
        $narrations = \App\Models\Narration::where('expense_head', 'Payment voucher')
            ->pluck('narration', 'id');
        $AccountHeads = AccountHead::whereIn('name', ['Cash', 'bank', 'cash', 'Bank'])->get();
        // echo"<pre>";
        // print_r($AccountHeads);
        // echo"</pre>";
        // dd();

        // Last RVID nikalna
        $lastVoucher = \App\Models\PaymentVoucher::latest('id')->first();

        // Next ID generate karna
        $nextId = $lastVoucher ? $lastVoucher->id + 1 : 1;
        $nextPVID = 'PVID-'.str_pad($nextId, 3, '0', STR_PAD_LEFT);

        return view('admin_panel.vochers.payment_vochers.payment_vouchers', compact('narrations', 'AccountHeads', 'nextPVID'));
    }

    public function store_Pay_vochers(Request $request)
    {
        DB::beginTransaction();
        try {
            $pvid = PaymentVoucher::generateInvoiceNo();
            $narrationIds = [];

            // Narration handling (assuming multiple narrations from table)
            if ($request->narration_id) {
                foreach ($request->narration_id as $index => $narrId) {
                    $manualText = $request->narration_text[$index] ?? null;
                    if (empty($narrId) && ! empty($manualText)) {
                        $new = \App\Models\Narration::create([
                            'expense_head' => 'Payment voucher',
                            'narration' => $manualText,
                        ]);
                        $narrationIds[] = (string) $new->id;
                    } else {
                        $narrationIds[] = (string) $narrId;
                    }
                }
            }

            // In this new design:
            // Header = Source (Account) -> row_account_id (Single)
            // Table = Destination (Party) -> vendor_type[], vendor_id[] (Multiple)

            $voucherData = [
                'pvid' => $pvid,
                'receipt_date' => $request->receipt_date,
                'entry_date' => $request->entry_date,

                // Store Header Source as single values
                'row_account_head' => $request->header_account_head,
                'row_account_id' => $request->header_account_id,
                'remarks' => $request->remarks,

                // Store Table Destinations as JSON
                'type' => json_encode($request->vendor_type),
                'party_id' => json_encode($request->vendor_id),
                'narration_id' => json_encode($narrationIds),
                'reference_no' => json_encode($request->reference_no),
                'discount_value' => json_encode($request->discount_value),
                'rate' => json_encode($request->rate),
                'amount' => json_encode($request->amount),
                'total_amount' => $request->total_amount,
            ];

            $payment = PaymentVoucher::create($voucherData);

            $totalAmount = (float) $request->total_amount;

            // ✅ V2 VOUCHER INTEGRATION (Primary Logic for printing and GL)
            try {
                \Log::info('V2 Payment Integration Start. Header Account: '.$request->header_account_id);

                $balanceService = app(\App\Services\BalanceService::class);
                $firstRow = null;
                if ($request->vendor_id && count($request->vendor_id) > 0) {
                    $firstRow = [
                        'type' => $request->vendor_type[0] ?? null,
                        'id'   => $request->vendor_id[0] ?? null,
                    ];
                }

                $partyType = null;
                if ($firstRow) {
                    $fType = strtolower($firstRow['type']);
                    if ($fType == 'customer' || $fType == 'walkin') {
                        $partyType = \App\Models\Customer::class;
                    } elseif ($fType == 'vendor') {
                        $partyType = \App\Models\Vendor::class;
                    } else {
                        $partyType = \App\Models\Account::class;
                    }
                }

                $v2Lines = [];
                // 1. DEBIT SIDE (AP / AR / Accounts) - Table Destinations
                if ($request->vendor_id && $request->amount) {
                    $selectedPurchaseIds = $request->input('selected_purchase_ids', []);
                    $billAllocations = $request->input('bill_allocations', []);
                    if (empty($selectedPurchaseIds) && $request->filled('selected_purchase_id')) {
                        $singlePurch = is_array($request->selected_purchase_id) ? reset($request->selected_purchase_id) : $request->selected_purchase_id;
                        if (!empty($singlePurch)) {
                            $selectedPurchaseIds = [$singlePurch];
                            $billAllocations[$singlePurch] = (float) $request->total_amount;
                        }
                    }

                    $billNumbers = [];
                    if (!empty($selectedPurchaseIds)) {
                        foreach ($selectedPurchaseIds as $pId) {
                            $purchObj = \App\Models\Purchase::find($pId);
                            if ($purchObj) {
                                $billNumbers[] = $purchObj->invoice_no ?: ($purchObj->vendor_bill_no ?: ('PINV-' . str_pad($purchObj->id, 4, '0', STR_PAD_LEFT)));
                            } else {
                                $saleObj = \App\Models\Sale::find($pId);
                                if ($saleObj) {
                                    $billNumbers[] = $saleObj->invoice_no ?: ('INV-' . str_pad($saleObj->id, 4, '0', STR_PAD_LEFT));
                                }
                            }
                        }
                    }

                    foreach ($request->vendor_id as $idx => $partyId) {
                        $type = $request->vendor_type[$idx] ?? null;
                        $amt = (float) ($request->amount[$idx] ?? 0);
                        if ($amt <= 0) {
                            continue;
                        }

                        $controlAccountId = null;
                        if ($type == 'vendor') {
                            $controlAccountId = $balanceService->getAccountsPayableId();
                        } elseif ($type == 'customer' || $type == 'walkin') {
                            $controlAccountId = $balanceService->getAccountsReceivableId();
                        } else {
                            $controlAccountId = $partyId;
                        }

                        $manualNarration = $request->narration_text[$idx] ?? null;
                        if (!empty($billNumbers)) {
                            $bStr = implode(', ', $billNumbers);
                            $rowNarration = "Payment against Bills/Invoices: {$bStr} (Ref: {$pvid})";
                            if (!empty($manualNarration)) {
                                $rowNarration = $manualNarration . " - " . $rowNarration;
                            } elseif (!empty($request->remarks)) {
                                $rowNarration = $request->remarks . " - " . $rowNarration;
                            }
                        } else {
                            $rowNarration = !empty($manualNarration) ? $manualNarration . " (Ref: {$pvid})" : (!empty($request->remarks) ? $request->remarks . " (Ref: {$pvid})" : "Payment Voucher (Ref: {$pvid})");
                        }

                        if ($controlAccountId) {
                            $v2Lines[] = [
                                'account_id' => $controlAccountId,
                                'debit' => $amt,
                                'credit' => 0,
                                'narration' => $rowNarration,
                            ];
                        }
                    }
                }

                // 2. CREDIT SIDE (Cash/Bank) - Header Source
                if ($totalAmount > 0 && $request->header_account_id) {
                    $v2Lines[] = [
                        'account_id' => $request->header_account_id,
                        'debit' => 0,
                        'credit' => $totalAmount,
                        'narration' => $request->remarks ?: "Payment from Cash/Bank (Ref: {$pvid})",
                    ];
                }

                if (! empty($v2Lines)) {
                    app(\App\Services\VoucherService::class)->createVoucher([
                        'voucher_type' => 'payment',
                        'date' => $request->receipt_date,
                        'status' => 'posted',
                        'party_type' => $partyType,
                        'party_id' => $firstRow ? $firstRow['id'] : null,
                        'remarks' => $request->remarks ? $request->remarks." (Ref: $pvid)" : "Payment Voucher (Ref: $pvid)",
                    ], $v2Lines, auth()->id());

                    \Log::info('V2 Payment Voucher Created Successfully.');
                }
            } catch (\Exception $e) {
                \Log::error('V2 Payment Sync Error: '.$e->getMessage());
            }

            /**
             * STEP 2: Legacy Table Destinations (Parties) - Update polymorphic ledger balances (Closing balances)
             */
            if ($request->vendor_id && $request->amount) {
                $selectedPurchaseIds = $request->input('selected_purchase_ids', []);
                $billAllocations = $request->input('bill_allocations', []);
                if (empty($selectedPurchaseIds) && $request->filled('selected_purchase_id')) {
                    $singlePurch = is_array($request->selected_purchase_id) ? reset($request->selected_purchase_id) : $request->selected_purchase_id;
                    if (!empty($singlePurch)) {
                        $selectedPurchaseIds = [$singlePurch];
                        $billAllocations[$singlePurch] = (float) $request->total_amount;
                    }
                }

                foreach ($request->vendor_id as $index => $partyId) {
                    $type = $request->vendor_type[$index] ?? null;
                    $rowAmount = isset($request->amount[$index]) ? (float) $request->amount[$index] : 0;

                    if ($rowAmount <= 0) {
                        continue;
                    }

                    if ($type === 'vendor') {
                        if (!empty($selectedPurchaseIds)) {
                            $remainingToDistribute = $rowAmount;
                            foreach ($selectedPurchaseIds as $pId) {
                                $purchase = \App\Models\Purchase::find($pId);
                                if ($purchase) {
                                    if (isset($billAllocations[$pId]) && (float) $billAllocations[$pId] > 0) {
                                        $allocAmt = (float) $billAllocations[$pId];
                                    } else {
                                        $purchDue = (float) ($purchase->due_amount ?? 0);
                                        if ($purchDue <= 0) {
                                            $purchDue = max(0, (float) ($purchase->net_amount ?? 0) - (float) ($purchase->paid_amount ?? 0));
                                        }
                                        if (count($selectedPurchaseIds) === 1) {
                                            $allocAmt = $remainingToDistribute;
                                        } else {
                                            $allocAmt = min($remainingToDistribute, $purchDue > 0 ? $purchDue : $remainingToDistribute);
                                        }
                                        $remainingToDistribute = max(0, $remainingToDistribute - $allocAmt);
                                    }
                                    if ($allocAmt > 0) {
                                        $purchase->paid_amount = (float) ($purchase->paid_amount ?? 0) + $allocAmt;
                                        $purchase->due_amount = max(0, (float) $purchase->net_amount - (float) $purchase->paid_amount);
                                        $purchase->save();
                                        \Log::info("Purchase Bill ID {$purchase->id} updated with payment of {$allocAmt}. New paid: {$purchase->paid_amount}, Due: {$purchase->due_amount}");
                                    }
                                }
                            }
                        }

                        $ledger = VendorLedger::where('vendor_id', $partyId)->latest()->first();
                        $bal = $ledger ? $ledger->closing_balance : (\App\Models\Vendor::find($partyId)->opening_balance ?? 0);
                        VendorLedger::create([
                            'vendor_id'         => $partyId,
                            'admin_or_user_id'  => auth()->id(),
                            'opening_balance'   => 0,
                            'previous_balance'  => $bal,
                            'closing_balance'   => $bal - $rowAmount, // ✅ MINUS: payment reduces vendor balance
                        ]);

                    } elseif ($type === 'customer' || $type === 'walkin') {
                        if (!empty($selectedPurchaseIds)) {
                            $remainingToDistribute = $rowAmount;
                            foreach ($selectedPurchaseIds as $sId) {
                                $sale = \App\Models\Sale::find($sId);
                                if ($sale) {
                                    if (isset($billAllocations[$sId]) && (float) $billAllocations[$sId] > 0) {
                                        $allocAmt = (float) $billAllocations[$sId];
                                    } else {
                                        $grandTotal = (float) ($sale->grand_total ?? 0);
                                        $cashPaid = (float) ($sale->cash ?? 0);
                                        $invDue = max(0, $grandTotal - $cashPaid);
                                        if (count($selectedPurchaseIds) === 1) {
                                            $allocAmt = $remainingToDistribute;
                                        } else {
                                            $allocAmt = min($remainingToDistribute, $invDue > 0 ? $invDue : $remainingToDistribute);
                                        }
                                        $remainingToDistribute = max(0, $remainingToDistribute - $allocAmt);
                                    }
                                    if ($allocAmt > 0) {
                                        $sale->cash = (float) ($sale->cash ?? 0) + $allocAmt;
                                        $sale->save();
                                        \Log::info("Sale ID {$sale->id} updated with payment of {$allocAmt}. New cash: {$sale->cash}");
                                    }
                                }
                            }
                        }

                        $ledger = CustomerLedger::where('customer_id', $partyId)->latest()->first();
                        $bal = $ledger ? $ledger->closing_balance : 0;
                        CustomerLedger::create([
                            'customer_id'      => $partyId,
                            'admin_or_user_id' => auth()->id(),
                            'previous_balance' => $bal,
                            'opening_balance'  => 0,
                            'closing_balance'  => $bal + $rowAmount, // ✅ PLUS: paying customer increases customer balance
                        ]);
                    } elseif ($type) {
                        // Account ID in table
                        $acc = Account::find($partyId);
                        if ($acc) {
                            $acc->current_balance = $acc->current_balance + $rowAmount;
                            $acc->save();
                        }
                    }
                }
            }

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Payment Voucher saved successfully!',
                    'voucher_id' => $payment->id,
                    'print_url' => route('Paymentprint', $payment->id),
                    'all_vouchers_url' => route('all_Payment_vochers'),
                ]);
            }

            return redirect()->route('all_Payment_vochers')->with('success', 'Payment Voucher saved successfully!');
        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function all_Payment_vochers()
    {
        // V2: Fetch Payment Vouchers only
        $receipts = \App\Models\VoucherMaster::where('voucher_type', \App\Models\VoucherMaster::TYPE_PAYMENT)
            ->with('party') // Eager load the polymorphic party
            ->orderBy('id', 'DESC')
            ->get();

        // Batch map Auto-Payment purchase invoice numbers -> Purchase IDs (zero N+1)
        $autoPurchInvNos = [];
        foreach ($receipts as $v) {
            if (preg_match('/Auto-Payment\s+for\s+Purchase\s+#([A-Za-z0-9_-]+)/i', (string) ($v->remarks ?? ''), $m)) {
                $autoPurchInvNos[] = $m[1];
            }
        }
        $purchaseIdByInvNo = !empty($autoPurchInvNos)
            ? DB::table('purchases')->whereNull('deleted_at')->whereIn('invoice_no', array_unique($autoPurchInvNos))->pluck('id', 'invoice_no')->all()
            : [];

        $user = auth()->user();
        $isSuper = $user ? ($user->hasRole('Super Admin') || $user->hasRole('superAdmin') || $user->hasRole('admin')) : false;
        $canEditPurchase = $user ? ($isSuper || $user->can('purchases.edit')) : false;

        foreach ($receipts as $voucher) {
            $typeLabel = '-';
            $partyName = '-';

            if ($voucher->party) {
                // Determine Label from Class Name
                $class = get_class($voucher->party);
                if (str_contains($class, 'Customer')) {
                    $typeLabel = 'Customer';
                    $partyName = $voucher->party->customer_name ?? $voucher->party->name ?? '-';
                } elseif (str_contains($class, 'Vendor')) {
                    $typeLabel = 'Vendor';
                    $partyName = $voucher->party->name ?? '-';
                } elseif (str_contains($class, 'Account')) {
                    $typeLabel = 'Account';
                    $partyName = $voucher->party->title ?? '-';
                } else {
                    $typeLabel = class_basename($class);
                    $partyName = $voucher->party->name ?? '-';
                }
            }

            // Attach for View
            $voucher->type_label = $typeLabel;
            $voucher->party_name = $partyName;

            // Map fields for View compatibility
            $voucher->pvid = $voucher->voucher_no;
            $voucher->receipt_date = $voucher->date ? $voucher->date->format('Y-m-d') : '-';
            $voucher->entry_date = $voucher->created_at ? $voucher->created_at->format('Y-m-d') : '-';

            if ($this->isEditableMakePaymentVoucher($voucher)) {
                $voucher->can_edit = true;
                $voucher->edit_url = route('vouchers.make_payment.edit', $voucher->id);
                $voucher->edit_title = 'Edit Make Payment';
                $voucher->edit_is_linked_doc = false;
            } elseif ($canEditPurchase && preg_match('/Auto-Payment\s+for\s+Purchase\s+#([A-Za-z0-9_-]+)/i', (string) ($voucher->remarks ?? ''), $m) && !empty($purchaseIdByInvNo[$m[1]])) {
                $voucher->can_edit = true;
                $voucher->edit_url = route('purchase.edit', $purchaseIdByInvNo[$m[1]]);
                $voucher->edit_title = 'Edit Purchase #' . $m[1];
                $voucher->edit_is_linked_doc = true;
            } else {
                $voucher->can_edit = false;
                $voucher->edit_url = null;
                $voucher->edit_title = '';
                $voucher->edit_is_linked_doc = false;
            }

            // Fix for view expecting 'amount' field
            if (! isset($voucher->amount)) {
                $voucher->amount = $voucher->total_amount;
            }
        }

        return view('admin_panel.vochers.payment_vochers.all_payment_vochers', compact('receipts'));
    }

    public function Paymentprint($id)
    {
        // 1. Try V2 VoucherMaster First
        $voucherV2 = \App\Models\VoucherMaster::find($id);

        if ($voucherV2) {
            // Lazy load relationships
            $voucherV2->load(['details.account', 'party']);

            // -- Adapter for V2 to V1 View --
            $voucher = (object) [
                'pvid' => $voucherV2->voucher_no,
                'receipt_date' => $voucherV2->date->format('Y-m-d'),
                'total_amount' => $voucherV2->amount,
                'remarks' => $voucherV2->remarks,
                'type' => 'unknown', // Default
            ];

            if (! isset($voucher->total_amount)) {
                $voucher->total_amount = $voucherV2->total_amount;
            }

            $rows = [];
            foreach ($voucherV2->details as $detail) {
                // Payment Voucher: Only show CREDIT rows (which account money left from - Cash/Bank)
                // Skip Debit rows (AP/Payable offset) — not useful for print
                if ($voucherV2->voucher_type === 'payment' && $detail->debit > 0) {
                    continue; // Skip Dr side (AP)
                }

                $headName = $detail->account->accountHead->name ?? '-';
                $accName  = $detail->account->title ?? '-';
                $accCode  = $detail->account->account_code ?? '-';

                $rows[] = [
                    'narration'    => $detail->narration,
                    'reference'    => '-',
                    'account_head' => $headName,
                    'account_name' => $accName,
                    'account_code' => $accCode,
                    'amount'       => $detail->credit > 0 ? $detail->credit : $detail->debit,
                ];
            }

            // Party Logic
            $party = $voucherV2->party;
            $previousBalance = 0;

            if ($party) {
                if ($party instanceof \App\Models\Customer) {
                    $voucher->type = ($party->customer_type == 'Walking Customer') ? 'walkin' : 'customer';

                    $party->name = $party->customer_name;
                    $party->address = $party->address ?? '-';
                    $party->mobile = $party->mobile ?? '-'; // View uses mobile/phone? View uses mobile for customer

                    $previousBalance = \App\Models\CustomerLedger::where('customer_id', $party->id)
                        ->where('created_at', '<', $voucherV2->created_at)
                        ->orderBy('id', 'desc')
                        ->value('closing_balance') ?? ($party->opening_balance ?? 0);

                } elseif ($party instanceof \App\Models\Vendor) {
                    $voucher->type = 'vendor';
                    $party->address = $party->address ?? '-';
                    $party->phone = $party->phone ?? '-'; // View uses phone

                    $previousBalance = \App\Models\VendorLedger::where('vendor_id', $party->id)
                        ->where('created_at', '<', $voucherV2->created_at)
                        ->orderBy('id', 'desc')
                        ->value('closing_balance') ?? ($party->opening_balance ?? 0);

                } elseif ($party instanceof \App\Models\Account) {
                    $voucher->type = '1'; // Numeric triggers Account Block
                    $party->name = $party->title;
                    $party->phone = $party->account_code; // View uses phone
                    $party->head_name = $party->accountHead->name ?? 'Account';

                    $previousBalance = $party->opening_balance;
                }
            }

            return view('admin_panel.vochers.payment_vochers.print', compact('voucher', 'rows', 'party', 'previousBalance'));
        }

        $voucher = \App\Models\PaymentVoucher::findOrFail($id);

        // Decode JSON arrays
        $narrations = json_decode($voucher->narration_id, true) ?? [];
        $references = json_decode($voucher->reference_no, true) ?? [];
        $accountHeads = json_decode($voucher->row_account_head, true) ?? [];
        $accounts = json_decode($voucher->row_account_id, true) ?? [];
        $amounts = json_decode($voucher->amount, true) ?? [];

        // 🧾 Build detailed rows
        $rows = [];
        foreach ($narrations as $index => $narrId) {
            $narration = DB::table('narrations')->where('id', $narrId)->value('narration');
            $ref = $references[$index] ?? null;
            $accountHead = DB::table('account_heads')->where('id', $accountHeads[$index] ?? null)->value('name');
            $account = DB::table('accounts')->where('id', $accounts[$index] ?? null)->first();
            $amount = (float) ($amounts[$index] ?? 0);

            $rows[] = [
                'narration' => $narration,
                'reference' => $ref,
                'account_head' => $accountHead,
                'account_name' => $account->title ?? null,
                'account_code' => $account->account_code ?? null,
                'amount' => $amount,
            ];
        }

        // 🧩 Party setup — dynamic based on type
        $party = null;
        $previousBalance = 0;

        // ✅ Account Head type (numeric)
        if (is_numeric($voucher->type)) {
            $accountHead = DB::table('account_heads')->where('id', $voucher->type)->first();
            $account = DB::table('accounts')->where('id', $voucher->party_id)->first();

            if ($account) {
                $party = (object) [
                    'name' => $account->title ?? '—',
                    'address' => '—',
                    'phone' => $account->account_code ?? '—',
                    'head_name' => $accountHead->name ?? '—',
                ];
            }

            $previousBalance = $account->opening_balance ?? 0;

            // ✅ Vendor
        } elseif ($voucher->type === 'vendor') {
            $party = DB::table('vendors')->where('id', $voucher->party_id)->first();
            $previousBalance = DB::table('vendor_ledgers')
                ->where('vendor_id', $voucher->party_id)
                ->orderByDesc('id')
                ->value('closing_balance') ?? 0;

            // ✅ Customer
        } elseif ($voucher->type === 'customer') {
            $party = DB::table('customers')->where('id', $voucher->party_id)->first();
            $previousBalance = DB::table('customer_ledgers')
                ->where('customer_id', $voucher->party_id)
                ->orderByDesc('id')
                ->value('closing_balance') ?? 0;

            // ✅ Walking customer
        } elseif ($voucher->type === 'walkin') {
            $party = DB::table('customers')
                ->where('id', $voucher->party_id)
                ->where('customer_type', 'Walking Customer')
                ->first();
        }

        return view('admin_panel.vochers.payment_vochers.print', compact('voucher', 'rows', 'party', 'previousBalance'));
    }

    public function partyList(Request $request)
    {
        $type = $request->type ?? 'customer';
        $search = $request->search ?? $request->q ?? '';
        $data = [];

        try {
            $balanceService = app(\App\Services\BalanceService::class);

            if ($type == 'vendor') {
                $query = \Illuminate\Support\Facades\DB::table('vendors')
                    ->select('id', 'name', 'phone as mobile', 'address', 'opening_balance');

                if ($search) {
                    $query->where(function($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                          ->orWhere('phone', 'like', "%{$search}%");
                    });
                }

                $vendors = $query->orderBy('name')->get();
                foreach ($vendors as $vendor) {
                    $vendor->closing_balance = $balanceService->getVendorBalance($vendor->id);
                    $bal = number_format(abs($vendor->closing_balance), 0);
                    $lbl = $vendor->closing_balance >= 0 ? 'Cr' : 'Dr';
                    $vendor->customer_name = $vendor->name;
                    $vendor->text = $vendor->name . " (Bal: {$bal} {$lbl})";
                    $data[] = $vendor;
                }
            } elseif ($type == 'customer' || $type == 'walkin') {
                $query = \App\Models\Customer::query();

                if ($type == 'walkin') {
                    $query->where('customer_type', 'Walking Customer');
                }

                if ($search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('customer_name', 'like', "%{$search}%")
                          ->orWhere('customer_id',   'like', "%{$search}%")
                          ->orWhere('mobile',        'like', "%{$search}%");
                    });
                }

                $customers = $query->orderBy('customer_name')
                    ->get(['id', 'customer_id', 'customer_name', 'mobile', 'address', 'status', 'opening_balance']);

                foreach ($customers as $customer) {
                    $customer->closing_balance = $balanceService->getCustomerBalance($customer->id);
                    $bal = number_format(abs($customer->closing_balance), 0);
                    $lbl = $customer->closing_balance >= 0 ? 'Dr' : 'Cr';
                    
                    $customer->text = ($customer->customer_id ? $customer->customer_id . ' — ' : '') . $customer->customer_name . " (Bal: {$bal} {$lbl})";
                    $customer->name = $customer->customer_name;
                    $customer->remarks = $customer->status;
                    $data[] = $customer;
                }
            } elseif (is_numeric($type)) {
                $query = \App\Models\Account::where('account_head_id', $type);
                if ($search) {
                    $query->where(function($q) use ($search) {
                        $q->where('title', 'like', "%{$search}%")
                          ->orWhere('account_code', 'like', "%{$search}%");
                    });
                }
                $accounts = $query->orderBy('title')->get();
                foreach ($accounts as $acc) {
                    $acc->closing_balance = $acc->current_balance ?? 0;
                    $acc->mobile = $acc->account_code;
                    $acc->name = $acc->title;
                    $acc->customer_name = $acc->title;
                    $acc->text = $acc->title . " [{$acc->account_code}]";
                    $data[] = $acc;
                }
            }
        } catch (\Exception $e) {
            \Log::error('Party List Error: '.$e->getMessage());

            return response()->json([]);
        }

        return response()->json($data);
    }

    public function expense_vochers()
    {
        $narrations = \App\Models\Narration::where('expense_head', 'Expense voucher')
            ->pluck('narration', 'id');
        $expenseCategories = \App\Models\ExpenseCategory::orderBy('name')->get();
        $AccountHeads = AccountHead::whereIn('name', ['Cash', 'bank', 'cash', 'Bank'])->get();

        // Last RVID nikalna
        $lastVoucher = \App\Models\ExpenseVoucher::latest('id')->first();

        // Next ID generate karna
        $nextId = $lastVoucher ? $lastVoucher->id + 1 : 1;
        $nextRvid = 'EVID-'.str_pad($nextId, 3, '0', STR_PAD_LEFT);

        return view('admin_panel.vochers.expense_vochers.expense_vouchers', compact('narrations', 'expenseCategories', 'AccountHeads', 'nextRvid'));
    }

    public function store_expense_vochers(Request $request)
    {
        $request->validate([
            'entry_date' => 'required|date',
            'vendor_type' => 'required',
            'vendor_id' => 'required',
            'row_account_id' => 'required|array|min:1',
            'row_account_id.*' => 'required',
            'amount' => 'required|array|min:1',
            'amount.*' => 'required|numeric|min:0.01',
            'total_amount' => 'required|numeric|min:0.01',
        ], [
            'entry_date.required' => 'Voucher date is required.',
            'vendor_type.required' => 'Please select Payment Head (Source).',
            'vendor_id.required' => 'Please select Account / Paid From.',
            'row_account_id.required' => 'Please add at least one expense category.',
            'row_account_id.*.required' => 'Please select an expense category for all rows.',
            'amount.required' => 'Please enter expense amounts.',
            'amount.*.required' => 'Amount is required for each expense row.',
            'amount.*.min' => 'Amount must be greater than zero.',
            'total_amount.required' => 'Total amount is required.',
            'total_amount.min' => 'Total amount must be greater than zero.',
        ]);

        DB::beginTransaction();
        try {
            $evid = ExpenseVoucher::generateInvoiceNo();
            $narrationIds = [];

            if ($request->narration_id && is_array($request->narration_id)) {
                foreach ($request->narration_id as $index => $narrId) {
                    $manualText = $request->narration_text[$index] ?? null;
                    $manualType = $request->narration_type_text[$index] ?? 'Manual';

                    if (empty($narrId) && ! empty($manualText)) {
                        // Auto expense_head set based on voucher type
                        $expenseHead = 'Expense voucher';
                        if (stripos($manualType, 'Receipt') !== false || $request->voucher_type == 'receipt') {
                            $expenseHead = 'Expense voucher';
                        }

                        $new = \App\Models\Narration::create([
                            'expense_head' => $expenseHead,
                            'narration' => $manualText,
                        ]);

                        $narrationIds[] = (string) $new->id; // store as string → ["7"]
                    } else {
                        $narrationIds[] = (string) $narrId; // force string format
                    }
                }
            }
            $voucherData = [
                'evid' => $evid,
                'entry_date' => $request->entry_date,
                'type' => $request->vendor_type,
                'party_id' => $request->vendor_id,
                'tel' => $request->tel,
                'remarks' => $request->remarks,
                'reference_no' => $request->ref_no_header,
                'narration_id' => json_encode($narrationIds),
                'row_account_head' => json_encode($request->row_account_head ?? array_fill(0, count($request->row_account_id ?? []), "0")),
                'row_account_id' => json_encode($request->row_account_id),
                'amount' => json_encode($request->amount),
                'total_amount' => $request->total_amount,
            ];

            $expense = ExpenseVoucher::create($voucherData);

            $amount = (float) $request->total_amount;

            $journalService = app(\App\Services\JournalEntryService::class);
            $balanceService = app(\App\Services\BalanceService::class);

            /**
             * STEP 1: Expense Accounts (row side) → PLUS (Debit)
             */
            // Find or create "Expense" Account Head
            $expenseHead = AccountHead::firstOrCreate(
                ['name' => 'Expense'],
                ['opening_balance' => 0]
            );

            // Find or create "General Expense" Account
            $generalExpenseAccount = Account::firstOrCreate(
                ['account_code' => 'GEN-EXP'],
                [
                    'head_id' => $expenseHead->id,
                    'title' => 'General Expense',
                    'opening_balance' => 0,
                    'current_balance' => 0,
                    'type' => 'Debit',
                    'status' => 1
                ]
            );

            if ($request->row_account_id && $request->amount) {
                foreach ($request->row_account_id as $index => $accId) {
                    $rowAmount = isset($request->amount[$index]) ? (float) $request->amount[$index] : 0;

                    if ($rowAmount > 0) {
                        $categoryName = DB::table('expense_categories')->where('id', $accId)->value('name') ?? 'General Expense';
                        
                        $journalService->recordEntry(
                            $expense,
                            $generalExpenseAccount->id,
                            $rowAmount, // Debit Expense
                            0, // Credit
                            "Expense Voucher #$evid ($categoryName)",
                            $request->entry_date ?? date('Y-m-d')
                        );
                    }
                }
            }

            /**
             * STEP 2: Party side → MINUS
             */
            if ($request->vendor_type === 'vendor') {
                $ledger = VendorLedger::where('vendor_id', $request->vendor_id)->latest()->first();
                if ($ledger) {
                    $ledger->previous_balance = $ledger->closing_balance;
                    $ledger->closing_balance = $ledger->closing_balance - $amount; // MINUS
                    $ledger->save();
                } else {
                    VendorLedger::create([
                        'vendor_id' => $request->vendor_id,
                        'admin_or_user_id' => auth()->id(),
                        'opening_balance' => 0,
                        'previous_balance' => 0,
                        'closing_balance' => -$amount,
                    ]);
                }

                // Credit Vendor Liability Side
                $journalService->recordEntry(
                    $expense,
                    $balanceService->getAccountsPayableId(),
                    0, // Debit
                    $amount, // Credit vendor liability
                    "Expense Voucher #$evid",
                    $request->entry_date ?? date('Y-m-d'),
                    \App\Models\Vendor::find($request->vendor_id)
                );
            } elseif ($request->vendor_type === 'customer') {
                $ledger = CustomerLedger::where('customer_id', $request->vendor_id)->latest()->first();
                if ($ledger) {
                    $ledger->previous_balance = $ledger->closing_balance;
                    $ledger->closing_balance = $ledger->closing_balance - $amount; // MINUS
                    $ledger->save();
                } else {
                    CustomerLedger::create([
                        'customer_id' => $request->vendor_id,
                        'admin_or_user_id' => auth()->id(),
                        'previous_balance' => 0,
                        'opening_balance' => 0,
                        'closing_balance' => -$amount,
                    ]);
                }

                // Credit Customer Receivable Side
                $journalService->recordEntry(
                    $expense,
                    $balanceService->getAccountsReceivableId(),
                    0, // Debit
                    $amount, // Credit Accounts Receivable
                    "Expense Voucher #$evid",
                    $request->entry_date ?? date('Y-m-d'),
                    \App\Models\Customer::find($request->vendor_id)
                );
            } else {
                // yahan vendor_type numeric (1,2,3) hai → matlab Account ID
                $account = Account::find($request->vendor_id);
                if ($account) {
                    // Credit Cash/Bank Side
                    $journalService->recordEntry(
                        $expense,
                        $account->id,
                        0, // Debit
                        $amount, // Credit Cash/Bank
                        "Expense Voucher #$evid",
                        $request->entry_date ?? date('Y-m-d')
                    );
                }
            }

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Expense Voucher saved successfully!',
                    'voucher_id' => $expense->id,
                    'print_url' => route('expenseprint', $expense->id),
                    'all_vouchers_url' => route('all_expense_vochers'),
                ]);
            }

            return redirect()->route('all_expense_vochers')->with('success', 'Expense Voucher saved successfully!');
        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

        public function edit_expense_voucher($id)
    {
        $voucher = ExpenseVoucher::findOrFail($id);
        $narrations = \App\Models\Narration::where('expense_head', 'Expense voucher')
            ->pluck('narration', 'id');
        $expenseCategories = \App\Models\ExpenseCategory::orderBy('name')->get();
        $AccountHeads = AccountHead::whereIn('name', ['Cash', 'bank', 'cash', 'Bank'])->get();

        // Decode rows safely
        $rowAccountIds = json_decode($voucher->row_account_id, true) ?? [];
        $rowAmounts = json_decode($voucher->amount, true) ?? [];
        $narrationIds = json_decode($voucher->narration_id, true) ?? [];

        // Build list of rows with category and narration text
        $rows = [];
        $rowCount = max(count($rowAccountIds), count($rowAmounts), 1);
        for ($i = 0; $i < $rowCount; $i++) {
            $catId = $rowAccountIds[$i] ?? null;
            $amt = $rowAmounts[$i] ?? 0;
            $narrId = $narrationIds[$i] ?? null;
            $narrText = '';
            if (!empty($narrId)) {
                $narrText = DB::table('narrations')->where('id', $narrId)->value('narration') ?? '';
            }
            $rows[] = [
                'category_id' => $catId,
                'narration_id' => $narrId,
                'narration_text' => $narrText,
                'amount' => $amt,
            ];
        }

        // Get party options and current balance/code
        $parties = [];
        $selectedPartyBalance = 0;
        $selectedPartyCode = $voucher->tel ?? '';
        $selectedHeadId = $voucher->type;

        if (is_numeric($voucher->type)) {
            $parties = Account::where('head_id', $voucher->type)->get();
            $acc = Account::find($voucher->party_id);
            if ($acc) {
                $selectedPartyBalance = $acc->current_balance ?? $acc->opening_balance ?? 0;
                if (empty($selectedPartyCode)) {
                    $selectedPartyCode = $acc->account_code;
                }
            }
        } elseif ($voucher->type === 'vendor') {
            $vendors = \App\Models\Vendor::all();
            foreach ($vendors as $v) {
                $parties[] = (object)[
                    'id' => $v->id,
                    'title' => $v->name,
                    'account_code' => $v->phone,
                    'current_balance' => \App\Models\VendorLedger::where('vendor_id', $v->id)->latest()->value('closing_balance') ?? 0,
                ];
            }
            $vLedger = VendorLedger::where('vendor_id', $voucher->party_id)->latest()->first();
            $selectedPartyBalance = $vLedger ? $vLedger->closing_balance : 0;
            $vend = \App\Models\Vendor::find($voucher->party_id);
            if ($vend && empty($selectedPartyCode)) {
                $selectedPartyCode = $vend->phone;
            }
        } elseif ($voucher->type === 'customer') {
            $customers = \App\Models\Customer::all();
            foreach ($customers as $c) {
                $parties[] = (object)[
                    'id' => $c->id,
                    'title' => $c->customer_name,
                    'account_code' => $c->mobile,
                    'current_balance' => \App\Models\CustomerLedger::where('customer_id', $c->id)->latest()->value('closing_balance') ?? 0,
                ];
            }
            $cLedger = CustomerLedger::where('customer_id', $voucher->party_id)->latest()->first();
            $selectedPartyBalance = $cLedger ? $cLedger->closing_balance : 0;
            $cust = \App\Models\Customer::find($voucher->party_id);
            if ($cust && empty($selectedPartyCode)) {
                $selectedPartyCode = $cust->mobile;
            }
        } elseif ($voucher->type === 'purchase') {
            $acc = Account::find($voucher->party_id);
            if ($acc) {
                $selectedHeadId = $acc->head_id;
                $parties = Account::where('head_id', $acc->head_id)->get();
                $selectedPartyBalance = $acc->current_balance ?? $acc->opening_balance ?? 0;
                if (empty($selectedPartyCode)) {
                    $selectedPartyCode = $acc->account_code;
                }
            }
        }

        return view('admin_panel.vochers.expense_vochers.edit_expense_voucher', compact(
            'voucher',
            'narrations',
            'expenseCategories',
            'AccountHeads',
            'rows',
            'parties',
            'selectedPartyBalance',
            'selectedPartyCode',
            'selectedHeadId'
        ));
    }

    public function update_expense_voucher(Request $request, $id)
    {
        $request->validate([
            'entry_date' => 'required|date',
            'vendor_type' => 'required',
            'vendor_id' => 'required',
            'row_account_id' => 'required|array|min:1',
            'row_account_id.*' => 'required',
            'amount' => 'required|array|min:1',
            'amount.*' => 'required|numeric|min:0.01',
            'total_amount' => 'required|numeric|min:0.01',
        ], [
            'entry_date.required' => 'Voucher date is required.',
            'vendor_type.required' => 'Please select Payment Head (Source).',
            'vendor_id.required' => 'Please select Account / Paid From.',
            'row_account_id.required' => 'Please add at least one expense category.',
            'row_account_id.*.required' => 'Please select an expense category for all rows.',
            'amount.required' => 'Please enter expense amounts.',
            'amount.*.required' => 'Amount is required for each expense row.',
            'amount.*.min' => 'Amount must be greater than zero.',
            'total_amount.required' => 'Total amount is required.',
            'total_amount.min' => 'Total amount must be greater than zero.',
        ]);

        DB::beginTransaction();
        try {
            $expense = ExpenseVoucher::findOrFail($id);
            $journalService = app(\App\Services\JournalEntryService::class);
            $balanceService = app(\App\Services\BalanceService::class);

            // ==========================================
            // STEP 1: REVERSE OLD FINANCIAL POSTINGS
            // ==========================================
            $hasJournalEntries = \App\Models\JournalEntry::where('source_type', get_class($expense))
                ->where('source_id', $expense->id)
                ->exists();

            if ($hasJournalEntries) {
                // Automatically restores Dr General Expense and Cr Cash/Bank Account
                $journalService->reverseEntriesForSource($expense);
            } else {
                if (is_numeric($expense->type) || $expense->type === 'purchase') {
                    $acc = Account::find($expense->party_id);
                    if ($acc) {
                        $acc->current_balance = ($acc->current_balance ?? 0) + (float) $expense->total_amount;
                        $acc->save();
                    }
                }
            }

            // Restore old Vendor Ledger
            if ($expense->type === 'vendor' && $expense->party_id) {
                $vLedger = VendorLedger::where('vendor_id', $expense->party_id)->latest()->first();
                if ($vLedger) {
                    $vLedger->previous_balance = $vLedger->closing_balance;
                    $vLedger->closing_balance = $vLedger->closing_balance + (float) $expense->total_amount;
                    $vLedger->save();
                }
            }

            // Restore old Customer Ledger
            if ($expense->type === 'customer' && $expense->party_id) {
                $cLedger = CustomerLedger::where('customer_id', $expense->party_id)->latest()->first();
                if ($cLedger) {
                    $cLedger->previous_balance = $cLedger->closing_balance;
                    $cLedger->closing_balance = $cLedger->closing_balance + (float) $expense->total_amount;
                    $cLedger->save();
                }
            }

            // ==========================================
            // STEP 2: PROCESS NARRATIONS
            // ==========================================
            $narrationIds = [];
            if ($request->narration_id && is_array($request->narration_id)) {
                foreach ($request->narration_id as $index => $narrId) {
                    $manualText = $request->narration_text[$index] ?? null;

                    if (empty($narrId) && !empty($manualText)) {
                        $new = \App\Models\Narration::create([
                            'expense_head' => 'Expense voucher',
                            'narration' => $manualText,
                        ]);
                        $narrationIds[] = (string) $new->id;
                    } elseif (!empty($narrId)) {
                        if (!empty($manualText)) {
                            $narrObj = \App\Models\Narration::find($narrId);
                            if ($narrObj && $narrObj->narration !== $manualText) {
                                $new = \App\Models\Narration::create([
                                    'expense_head' => 'Expense voucher',
                                    'narration' => $manualText,
                                ]);
                                $narrationIds[] = (string) $new->id;
                            } else {
                                $narrationIds[] = (string) $narrId;
                            }
                        } else {
                            $narrationIds[] = (string) $narrId;
                        }
                    } else {
                        $narrationIds[] = "";
                    }
                }
            }

            // ==========================================
            // STEP 3: UPDATE EXPENSE VOUCHER RECORD
            // ==========================================
            $expense->update([
                'entry_date' => $request->entry_date,
                'type' => $request->vendor_type,
                'party_id' => $request->vendor_id,
                'tel' => $request->tel,
                'remarks' => $request->remarks,
                'reference_no' => $request->ref_no_header,
                'narration_id' => json_encode($narrationIds),
                'row_account_head' => json_encode($request->row_account_head ?? array_fill(0, count($request->row_account_id ?? []), "0")),
                'row_account_id' => json_encode($request->row_account_id),
                'amount' => json_encode($request->amount),
                'total_amount' => $request->total_amount,
            ]);

            $evid = $expense->evid;
            $newAmount = (float) $request->total_amount;

            // ==========================================
            // STEP 4: POST NEW FINANCIAL ENTRIES
            // ==========================================
            $expenseHead = AccountHead::firstOrCreate(
                ['name' => 'Expense'],
                ['opening_balance' => 0]
            );

            $generalExpenseAccount = Account::firstOrCreate(
                ['account_code' => 'GEN-EXP'],
                [
                    'head_id' => $expenseHead->id,
                    'title' => 'General Expense',
                    'opening_balance' => 0,
                    'current_balance' => 0,
                    'type' => 'Debit',
                    'status' => 1
                ]
            );

            if ($request->row_account_id && $request->amount) {
                foreach ($request->row_account_id as $index => $accId) {
                    $rowAmount = isset($request->amount[$index]) ? (float) $request->amount[$index] : 0;
                    if ($rowAmount > 0) {
                        $categoryName = DB::table('expense_categories')->where('id', $accId)->value('name') ?? 'General Expense';
                        $journalService->recordEntry(
                            $expense,
                            $generalExpenseAccount->id,
                            $rowAmount, // Debit Expense
                            0, // Credit
                            "Expense Voucher #$evid ($categoryName)",
                            $request->entry_date ?? date('Y-m-d')
                        );
                    }
                }
            }

            if ($request->vendor_type === 'vendor') {
                $ledger = VendorLedger::where('vendor_id', $request->vendor_id)->latest()->first();
                if ($ledger) {
                    $ledger->previous_balance = $ledger->closing_balance;
                    $ledger->closing_balance = $ledger->closing_balance - $newAmount;
                    $ledger->save();
                } else {
                    VendorLedger::create([
                        'vendor_id' => $request->vendor_id,
                        'admin_or_user_id' => auth()->id(),
                        'opening_balance' => 0,
                        'previous_balance' => 0,
                        'closing_balance' => -$newAmount,
                    ]);
                }

                $journalService->recordEntry(
                    $expense,
                    $balanceService->getAccountsPayableId(),
                    0,
                    $newAmount,
                    "Expense Voucher #$evid",
                    $request->entry_date ?? date('Y-m-d'),
                    \App\Models\Vendor::find($request->vendor_id)
                );
            } elseif ($request->vendor_type === 'customer') {
                $ledger = CustomerLedger::where('customer_id', $request->vendor_id)->latest()->first();
                if ($ledger) {
                    $ledger->previous_balance = $ledger->closing_balance;
                    $ledger->closing_balance = $ledger->closing_balance - $newAmount;
                    $ledger->save();
                } else {
                    CustomerLedger::create([
                        'customer_id' => $request->vendor_id,
                        'admin_or_user_id' => auth()->id(),
                        'previous_balance' => 0,
                        'opening_balance' => 0,
                        'closing_balance' => -$newAmount,
                    ]);
                }

                $journalService->recordEntry(
                    $expense,
                    $balanceService->getAccountsReceivableId(),
                    0,
                    $newAmount,
                    "Expense Voucher #$evid",
                    $request->entry_date ?? date('Y-m-d'),
                    \App\Models\Customer::find($request->vendor_id)
                );
            } else {
                $account = Account::find($request->vendor_id);
                if ($account) {
                    $journalService->recordEntry(
                        $expense,
                        $account->id,
                        0,
                        $newAmount,
                        "Expense Voucher #$evid",
                        $request->entry_date ?? date('Y-m-d')
                    );
                }
            }

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Expense Voucher updated successfully!',
                    'voucher_id' => $expense->id,
                    'print_url' => route('expenseprint', $expense->id),
                    'all_vouchers_url' => route('all_expense_vochers'),
                ]);
            }

            return redirect()->route('all_expense_vochers')->with('success', 'Expense Voucher updated successfully!');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Expense Voucher Update Error: ' . $e->getMessage());

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function all_expense_vochers()
    {
        $receipts = \App\Models\ExpenseVoucher::orderBy('id', 'DESC')->get();

        foreach ($receipts as $voucher) {
            $partyName = '-';
            $typeLabel = '-';

            // 🧩 If type is numeric → Account Head / Account
            if (is_numeric($voucher->type)) {
                $accountHead = DB::table('account_heads')->where('id', $voucher->type)->first();
                $account = DB::table('accounts')->where('id', $voucher->party_id)->first();

                $typeLabel = $accountHead ? ucfirst($accountHead->name) : 'Account';
                $partyName = $account->title ?? '-';
            } elseif ($voucher->type === 'vendor') {
                $vendor = DB::table('vendors')->where('id', $voucher->party_id)->first();
                $typeLabel = 'Vendor';
                $partyName = $vendor->name ?? '-';
            } elseif ($voucher->type === 'customer') {
                $customer = DB::table('customers')->where('id', $voucher->party_id)->first();
                $typeLabel = 'Customer';
                $partyName = $customer->customer_name ?? '-';
            } elseif ($voucher->type === 'walkin') {
                $walkin = DB::table('customers')
                    ->where('id', $voucher->party_id)
                    ->where('customer_type', 'Walking Customer')
                    ->first();
                $typeLabel = 'Walk-in';
                $partyName = $walkin->customer_name ?? '-';
            } elseif ($voucher->type === 'purchase') {
                $account = DB::table('accounts')->where('id', $voucher->party_id)->first();
                $accountHead = $account ? DB::table('account_heads')->where('id', $account->head_id)->first() : null;
                $typeLabel = $accountHead ? ucfirst($accountHead->name) : 'Cash';
                $partyName = $account->title ?? 'CASH IN HAND';
            } else {
                $account = DB::table('accounts')->where('id', $voucher->party_id)->first();
                $typeLabel = 'Account';
                $partyName = $account->title ?? '-';
            }

            // 🔗 Attach extra fields for Blade
            $voucher->type_label = $typeLabel;
            $voucher->party_name = $partyName;
        }

        return view('admin_panel.vochers.expense_vochers.all_expense_vochers', compact('receipts'));
    }

    public function expenseprint($id)
    {
        $voucher = \App\Models\ExpenseVoucher::findOrFail($id);

        // Decode JSON arrays safely
        $narrations = json_decode($voucher->narration_id, true) ?? [];
        $references = json_decode($voucher->reference_no, true) ?? [];
        $accountHeads = json_decode($voucher->row_account_head, true) ?? [];
        $accounts = json_decode($voucher->row_account_id, true) ?? [];
        $amounts = json_decode($voucher->amount, true) ?? [];

        // 🧾 Prepare detailed rows
        $rows = [];
        $loopCount = max(count($accounts), count($amounts), count($narrations));
        for ($index = 0; $index < $loopCount; $index++) {
            $narrId = $narrations[$index] ?? null;
            $narration = $narrId ? DB::table('narrations')->where('id', $narrId)->value('narration') : null;
            $ref = $references[$index] ?? null;

            // Check if it is a new custom category or a legacy account
            $accId = $accounts[$index] ?? null;
            $expenseCategory = DB::table('expense_categories')->where('id', $accId)->first();
            if ($expenseCategory) {
                $accountHead = 'Expense Category';
                $accountName = $expenseCategory->name;
                $accountCode = $expenseCategory->code;
            } else {
                $accountHead = DB::table('account_heads')->where('id', $accountHeads[$index] ?? null)->value('name');
                $account = DB::table('accounts')->where('id', $accId)->first();
                $accountName = $account->title ?? null;
                $accountCode = $account->account_code ?? null;
            }

            $amount = (float) ($amounts[$index] ?? 0);

            $rows[] = [
                'narration' => $narration,
                'reference' => $ref,
                'account_head' => $accountHead,
                'account_name' => $accountName,
                'account_code' => $accountCode,
                'amount' => $amount,
            ];
        }

        // 🧩 Party Setup Based on Type
        $party = null;
        $previousBalance = 0;

        if (is_numeric($voucher->type)) {
            // ✅ Account Head type (numeric)
            $accountHead = DB::table('account_heads')->where('id', $voucher->type)->first();
            $account = DB::table('accounts')->where('id', $voucher->party_id)->first();

            if ($account) {
                $party = (object) [
                    'name' => $account->title ?? '—',
                    'address' => '—',
                    'phone' => $account->account_code ?? '—',
                    'head_name' => $accountHead->name ?? '—',
                ];
            }

            $previousBalance = $account->opening_balance ?? 0;
        } elseif ($voucher->type === 'vendor') {
            // ✅ Vendor Type
            $party = DB::table('vendors')->where('id', $voucher->party_id)->first();
            $previousBalance = DB::table('vendor_ledgers')
                ->where('vendor_id', $voucher->party_id)
                ->orderByDesc('id')
                ->value('closing_balance') ?? 0;
        } elseif ($voucher->type === 'customer') {
            // ✅ Customer Type
            $party = DB::table('customers')->where('id', $voucher->party_id)->first();
            $previousBalance = DB::table('customer_ledgers')
                ->where('customer_id', $voucher->party_id)
                ->orderByDesc('id')
                ->value('closing_balance') ?? 0;
        } elseif ($voucher->type === 'walkin') {
            // ✅ Walking Customer
            $party = DB::table('customers')
                ->where('id', $voucher->party_id)
                ->where('customer_type', 'Walking Customer')
                ->first();
        }

        return view('admin_panel.vochers.expense_vochers.print', compact('voucher', 'rows', 'party', 'previousBalance'));
    }

    public function fetchReceiptVouchers(Request $request)
    {

        // Fetch all accounts for the dropdown
        $accounts = \Illuminate\Support\Facades\DB::table('accounts')
            ->select('id', 'title', 'head_id')
            ->orderBy('title')
            ->get()
            ->map(function ($account) {
                // Get account head name
                $headName = \Illuminate\Support\Facades\DB::table('account_heads')
                    ->where('id', $account->head_id)
                    ->value('name');

                return [
                    'id' => $account->id,
                    'title' => $account->title,
                    'head_name' => $headName,
                    'display_name' => ($headName ? $headName.' - ' : '').$account->title,
                ];
            });

        return response()->json([
            'accounts' => $accounts,
        ]);
    }

    public function destroyReceiptVoucher(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $voucherMaster = \App\Models\VoucherMaster::where('id', $id)
                ->where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
                ->first();

            $legacyRec = !$voucherMaster ? ReceiptsVoucher::find($id) : null;
            $linked = $this->findLinkedReceiptRecord($voucherMaster, $legacyRec);
            $voucherMaster = $linked['voucherMaster'];
            $legacyRec = $linked['legacyVoucher'];

            if (!$voucherMaster && !$legacyRec) {
                DB::rollBack();
                $msg = 'Receipt Voucher not found.';
                return ($request->ajax() || $request->wantsJson())
                    ? response()->json(['success' => false, 'message' => $msg], 404)
                    : back()->with('error', $msg);
            }

            // Check cheque status safety
            $cheque = $voucherMaster ? \App\Models\Cheque::where('voucher_master_id', $voucherMaster->id)->first() : null;
            if (!$cheque && $legacyRec) {
                $cheque = \App\Models\Cheque::where('voucher_type', 'receipt_voucher')->where('voucher_id', $legacyRec->id)->first();
            }
            if ($cheque && $cheque->status !== 'pending') {
                DB::rollBack();
                $msg = "Cannot delete receipt voucher: linked cheque #{$cheque->cheque_no} is already {$cheque->status}.";
                return ($request->ajax() || $request->wantsJson())
                    ? response()->json(['success' => false, 'message' => $msg], 422)
                    : back()->with('error', $msg);
            }

            $journalService = app(\App\Services\JournalEntryService::class);
            $partyId = $voucherMaster ? (int) $voucherMaster->party_id : (int) ($legacyRec->party_id ?? 0);
            $remarks = (string) ($voucherMaster->remarks ?? ($legacyRec->remarks ?? ''));

            // Reverse settled invoice allocations (sales.cash)
            if ($partyId > 0) {
                $oldAllocMap = $this->parseSettledAllocationsFromRemarks($remarks, 'customer', $partyId);
                foreach ($oldAllocMap as $saleKey => $oldAmt) {
                    if (str_starts_with((string) $saleKey, 'ob_') || $oldAmt <= 0) {
                        continue;
                    }
                    $sale = \App\Models\Sale::find($saleKey);
                    if ($sale) {
                        $sale->cash = max(0, (float) ($sale->cash ?? 0) - (float) $oldAmt);
                        $sale->save();
                    }
                }
            }

            if ($cheque && $cheque->status === 'pending') {
                $cheque->delete();
            }

            if ($voucherMaster) {
                $journalService->reverseEntriesForSource($voucherMaster);
                $voucherMaster->details()->delete();

                $vNo = $voucherMaster->voucher_no;
                if ($partyId > 0 && \Illuminate\Support\Facades\Schema::hasColumn('customer_ledgers', 'description')) {
                    CustomerLedger::where('customer_id', $partyId)
                        ->where(function ($q) use ($vNo, $legacyRec, $remarks) {
                            $q->where('description', 'like', "%{$vNo}%");
                            if ($legacyRec && $legacyRec->rvid) {
                                $q->orWhere('description', 'like', "%{$legacyRec->rvid}%");
                            }
                            if ($remarks !== '') {
                                $q->orWhere('description', 'like', "%{$remarks}%");
                            }
                        })->delete();
                }

                $voucherMaster->delete();
            }

            if ($legacyRec) {
                $journalService->reverseEntriesForSource($legacyRec);
                $legacyRec->delete();
            }

            if ($partyId > 0 && ($voucherMaster ? str_contains((string) $voucherMaster->party_type, 'Customer') : true)) {
                $bal = app(\App\Services\BalanceService::class)->getCustomerBalance($partyId);
                \App\Models\Customer::where('id', $partyId)->update(['previous_balance' => $bal]);
            }

            DB::commit();

            $msg = 'Receipt Voucher deleted successfully.';
            return ($request->ajax() || $request->wantsJson())
                ? response()->json(['success' => true, 'message' => $msg])
                : back()->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Receipt Voucher Delete Error: ' . $e->getMessage());
            $msg = 'Failed to delete Receipt Voucher: ' . $e->getMessage();
            return ($request->ajax() || $request->wantsJson())
                ? response()->json(['success' => false, 'message' => $msg], 500)
                : back()->with('error', $msg);
        }
    }

    public function destroyPaymentVoucher(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $voucherMaster = \App\Models\VoucherMaster::where('id', $id)
                ->where('voucher_type', \App\Models\VoucherMaster::TYPE_PAYMENT)
                ->first();

            $legacyPayment = !$voucherMaster ? PaymentVoucher::find($id) : null;
            $linked = $this->findLinkedPaymentRecord($voucherMaster, $legacyPayment);
            $voucherMaster = $linked['voucherMaster'];
            $legacyPayment = $linked['legacyVoucher'];

            if (!$voucherMaster && !$legacyPayment) {
                DB::rollBack();
                $msg = 'Payment Voucher not found.';
                return ($request->ajax() || $request->wantsJson())
                    ? response()->json(['success' => false, 'message' => $msg], 404)
                    : back()->with('error', $msg);
            }

            $cheque = $voucherMaster ? \App\Models\Cheque::where('voucher_master_id', $voucherMaster->id)->first() : null;
            if (!$cheque && $legacyPayment) {
                $cheque = \App\Models\Cheque::where('voucher_type', 'payment_voucher')->where('voucher_id', $legacyPayment->id)->first();
            }
            if ($cheque && $cheque->status !== 'pending') {
                DB::rollBack();
                $msg = "Cannot delete payment voucher: linked cheque #{$cheque->cheque_no} is already {$cheque->status}.";
                return ($request->ajax() || $request->wantsJson())
                    ? response()->json(['success' => false, 'message' => $msg], 422)
                    : back()->with('error', $msg);
            }

            $journalService = app(\App\Services\JournalEntryService::class);
            $partyId = $voucherMaster ? (int) $voucherMaster->party_id : 0;
            $remarks = (string) ($voucherMaster->remarks ?? ($legacyPayment->remarks ?? ''));

            // Reverse settled purchase bill allocations
            if ($partyId > 0) {
                $oldAllocMap = $this->parseSettledAllocationsFromRemarks($remarks, 'vendor', $partyId);
                foreach ($oldAllocMap as $purchKey => $oldAmt) {
                    if (str_starts_with((string) $purchKey, 'ob_') || $oldAmt <= 0) {
                        continue;
                    }
                    $purchase = \App\Models\Purchase::find($purchKey);
                    if ($purchase) {
                        $newPaid = max(0, (float) ($purchase->paid_amount ?? 0) - (float) $oldAmt);
                        $purchase->paid_amount = $newPaid;
                        $purchase->due_amount = max(0, (float) $purchase->net_amount - $newPaid);
                        $purchase->save();
                    }
                }
            }

            if ($cheque && $cheque->status === 'pending') {
                $cheque->delete();
            }

            if ($voucherMaster) {
                $journalService->reverseEntriesForSource($voucherMaster);
                $voucherMaster->details()->delete();

                $vNo = $voucherMaster->voucher_no;
                if ($partyId > 0 && \Illuminate\Support\Facades\Schema::hasColumn('customer_ledgers', 'description')) {
                    CustomerLedger::where('customer_id', $partyId)
                        ->where(function ($q) use ($vNo, $legacyPayment) {
                            $q->where('description', 'like', "%{$vNo}%");
                            if ($legacyPayment && $legacyPayment->pvid) {
                                $q->orWhere('description', 'like', "%{$legacyPayment->pvid}%");
                            }
                        })->delete();
                }

                if ($partyId > 0 && $voucherMaster->created_at) {
                    $winStart = $voucherMaster->created_at->copy()->subSeconds(5)->format('Y-m-d H:i:s');
                    $winEnd = $voucherMaster->created_at->copy()->addSeconds(5)->format('Y-m-d H:i:s');
                    \App\Models\VendorLedger::where('vendor_id', $partyId)
                        ->whereBetween('created_at', [$winStart, $winEnd])
                        ->whereRaw('ABS((previous_balance - closing_balance) - ?) < 0.05', [(float) $voucherMaster->total_amount])
                        ->delete();
                }

                $voucherMaster->delete();
            }

            if ($legacyPayment) {
                $journalService->reverseEntriesForSource($legacyPayment);
                $legacyPayment->delete();
            }

            DB::commit();

            $msg = 'Payment Voucher deleted successfully.';
            return ($request->ajax() || $request->wantsJson())
                ? response()->json(['success' => true, 'message' => $msg])
                : back()->with('success', $msg);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Payment Voucher Delete Error: ' . $e->getMessage());
            $msg = 'Failed to delete Payment Voucher: ' . $e->getMessage();
            return ($request->ajax() || $request->wantsJson())
                ? response()->json(['success' => false, 'message' => $msg], 500)
                : back()->with('error', $msg);
        }
    }

    public function destroyExpenseVoucher($id)
    {
        DB::beginTransaction();
        try {
            $expense = ExpenseVoucher::find($id);

            if (!$expense) {
                return back()->with('error', 'Expense Voucher not found.');
            }

            $journalService = app(\App\Services\JournalEntryService::class);

            // 1. Reverse journal entries (restores Cash/Bank Account balance and decreases Expense Account)
            $hasJournalEntries = \App\Models\JournalEntry::where('source_type', get_class($expense))
                ->where('source_id', $expense->id)
                ->exists();

            if ($hasJournalEntries) {
                $journalService->reverseEntriesForSource($expense);
            } else {
                // Fallback for vouchers without journal entries: refund cash/bank account directly
                if (is_numeric($expense->type) || $expense->type === 'purchase') {
                    $account = Account::find($expense->party_id);
                    if ($account) {
                        $account->current_balance = ($account->current_balance ?? 0) + (float) $expense->total_amount;
                        $account->save();
                    }
                }
            }

            // 2. Revert vendor ledger if affected (refund vendor)
            if ($expense->type === 'vendor' && $expense->party_id) {
                $vLedger = VendorLedger::where('vendor_id', $expense->party_id)->latest()->first();
                if ($vLedger) {
                    $vLedger->previous_balance = $vLedger->closing_balance;
                    $vLedger->closing_balance = $vLedger->closing_balance + (float) $expense->total_amount;
                    $vLedger->save();
                }
            }

            // 3. Revert customer ledger if affected (refund customer)
            $evid = $expense->evid;
            if ($expense->type === 'customer' && $expense->party_id) {
                $cLedger = CustomerLedger::where('customer_id', $expense->party_id)->latest()->first();
                if ($cLedger) {
                    $cLedger->previous_balance = $cLedger->closing_balance;
                    $cLedger->closing_balance = $cLedger->closing_balance + (float) $expense->total_amount;
                    $cLedger->save();
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('customer_ledgers', 'description')) {
                    CustomerLedger::where('customer_id', $expense->party_id)
                        ->where('description', 'like', "%{$evid}%")
                        ->delete();
                }
            }

            // 4. Delete expense voucher
            $expense->delete();

            DB::commit();

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Expense Voucher deleted and amount refunded successfully.']);
            }
            return back()->with('success', 'Expense Voucher deleted and amount refunded successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Expense Voucher Delete Error: ' . $e->getMessage());
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['message' => 'Failed to delete Expense Voucher: ' . $e->getMessage()], 500);
            }
            return back()->with('error', 'Failed to delete Expense Voucher: ' . $e->getMessage());
        }
    }

    /**
     * Unified All Vouchers Creation View
     */
    public function createUnified()
    {
        $cashBankHeadIds = DB::table('account_heads')
            ->where(function($q) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%cash%'])
                  ->orWhereRaw('LOWER(name) LIKE ?', ['%bank%']);
            })
            ->pluck('id');

        $accounts = DB::table('accounts')
            ->where('status', 1)
            ->where(function($q) use ($cashBankHeadIds) {
                $q->whereIn('head_id', $cashBankHeadIds)
                  ->orWhereRaw('LOWER(title) LIKE ?', ['%cash%'])
                  ->orWhereRaw('LOWER(title) LIKE ?', ['%bank%']);
            })
            ->where(function($q) {
                $q->whereNull('account_code')
                  ->orWhereNotIn('account_code', ['AR', 'AP', 'SALES', 'PURCHASE', 'PUR-EXP', 'GEN-EXP', 'DISC-EXP', 'DISC-INC', 'TAX-REC', 'WHT-PAY', 'CHQ-001', 'CHQ-002']);
            })
            ->orderBy('title')
            ->get();

        $customers = DB::table('customers')
            ->select('id', 'customer_name', 'mobile', 'opening_balance')
            ->orderBy('customer_name')
            ->get();

        $vendors = DB::table('vendors')
            ->select('id', 'name', 'phone', 'opening_balance')
            ->orderBy('name')
            ->get();

        $expenseCategories = DB::table('expense_categories')
            ->orderBy('name')
            ->get();

        $lastExp = DB::table('expense_vouchers')->latest('id')->first();
        $nextEvid = 'EVID-' . str_pad($lastExp ? $lastExp->id + 1 : 1, 3, '0', STR_PAD_LEFT);

        return view('admin_panel.vochers.unified_create', compact(
            'accounts',
            'customers',
            'vendors',
            'expenseCategories',
            'nextEvid'
        ));
    }

    /**
     * Unified All Vouchers History View
     */
    public function voucherHistory()
    {
        $accounts = DB::table('accounts')
            ->where('status', 1)
            ->orderBy('title')
            ->get();

        return view('admin_panel.vochers.history', compact('accounts'));
    }

    /**
     * DataTables JSON for Unified All Vouchers History
     */
    public function voucherHistoryData(Request $request)
    {
        $type = $request->get('type', 'all');
        $fromDate = $request->get('from_date');
        $toDate = $request->get('to_date');
        $partyType = $request->get('party_type');
        $accountId = $request->get('account_id');
        $minAmount = $request->get('min_amount');
        $maxAmount = $request->get('max_amount');
        $searchValue = strtolower(trim($request->input('search.value') ?? ''));

        $user = auth()->user();
        $isSuper = $user ? ($user->hasRole('Super Admin') || $user->hasRole('superAdmin') || $user->hasRole('admin')) : false;
        $canDeleteExpense = $user ? ($isSuper || $user->can('expense.voucher.delete') || $user->can('all.vouchers.delete')) : false;
        $canDeleteReceipt = $user ? ($isSuper || $user->can('receipts.voucher.delete') || $user->can('all.vouchers.delete')) : false;
        $canDeletePayment = $user ? ($isSuper || $user->can('payment.voucher.delete') || $user->can('all.vouchers.delete')) : false;
        $canEditExpense   = $user ? ($isSuper || $user->can('expense.voucher.edit') || $user->can('all.vouchers.edit')) : false;
        $canEditReceipt   = $user ? ($isSuper || $user->can('receipts.voucher.edit') || $user->can('vouchers.edit') || $user->can('all.vouchers.edit') || $user->can('vouchers.receive_payment')) : false;
        $canEditPayment   = $user ? ($isSuper || $user->can('payment.voucher.edit') || $user->can('vouchers.edit') || $user->can('all.vouchers.edit') || $user->can('vouchers.make_payment')) : false;
        $canEditSale      = $user ? ($isSuper || $user->can('sales.edit')) : false;
        $canEditPurchase  = $user ? ($isSuper || $user->can('purchases.edit')) : false;

        $records = collect();

        // 1. Expense Vouchers
        if ($type === 'all' || $type === 'expense') {
            $evQuery = DB::table('expense_vouchers');

            if ($fromDate) {
                $evQuery->whereDate('entry_date', '>=', $fromDate);
            }
            if ($toDate) {
                $evQuery->whereDate('entry_date', '<=', $toDate);
            }
            if ($partyType) {
                if ($partyType === 'customer') {
                    $evQuery->whereIn('type', ['customer', 'walkin']);
                } elseif ($partyType === 'vendor') {
                    $evQuery->where('type', 'vendor');
                }
            }
            if ($accountId) {
                $evQuery->where(function($q) use ($accountId) {
                    $q->where('row_account_id', 'like', '%"' . $accountId . '"%')
                      ->orWhere('row_account_id', 'like', '%[' . $accountId . ']%')
                      ->orWhere('row_account_id', 'like', '%,' . $accountId . ',%');
                });
            }
            if ($minAmount !== null && $minAmount !== '') {
                $evQuery->where('total_amount', '>=', (float)$minAmount);
            }
            if ($maxAmount !== null && $maxAmount !== '') {
                $evQuery->where('total_amount', '<=', (float)$maxAmount);
            }

            $expenseList = $evQuery->orderBy('id', 'desc')->get();

            $customerIds = $expenseList->whereIn('type', ['customer', 'walkin'])->pluck('party_id')->unique()->filter();
            $vendorIds = $expenseList->where('type', 'vendor')->pluck('party_id')->unique()->filter();
            $accountIds = $expenseList->whereNotIn('type', ['customer', 'walkin', 'vendor'])->pluck('party_id')->unique()->filter();

            $customers = DB::table('customers')->whereIn('id', $customerIds)->pluck('customer_name', 'id');
            $vendors = DB::table('vendors')->whereIn('id', $vendorIds)->pluck('name', 'id');
            $accountsMap = DB::table('accounts')->whereIn('id', $accountIds)->pluck('title', 'id');

            foreach ($expenseList as $ev) {
                $pName = '-';
                $pType = '-';
                if ($ev->type === 'vendor') {
                    $pName = $vendors[$ev->party_id] ?? 'Vendor #' . $ev->party_id;
                    $pType = 'Vendor';
                } elseif ($ev->type === 'customer' || $ev->type === 'walkin') {
                    $pName = $customers[$ev->party_id] ?? 'Customer #' . $ev->party_id;
                    $pType = 'Customer';
                } elseif (is_numeric($ev->type)) {
                    $pName = $accountsMap[$ev->party_id] ?? 'Account #' . $ev->party_id;
                    $pType = 'Account';
                }

                // Determine expense category or account name
                $accIds = json_decode($ev->row_account_id, true);
                $detailText = 'Expense Account';
                if (is_array($accIds) && !empty($accIds)) {
                    $firstId = $accIds[0];
                    $catName = DB::table('expense_categories')->where('id', $firstId)->value('name');
                    if (!$catName) {
                        $catName = DB::table('accounts')->where('id', $firstId)->value('title');
                    }
                    if ($catName) $detailText = $catName;
                }
                if ($detailText === 'Expense Account' && $ev->reference_no) {
                    $detailText = 'Ref: ' . $ev->reference_no;
                }

                $canDelete = $canDeleteExpense;

                $records->push([
                    'id' => $ev->id,
                    'voucher_no' => $ev->evid ?: 'EV-' . $ev->id,
                    'type_label' => 'Expense',
                    'source' => 'expense',
                    'date' => $ev->entry_date ? date('Y-m-d', strtotime($ev->entry_date)) : '-',
                    'party_name' => $pName,
                    'party_type_label' => $pType,
                    'detail' => $detailText,
                    'amount' => (float)$ev->total_amount,
                    'remarks' => $ev->remarks ?: '-',
                    'attachment_url' => !empty($ev->attachment) ? asset('uploads/attachments/' . $ev->attachment) : null,
                    'edit_url' => $canEditExpense ? route('expense_vouchers.edit', $ev->id) : null,
                    'print_url' => route('expenseprint', $ev->id),
                    'delete_url' => $canDelete ? route('expense_vouchers.destroy', $ev->id) : null,
                    'delete_method' => 'DELETE',
                    'created_at' => $ev->created_at ?? $ev->entry_date,
                ]);
            }
        }

        // 2. Receipt Vouchers (Payment In)
        if ($type === 'all' || $type === 'payment_in') {
            $rvQuery = DB::table('voucher_masters')->where('voucher_type', 'receipt');

            if ($fromDate) {
                $rvQuery->whereDate('date', '>=', $fromDate);
            }
            if ($toDate) {
                $rvQuery->whereDate('date', '<=', $toDate);
            }
            if ($partyType) {
                if ($partyType === 'customer') {
                    $rvQuery->where('party_type', 'like', '%Customer%');
                } elseif ($partyType === 'vendor') {
                    $rvQuery->where('party_type', 'like', '%Vendor%');
                }
            }
            if ($accountId) {
                $matchingMasterIds = DB::table('voucher_details')->where('account_id', $accountId)->pluck('voucher_master_id');
                $rvQuery->whereIn('id', $matchingMasterIds);
            }
            if ($minAmount !== null && $minAmount !== '') {
                $rvQuery->where('total_amount', '>=', (float)$minAmount);
            }
            if ($maxAmount !== null && $maxAmount !== '') {
                $rvQuery->where('total_amount', '<=', (float)$maxAmount);
            }

            $receiptList = $rvQuery->orderBy('id', 'desc')->get();

            $custIds = $receiptList->filter(fn($v) => str_contains($v->party_type ?? '', 'Customer'))->pluck('party_id')->unique();
            $vendIds = $receiptList->filter(fn($v) => str_contains($v->party_type ?? '', 'Vendor'))->pluck('party_id')->unique();
            $accIds = $receiptList->filter(fn($v) => str_contains($v->party_type ?? '', 'Account'))->pluck('party_id')->unique();

            $customers = DB::table('customers')->whereIn('id', $custIds)->pluck('customer_name', 'id');
            $vendors = DB::table('vendors')->whereIn('id', $vendIds)->pluck('name', 'id');
            $accountsMap = DB::table('accounts')->whereIn('id', $accIds)->pluck('title', 'id');

            // Find Cash/Bank Accounts used in Receipt Voucher details (where debit > 0)
            $receiptAccounts = DB::table('voucher_details')
                ->join('accounts', 'accounts.id', '=', 'voucher_details.account_id')
                ->whereIn('voucher_details.voucher_master_id', $receiptList->pluck('id'))
                ->where('voucher_details.debit', '>', 0)
                ->where(function($q) {
                    $q->whereNull('accounts.account_code')
                      ->orWhereNotIn('accounts.account_code', ['DISC-EXP', 'TAX-REC', 'AR', 'AP', 'SALES', 'PURCHASE', 'PUR-EXP', 'GEN-EXP']);
                })
                ->select('voucher_details.voucher_master_id', 'accounts.title')
                ->orderBy('voucher_details.id')
                ->get()
                ->unique('voucher_master_id')
                ->keyBy('voucher_master_id');

            $autoSaleInvNos = [];
            foreach ($receiptList as $rvTmp) {
                if (preg_match('/Auto-Receipt\s+for\s+Sale\s+Invoice\s+#([A-Za-z0-9_-]+)/i', (string) ($rvTmp->remarks ?? ''), $m)) {
                    $autoSaleInvNos[] = $m[1];
                }
            }
            $saleIdByInvNo = (!empty($autoSaleInvNos) && $canEditSale)
                ? DB::table('sales')->whereIn('invoice_no', array_unique($autoSaleInvNos))->pluck('id', 'invoice_no')->all()
                : [];

            foreach ($receiptList as $rv) {
                $pName = '-';
                $pType = '-';
                if (str_contains($rv->party_type ?? '', 'Customer')) {
                    $pName = $customers[$rv->party_id] ?? 'Customer #' . $rv->party_id;
                    $pType = 'Customer';
                } elseif (str_contains($rv->party_type ?? '', 'Vendor')) {
                    $pName = $vendors[$rv->party_id] ?? 'Vendor #' . $rv->party_id;
                    $pType = 'Vendor';
                } elseif (str_contains($rv->party_type ?? '', 'Account')) {
                    $pName = $accountsMap[$rv->party_id] ?? 'Account #' . $rv->party_id;
                    $pType = 'Account';
                }

                $canDelete = $canDeleteReceipt;
                $detailName = isset($receiptAccounts[$rv->id]) ? $receiptAccounts[$rv->id]->title : 'Receipt';
                $rvEditUrl = null;
                if ($canEditReceipt && $this->isEditableReceivePaymentVoucher($rv)) {
                    $rvEditUrl = route('vouchers.receive_payment.edit', $rv->id);
                } elseif ($canEditSale && preg_match('/Auto-Receipt\s+for\s+Sale\s+Invoice\s+#([A-Za-z0-9_-]+)/i', (string) ($rv->remarks ?? ''), $m) && !empty($saleIdByInvNo[$m[1]])) {
                    $rvEditUrl = route('sales.edit', $saleIdByInvNo[$m[1]]);
                }

                $records->push([
                    'id' => $rv->id,
                    'voucher_no' => $rv->voucher_no ?: 'RV-' . $rv->id,
                    'type_label' => 'Payment In',
                    'source' => 'payment_in',
                    'date' => $rv->date ? date('Y-m-d', strtotime($rv->date)) : '-',
                    'party_name' => $pName,
                    'party_type_label' => $pType,
                    'detail' => $detailName,
                    'amount' => (float)$rv->total_amount,
                    'remarks' => $rv->remarks ?: '-',
                    'attachment_url' => !empty($rv->attachment) ? asset('uploads/attachments/' . $rv->attachment) : null,
                    'edit_url' => $rvEditUrl,
                    'print_url' => route('print', $rv->id),
                    'delete_url' => $canDelete ? route('receipt_vouchers.destroy', $rv->id) : null,
                    'delete_method' => 'DELETE',
                    'created_at' => $rv->created_at ?? $rv->date,
                ]);
            }
        }

        // 3. Payment Vouchers (Payment Out)
        if ($type === 'all' || $type === 'payment_out') {
            $pvQuery = DB::table('voucher_masters')->where('voucher_type', 'payment');

            if ($fromDate) {
                $pvQuery->whereDate('date', '>=', $fromDate);
            }
            if ($toDate) {
                $pvQuery->whereDate('date', '<=', $toDate);
            }
            if ($partyType) {
                if ($partyType === 'customer') {
                    $pvQuery->where('party_type', 'like', '%Customer%');
                } elseif ($partyType === 'vendor') {
                    $pvQuery->where('party_type', 'like', '%Vendor%');
                }
            }
            if ($accountId) {
                $matchingMasterIds = DB::table('voucher_details')->where('account_id', $accountId)->pluck('voucher_master_id');
                $pvQuery->whereIn('id', $matchingMasterIds);
            }
            if ($minAmount !== null && $minAmount !== '') {
                $pvQuery->where('total_amount', '>=', (float)$minAmount);
            }
            if ($maxAmount !== null && $maxAmount !== '') {
                $pvQuery->where('total_amount', '<=', (float)$maxAmount);
            }

            $paymentList = $pvQuery->orderBy('id', 'desc')->get();

            $custIds = $paymentList->filter(fn($v) => str_contains($v->party_type ?? '', 'Customer'))->pluck('party_id')->unique();
            $vendIds = $paymentList->filter(fn($v) => str_contains($v->party_type ?? '', 'Vendor'))->pluck('party_id')->unique();
            $accIds = $paymentList->filter(fn($v) => str_contains($v->party_type ?? '', 'Account'))->pluck('party_id')->unique();

            $customers = DB::table('customers')->whereIn('id', $custIds)->pluck('customer_name', 'id');
            $vendors = DB::table('vendors')->whereIn('id', $vendIds)->pluck('name', 'id');
            $accountsMap = DB::table('accounts')->whereIn('id', $accIds)->pluck('title', 'id');

            // Find Cash/Bank Accounts used in Payment Voucher details (where credit > 0)
            $paymentAccounts = DB::table('voucher_details')
                ->join('accounts', 'accounts.id', '=', 'voucher_details.account_id')
                ->whereIn('voucher_details.voucher_master_id', $paymentList->pluck('id'))
                ->where('voucher_details.credit', '>', 0)
                ->where(function($q) {
                    $q->whereNull('accounts.account_code')
                      ->orWhereNotIn('accounts.account_code', ['DISC-INC', 'WHT-PAY', 'AR', 'AP', 'SALES', 'PURCHASE', 'PUR-EXP', 'GEN-EXP']);
                })
                ->select('voucher_details.voucher_master_id', 'accounts.title')
                ->orderBy('voucher_details.id')
                ->get()
                ->unique('voucher_master_id')
                ->keyBy('voucher_master_id');

            $autoPurchInvNos = [];
            foreach ($paymentList as $pvTmp) {
                if (preg_match('/Auto-Payment\s+for\s+Purchase\s+#([A-Za-z0-9_-]+)/i', (string) ($pvTmp->remarks ?? ''), $m)) {
                    $autoPurchInvNos[] = $m[1];
                }
            }
            $purchaseIdByInvNo = (!empty($autoPurchInvNos) && $canEditPurchase)
                ? DB::table('purchases')->whereNull('deleted_at')->whereIn('invoice_no', array_unique($autoPurchInvNos))->pluck('id', 'invoice_no')->all()
                : [];

            foreach ($paymentList as $pv) {
                $pName = '-';
                $pType = '-';
                if (str_contains($pv->party_type ?? '', 'Vendor')) {
                    $pName = $vendors[$pv->party_id] ?? 'Vendor #' . $pv->party_id;
                    $pType = 'Vendor';
                } elseif (str_contains($pv->party_type ?? '', 'Customer')) {
                    $pName = $customers[$pv->party_id] ?? 'Customer #' . $pv->party_id;
                    $pType = 'Customer';
                } elseif (str_contains($pv->party_type ?? '', 'Account')) {
                    $pName = $accountsMap[$pv->party_id] ?? 'Account #' . $pv->party_id;
                    $pType = 'Account';
                }

                $canDelete = $canDeletePayment;
                $detailName = isset($paymentAccounts[$pv->id]) ? $paymentAccounts[$pv->id]->title : 'Payment';
                $pvEditUrl = null;
                if ($canEditPayment && $this->isEditableMakePaymentVoucher($pv)) {
                    $pvEditUrl = route('vouchers.make_payment.edit', $pv->id);
                } elseif ($canEditPurchase && preg_match('/Auto-Payment\s+for\s+Purchase\s+#([A-Za-z0-9_-]+)/i', (string) ($pv->remarks ?? ''), $m) && !empty($purchaseIdByInvNo[$m[1]])) {
                    $pvEditUrl = route('purchase.edit', $purchaseIdByInvNo[$m[1]]);
                }

                $records->push([
                    'id' => $pv->id,
                    'voucher_no' => $pv->voucher_no ?: 'PV-' . $pv->id,
                    'type_label' => 'Payment Out',
                    'source' => 'payment_out',
                    'date' => $pv->date ? date('Y-m-d', strtotime($pv->date)) : '-',
                    'party_name' => $pName,
                    'party_type_label' => $pType,
                    'detail' => $detailName,
                    'amount' => (float)$pv->total_amount,
                    'remarks' => $pv->remarks ?: '-',
                    'attachment_url' => !empty($pv->attachment) ? asset('uploads/attachments/' . $pv->attachment) : null,
                    'edit_url' => $pvEditUrl,
                    'print_url' => route('Paymentprint', $pv->id),
                    'delete_url' => $canDelete ? route('payment_vouchers.destroy', $pv->id) : null,
                    'delete_method' => 'DELETE',
                    'created_at' => $pv->created_at ?? $pv->date,
                ]);
            }
        }

        // 4. Journal Vouchers (Party to Party)
        if ($type === 'all' || $type === 'journal') {
            $jvQuery = \App\Models\VoucherMaster::with('details')->where('voucher_type', 'journal');

            if ($fromDate) {
                $jvQuery->whereDate('date', '>=', $fromDate);
            }
            if ($toDate) {
                $jvQuery->whereDate('date', '<=', $toDate);
            }
            
            $journalList = $jvQuery->orderBy('id', 'desc')->get();

            foreach ($journalList as $jv) {
                $sourceName = '?';
                $destName = '?';

                // Try to extract from details narration
                foreach ($jv->details as $d) {
                    if (str_contains($d->narration, 'Transfer in from')) {
                        $sourceName = trim(str_replace('Transfer in from', '', $d->narration));
                    }
                    if (str_contains($d->narration, 'Transfer out to')) {
                        $destName = trim(str_replace('Transfer out to', '', $d->narration));
                    }
                }
                
                $partyName = ($sourceName !== '?' && $destName !== '?') ? "$sourceName ➔ $destName" : 'Multiple Parties';

                $records->push([
                    'id' => $jv->id,
                    'voucher_no' => $jv->voucher_no ?: 'JV-' . $jv->id,
                    'type_label' => 'Party Transfer',
                    'source' => 'journal',
                    'date' => $jv->date ? $jv->date->format('Y-m-d') : '-',
                    'party_name' => $partyName,
                    'party_type_label' => 'Journal',
                    'detail' => 'Transfer',
                    'amount' => (float)$jv->total_amount,
                    'remarks' => $jv->remarks ?: '-',
                    'attachment_url' => !empty($jv->attachment) ? asset('uploads/attachments/' . $jv->attachment) : null,
                    'print_url' => route('journalprint', $jv->id),
                    'delete_url' => (auth()->user()->can('journal.voucher.delete') || auth()->user()->can('vouchers.create') || auth()->user()->email === 'admin@admin.com') ? route('journal_vouchers.destroy', $jv->id) : null,
                    'delete_method' => 'DELETE',
                    'created_at' => $jv->created_at ?? $jv->date,
                ]);
            }
        }

        // 5. Contra Vouchers (Account to Account Transfer)
        if ($type === 'all' || $type === 'contra' || $type === 'account_transfer') {
            $contraQuery = \App\Models\VoucherMaster::with(['details.account'])->where('voucher_type', 'contra');

            if ($fromDate) {
                $contraQuery->whereDate('date', '>=', $fromDate);
            }
            if ($toDate) {
                $contraQuery->whereDate('date', '<=', $toDate);
            }

            $contraList = $contraQuery->orderBy('id', 'desc')->get();

            foreach ($contraList as $cv) {
                $sourceName = '?';
                $destName = '?';

                foreach ($cv->details as $d) {
                    if ((float)$d->credit > 0) {
                        $sourceName = $d->account->title ?? ('Account #' . $d->account_id);
                    }
                    if ((float)$d->debit > 0) {
                        $destName = $d->account->title ?? ('Account #' . $d->account_id);
                    }
                }

                $pairLabel = ($sourceName !== '?' && $destName !== '?') ? "$sourceName ➔ $destName" : 'Internal Accounts';

                $records->push([
                    'id' => $cv->id,
                    'voucher_no' => $cv->voucher_no ?: 'CV-' . $cv->id,
                    'type_label' => 'Account Transfer',
                    'source' => 'contra',
                    'date' => $cv->date ? $cv->date->format('Y-m-d') : '-',
                    'party_name' => $pairLabel,
                    'party_type_label' => 'Contra',
                    'detail' => 'Transfer',
                    'amount' => (float)$cv->total_amount,
                    'remarks' => $cv->remarks ?: '-',
                    'attachment_url' => !empty($cv->attachment) ? asset('uploads/attachments/' . $cv->attachment) : null,
                    'print_url' => route('journalprint', $cv->id),
                    'delete_url' => (auth()->user()->can('vouchers.create') || auth()->user()->can('journal.voucher.delete') || auth()->user()->email === 'admin@admin.com') ? route('journal_vouchers.destroy', $cv->id) : null,
                    'delete_method' => 'DELETE',
                    'created_at' => $cv->created_at ?? $cv->date,
                ]);
            }
        }

        // Global search filtering
        if (!empty($searchValue)) {
            $records = $records->filter(function($item) use ($searchValue) {
                return str_contains(strtolower($item['voucher_no']), $searchValue)
                    || str_contains(strtolower($item['party_name']), $searchValue)
                    || str_contains(strtolower($item['party_type_label']), $searchValue)
                    || str_contains(strtolower($item['remarks']), $searchValue)
                    || str_contains(strtolower($item['detail']), $searchValue)
                    || str_contains((string)$item['amount'], $searchValue)
                    || str_contains(strtolower($item['date']), $searchValue);
            });
        }

        // Calculate summaries
        $totalAmount = $records->sum('amount');
        $totalExpense = $records->where('source', 'expense')->sum('amount');
        $totalPaymentIn = $records->where('source', 'payment_in')->sum('amount');
        $totalPaymentOut = $records->where('source', 'payment_out')->sum('amount');
        $totalContra = $records->where('source', 'contra')->sum('amount');

        // Sort records by date descending
        $sorted = $records->sortByDesc(function($item) {
            return $item['date'] . ' ' . ($item['created_at'] ?? '');
        })->values();

        $totalCount = $sorted->count();
        $start = (int)$request->input('start', 0);
        $length = (int)$request->input('length', 25);
        if ($length > 0) {
            $pagedData = $sorted->slice($start, $length)->values();
        } else {
            $pagedData = $sorted;
        }

        return response()->json([
            'draw' => (int)$request->input('draw', 1),
            'recordsTotal' => $totalCount,
            'recordsFiltered' => $totalCount,
            'data' => $pagedData,
            'summary' => [
                'total_amount' => $totalAmount,
                'total_expense' => $totalExpense,
                'total_income' => 0,
                'total_payment_in' => $totalPaymentIn,
                'total_payment_out' => $totalPaymentOut,
                'total_contra' => $totalContra,
            ]
        ]);
    }

    public function store_party_to_party(Request $request)
    {
        $request->merge([
            'source_id' => $request->source_type === 'vendor' ? $request->source_id_vend : $request->source_id_cust,
            'dest_id' => $request->dest_type === 'vendor' ? $request->dest_id_vend : $request->dest_id_cust,
        ]);

        $request->validate([
            'entry_date' => 'required|date',
            'source_type' => 'required',
            'source_id' => 'required',
            'dest_type' => 'required',
            'dest_id' => 'required',
            'amount' => 'required|numeric|min:0.01'
        ]);

        \DB::beginTransaction();
        try {
            $amount = (float) $request->amount;
            $balanceService = app(\App\Services\BalanceService::class);
            
            // Map Source
            $sourceAccountId = null;
            $sourceParty = null;
            if ($request->source_type === 'vendor') {
                $sourceAccountId = $balanceService->getAccountsPayableId();
                $sourceParty = \App\Models\Vendor::find($request->source_id);
            } else {
                $sourceAccountId = $balanceService->getAccountsReceivableId();
                $sourceParty = \App\Models\Customer::find($request->source_id);
            }

            // Map Dest
            $destAccountId = null;
            $destParty = null;
            if ($request->dest_type === 'vendor') {
                $destAccountId = $balanceService->getAccountsPayableId();
                $destParty = \App\Models\Vendor::find($request->dest_id);
            } else {
                $destAccountId = $balanceService->getAccountsReceivableId();
                $destParty = \App\Models\Customer::find($request->dest_id);
            }

            if (!$sourceParty || !$destParty) {
                return response()->json(['error' => 'Invalid source or destination party selected.'], 400);
            }

            // Generate Voucher No
            $year = date('Y');
            $last = \App\Models\VoucherMaster::where('voucher_type', 'journal')
                ->where('voucher_no', 'like', "JV-$year-%")
                ->orderBy('id', 'desc')->first();
            $index = $last ? (int) substr($last->voucher_no, -4) + 1 : 1;
            $voucherNo = sprintf("JV-%s-%04d", $year, $index);

            $sourceName = $sourceParty->name ?? $sourceParty->customer_name ?? 'Unknown';
            $destName = $destParty->name ?? $destParty->customer_name ?? 'Unknown';
            $transferDesc = "Transfer: " . $sourceName . " -> " . $destName;

            // 1. Create Header (VoucherMaster)
            $voucher = \App\Models\VoucherMaster::create([
                'voucher_type' => 'journal',
                'voucher_no'   => $voucherNo,
                'date'         => $request->entry_date,
                'status'       => \App\Models\VoucherMaster::STATUS_POSTED,
                'party_type'   => null,
                'party_id'     => null,
                'remarks'      => $request->remarks ?: $transferDesc,
                'created_by'   => auth()->id(),
                'fiscal_year'  => date('Y'),
                'total_amount' => $amount
            ]);

            // 2. Determine Dr/Cr mapping
            // To ensure the journal ALWAYS balances (Total Dr = Total Cr), while respecting user intentions:
            $sourceDebit = 0; $sourceCredit = 0;
            $destDebit = 0; $destCredit = 0;

            if ($request->source_type === 'customer' && $request->dest_type === 'customer') {
                // Cust to Cust: Source decreases (Cr), Dest increases (Dr)
                $sourceCredit = $amount;
                $destDebit = $amount;
            } 
            elseif ($request->source_type === 'vendor' && $request->dest_type === 'vendor') {
                // Vend to Vend: Source decreases (Dr), Dest increases (Cr)
                $sourceDebit = $amount;
                $destCredit = $amount;
            } 
            elseif ($request->source_type === 'customer' && $request->dest_type === 'vendor') {
                // Cust to Vend: Customer decreases (Cr), Vendor decreases (Dr) -> Perfect Offset
                $sourceCredit = $amount;
                $destDebit = $amount;
            } 
            elseif ($request->source_type === 'vendor' && $request->dest_type === 'customer') {
                // Vend to Cust: Vendor increases (Cr), Customer increases (Dr)
                $sourceCredit = $amount;
                $destDebit = $amount;
            }

            $journalService = app(\App\Services\JournalEntryService::class);

            // Dest Entry
            \App\Models\VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id' => $destAccountId,
                'debit' => $destDebit,
                'credit' => $destCredit,
                'narration' => "Transfer in from " . ($sourceParty->name ?? $sourceParty->customer_name)
            ]);
            $journalService->recordEntry(
                $voucher, 
                $destAccountId, 
                $destDebit, 
                $destCredit, 
                "Transfer in from " . ($sourceParty->name ?? $sourceParty->customer_name), 
                $request->entry_date, 
                $destParty
            );

            // Source Entry
            \App\Models\VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id' => $sourceAccountId,
                'debit' => $sourceDebit,
                'credit' => $sourceCredit,
                'narration' => "Transfer out to " . ($destParty->name ?? $destParty->customer_name)
            ]);
            $journalService->recordEntry(
                $voucher, 
                $sourceAccountId, 
                $sourceDebit, 
                $sourceCredit, 
                "Transfer out to " . ($destParty->name ?? $destParty->customer_name), 
                $request->entry_date, 
                $sourceParty
            );

            \DB::commit();
            return response()->json([
                'success' => "Party to Party Transfer (JV) created successfully: $voucherNo",
                'message' => "Transfer of $amount has been recorded.",
                'voucher_id' => $voucher->id
            ]);

        } catch (\Exception $e) {
            \DB::rollBack();
            \Log::error("Party to Party Transfer Error: " . $e->getMessage());
            return response()->json(['error' => 'Failed to create transfer: ' . $e->getMessage()], 500);
        }
    }

    public function store_account_transfer(Request $request)
    {
        $request->validate([
            'entry_date' => 'required|date',
            'source_account_id' => 'required|exists:accounts,id|different:dest_account_id',
            'dest_account_id' => 'required|exists:accounts,id',
            'amount' => 'required|numeric|min:0.01',
            'reference_no' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:500'
        ], [
            'source_account_id.different' => 'Source and Destination accounts must be different.',
            'source_account_id.required' => 'Please select the source account.',
            'dest_account_id.required' => 'Please select the destination account.',
            'amount.min' => 'Transfer amount must be greater than zero.'
        ]);

        \DB::beginTransaction();
        try {
            $amount = (float) $request->amount;
            $sourceAccount = \App\Models\Account::findOrFail($request->source_account_id);
            $destAccount = \App\Models\Account::findOrFail($request->dest_account_id);

            // Generate Voucher No for Contra
            $year = date('Y', strtotime($request->entry_date));
            $last = \App\Models\VoucherMaster::where('voucher_type', \App\Models\VoucherMaster::TYPE_CONTRA)
                ->where('voucher_no', 'like', "CV-$year-%")
                ->orderBy('id', 'desc')->first();
            $index = $last ? (int) substr($last->voucher_no, -4) + 1 : 1;
            $voucherNo = sprintf("CV-%s-%04d", $year, $index);

            $refText = $request->filled('reference_no') ? " (Ref: " . trim($request->reference_no) . ")" : "";
            $transferDesc = "Transfer: {$sourceAccount->title} -> {$destAccount->title}" . $refText;
            $remarks = $request->remarks ? trim($request->remarks) . $refText : $transferDesc;

            // 1. Create Header (VoucherMaster)
            $voucher = \App\Models\VoucherMaster::create([
                'voucher_type' => \App\Models\VoucherMaster::TYPE_CONTRA,
                'voucher_no'   => $voucherNo,
                'date'         => $request->entry_date,
                'status'       => \App\Models\VoucherMaster::STATUS_POSTED,
                'party_type'   => null,
                'party_id'     => null,
                'remarks'      => $remarks,
                'created_by'   => auth()->id(),
                'fiscal_year'  => $year,
                'total_amount' => $amount
            ]);

            $journalService = app(\App\Services\JournalEntryService::class);

            // 2. Destination Entry (Debit: Asset Increases)
            \App\Models\VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id' => $destAccount->id,
                'debit' => $amount,
                'credit' => 0,
                'narration' => "Transfer in from {$sourceAccount->title}" . $refText
            ]);
            $journalService->recordEntry(
                $voucher,
                $destAccount->id,
                $amount,
                0,
                "Transfer in from {$sourceAccount->title}" . $refText,
                $request->entry_date,
                null
            );

            // 3. Source Entry (Credit: Asset Decreases)
            \App\Models\VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id' => $sourceAccount->id,
                'debit' => 0,
                'credit' => $amount,
                'narration' => "Transfer out to {$destAccount->title}" . $refText
            ]);
            $journalService->recordEntry(
                $voucher,
                $sourceAccount->id,
                0,
                $amount,
                "Transfer out to {$destAccount->title}" . $refText,
                $request->entry_date,
                null
            );

            \DB::commit();

            return response()->json([
                'success' => "Account Transfer (Contra) posted successfully: $voucherNo",
                'message' => "Transfer of Rs. " . number_format($amount, 2) . " from {$sourceAccount->title} to {$destAccount->title} recorded successfully.",
                'voucher_id' => $voucher->id,
                'print_url' => route('journalprint', $voucher->id),
                'all_vouchers_url' => route('voucher.history')
            ]);

        } catch (\Exception $e) {
            \DB::rollBack();
            \Log::error("Account Transfer Error: " . $e->getMessage());
            return response()->json(['error' => 'Failed to process account transfer: ' . $e->getMessage()], 500);
        }
    }

    public function destroyJournalVoucher($id)
    {
        \DB::beginTransaction();
        try {
            $voucherMaster = \App\Models\VoucherMaster::where('id', $id)
                ->whereIn('voucher_type', [
                    \App\Models\VoucherMaster::TYPE_JOURNAL,
                    \App\Models\VoucherMaster::TYPE_CONTRA
                ])
                ->first();

            if (!$voucherMaster) {
                if (request()->ajax() || request()->wantsJson()) {
                    return response()->json(['message' => 'Voucher not found.'], 404);
                }
                return back()->with('error', 'Voucher not found.');
            }

            $journalService = app(\App\Services\JournalEntryService::class);
            // Reverses the debit & credit entries and restores account balances in general ledger
            $journalService->reverseEntriesForSource($voucherMaster);

            $voucherMaster->details()->delete();
            $voucherMaster->delete();

            \DB::commit();

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['message' => 'Voucher deleted and accounts balance restored successfully.']);
            }
            return back()->with('success', 'Voucher deleted and accounts balance restored successfully.');

        } catch (\Exception $e) {
            \DB::rollBack();
            \Log::error('Voucher Delete Error: ' . $e->getMessage());
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['message' => 'Failed to delete voucher: ' . $e->getMessage()], 500);
            }
            return back()->with('error', 'Failed to delete voucher: ' . $e->getMessage());
        }
    }

    public function getPartyBalance(Request $request)
    {
        $type = $request->type;
        $id = $request->id;
        $balance = 0;
        
        $balanceService = app(\App\Services\BalanceService::class);
        if ($type === 'customer') {
            $balance = $balanceService->getCustomerBalance($id);
        } elseif ($type === 'vendor') {
            $balance = $balanceService->getVendorBalance($id);
        } elseif ($type === 'account') {
            $account = \App\Models\Account::find($id);
            if ($account) {
                $balance = $account->current_balance ?? 0;
            }
        }
        
        return response()->json(['balance' => $balance]);
    }

    public function journalprint($id)
    {
        \Log::info('Print Journal Voucher Requested. ID: '.$id);
        $voucherV2 = \App\Models\VoucherMaster::with(['details.account'])->findOrFail($id);

        $voucher = (object) [
            'rvid' => $voucherV2->voucher_no,
            'receipt_date' => $voucherV2->date ? $voucherV2->date->format('Y-m-d') : now()->format('Y-m-d'),
            'total_amount' => $voucherV2->total_amount,
            'remarks' => $voucherV2->remarks,
            'type' => 'unknown',
        ];

        $rows = [];
        foreach ($voucherV2->details as $detail) {
            $accTitle  = $detail->account->title ?? '-';
            $accCode   = $detail->account->account_code ?? '-';
            $headName  = $detail->account->accountHead->name ?? '-';
            
            $dr = (float) $detail->debit;
            $cr = (float) $detail->credit;
            $amt = $dr > 0 ? $dr : $cr;
            $drCrLabel = $dr > 0 ? ' (Dr)' : ' (Cr)';

            $rows[] = [
                'narration'    => $detail->narration,
                'reference'    => '-',
                'account_head' => $headName,
                'account_name' => $accTitle . $drCrLabel,
                'account_code' => $accCode,
                'amount'       => $amt,
            ];
        }

        $party = null;
        $previousBalance = 0;
        $voucherTitle = ($voucherV2->voucher_type === \App\Models\VoucherMaster::TYPE_CONTRA)
            ? 'CONTRA VOUCHER (ACCOUNT TRANSFER)'
            : 'JOURNAL VOUCHER';

        return view('admin_panel.vochers.print', compact('voucher', 'rows', 'party', 'previousBalance', 'voucherTitle'));
    }

    /**
     * Dedicated Receive Payment (Invoice Settlement - Splendid ERP Pattern)
     */
    public function receivePayment(Request $request)
    {
        $accounts = $this->getCashBankAccounts();
        $customers = $this->resolveReceivePaymentCustomers();

        $lastRec = DB::table('receipts_vouchers')->latest('id')->first();
        $nextId = $lastRec ? $lastRec->id + 1 : 1;
        $nextRvid = 'RM-' . str_pad($nextId, 6, '0', STR_PAD_LEFT);

        $selectedCustomerId = $request->get('customer_id');
        $isEdit = false;
        $editVoucher = null;
        $editData = null;
        $editAllocations = [];

        return view('admin_panel.vochers.receive_payment', compact(
            'accounts',
            'customers',
            'nextRvid',
            'selectedCustomerId',
            'isEdit',
            'editVoucher',
            'editData',
            'editAllocations'
        ));
    }

    /**
     * Show Edit Form for an Existing Receive Payment Voucher
     */
    public function editReceivePayment($id)
    {
        $voucherMaster = \App\Models\VoucherMaster::where('id', $id)
            ->where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
            ->first();

        $legacyRec = null;
        if (!$voucherMaster) {
            $legacyRec = ReceiptsVoucher::find($id);
        }
        $linked = $this->findLinkedReceiptRecord($voucherMaster, $legacyRec);
        $voucherMaster = $linked['voucherMaster'];
        $legacyRec = $linked['legacyVoucher'];

        if (!$voucherMaster || !$this->isEditableReceivePaymentVoucher($voucherMaster)) {
            return redirect()->route('all_recepit_vochers')
                ->with('error', 'This receipt voucher is auto-generated or not editable from Receive Payment.');
        }

        $editData = $this->extractVoucherEditState($voucherMaster, $legacyRec, 'receipt');
        $accounts = $this->getCashBankAccounts();
        if (!empty($editData['account_id']) && !$accounts->contains('id', (int) $editData['account_id'])) {
            $extraAccount = DB::table('accounts')->where('id', (int) $editData['account_id'])->first();
            if ($extraAccount) {
                $accounts->push($extraAccount);
            }
        }

        $customers = $this->resolveReceivePaymentCustomers(
            (int) $voucherMaster->party_id,
            (float) $editData['total_settlement']
        );

        $isEdit = true;
        $editVoucher = $voucherMaster;
        $nextRvid = $legacyRec->rvid ?? $voucherMaster->voucher_no;
        $selectedCustomerId = $voucherMaster->party_id;
        $editAllocations = $editData['allocations'];

        return view('admin_panel.vochers.receive_payment', compact(
            'accounts',
            'customers',
            'nextRvid',
            'selectedCustomerId',
            'isEdit',
            'editVoucher',
            'editData',
            'editAllocations'
        ));
    }

    /**
     * Store Receive Payment with Invoice Settlements (FIFO / Manual)
     */
    public function storeReceivePayment(Request $request)
    {
        $request->validate([
            'customer_id' => 'required',
            'payment_date' => 'required|date',
            'deposit_account_id' => 'nullable',
            'total_amount' => 'nullable|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
        ]);

        DB::beginTransaction();
        try {
            $customerId = (int) $request->customer_id;
            $customer = DB::table('customers')->where('id', $customerId)->first();
            if (!$customer) {
                return response()->json(['success' => false, 'message' => 'Customer not found.'], 404);
            }

            $cashReceived = (float) ($request->total_amount ?? 0);
            $taxAmount = (float) ($request->tax_amount ?? 0);
            $discountAmount = (float) ($request->discount_amount ?? 0);
            $totalSettlement = $cashReceived + $taxAmount + $discountAmount;

            if ($totalSettlement <= 0) {
                return response()->json(['success' => false, 'message' => 'Please enter received cash, tax deduction, or discount amount.'], 422);
            }

            $paymentMode = $request->payment_mode ?: 'Cash';
            $referenceNo = trim((string) ($request->reference_no ?: ''));
            $chequeNo = trim((string) ($request->cheque_no ?: ''));
            $chequeDate = $request->cheque_date ?: '';
            $chequeBank = trim((string) ($request->cheque_bank ?: ''));
            $paymentDate = $request->payment_date;
            $remarks = trim((string) ($request->remarks ?: ''));

            $depositAccount = $this->resolveReceiveDepositAccount($request, $paymentMode, $cashReceived);
            if ($depositAccount instanceof \Illuminate\Http\JsonResponse) {
                DB::rollBack();
                return $depositAccount;
            }

            $primaryRef = ($paymentMode === 'Cheque' && $chequeNo) ? $chequeNo : $referenceNo;

            $lastRec = DB::table('receipts_vouchers')->latest('id')->first();
            $nextId = $lastRec ? $lastRec->id + 1 : 1;
            $rvid = $request->rvid ?: ('RM-' . str_pad($nextId, 6, '0', STR_PAD_LEFT));

            $allocResult = $this->applyReceiveInvoiceAllocations($request->input('allocations', []), $customerId);
            $narrationList = $this->buildReceiveNarration(
                $remarks,
                $cashReceived,
                $taxAmount,
                $discountAmount,
                $totalSettlement,
                $paymentMode,
                $chequeNo,
                $chequeDate,
                $chequeBank,
                $referenceNo,
                $allocResult['settledInvoices']
            );

            $attachmentPath = $this->handleVoucherAttachmentUpload($request, null);

            $recVoucher = \App\Models\ReceiptsVoucher::create([
                'rvid' => $rvid,
                'receipt_date' => $paymentDate,
                'entry_date' => now()->format('Y-m-d'),
                'type' => 'customer',
                'party_id' => $customerId,
                'tel' => $customer->mobile ?? '',
                'remarks' => $narrationList,
                'attachment' => $attachmentPath,
                'narration_id' => json_encode(['Receive Payment - Invoices']),
                'reference_no' => json_encode([$primaryRef]),
                'row_account_head' => json_encode([$depositAccount->head_id ?? 1]),
                'row_account_id' => json_encode([$depositAccount->id ?? 1]),
                'discount_value' => json_encode([$discountAmount]),
                'rate' => json_encode([$cashReceived]),
                'amount' => json_encode([$cashReceived]),
                'tax_amount' => $taxAmount,
                'discount_amount' => $discountAmount,
                'received_amount' => $cashReceived,
                'total_amount' => $totalSettlement,
            ]);

            $balanceService = app(\App\Services\BalanceService::class);
            $v2Lines = $this->buildReceiveVoucherLines(
                $depositAccount,
                $paymentMode,
                $cashReceived,
                $taxAmount,
                $discountAmount,
                $totalSettlement,
                $balanceService
            );

            $v2Master = null;
            if (!empty($v2Lines)) {
                $v2Master = app(\App\Services\VoucherService::class)->createVoucher([
                    'voucher_type' => 'receipt',
                    'date' => $paymentDate,
                    'status' => 'posted',
                    'party_type' => \App\Models\Customer::class,
                    'party_id' => $customerId,
                    'remarks' => $narrationList,
                ], $v2Lines, auth()->id());

                if ($v2Master) {
                    $v2Master->tax_amount = $taxAmount;
                    $v2Master->discount_amount = $discountAmount;
                    $v2Master->net_amount = $cashReceived;
                    if ($attachmentPath) {
                        $v2Master->attachment = $attachmentPath;
                    }
                    $v2Master->save();
                }
            }

            $prevBal = $balanceService->getCustomerBalance($customerId);
            \App\Models\CustomerLedger::create([
                'customer_id'      => $customerId,
                'admin_or_user_id' => auth()->id(),
                'previous_balance' => $prevBal + $totalSettlement,
                'opening_balance'  => 0,
                'closing_balance'  => $prevBal,
                'description'      => "Receive Payment {$rvid}" . ($v2Master ? " ({$v2Master->voucher_no})" : '') . ": " . $narrationList,
            ]);

            \App\Models\Customer::where('id', $customerId)->update([
                'previous_balance' => $prevBal
            ]);

            if ($paymentMode === 'Cheque') {
                \App\Models\Cheque::create([
                    'type' => 'inward',
                    'voucher_type' => 'receipt_voucher',
                    'voucher_id' => $recVoucher->id,
                    'voucher_master_id' => $v2Master ? $v2Master->id : null,
                    'party_type' => 'customer',
                    'party_id' => $customerId,
                    'cheque_no' => $chequeNo,
                    'cheque_date' => $chequeDate,
                    'issue_date' => $paymentDate,
                    'amount' => $cashReceived,
                    'bank_name' => $chequeBank,
                    'status' => 'pending',
                    'alert_days_before' => 1,
                    'created_by' => auth()->id(),
                ]);
            }

            DB::commit();

            $targetPrintId = $v2Master ? $v2Master->id : $recVoucher->id;

            return response()->json([
                'success' => true,
                'message' => 'Payment received & settled successfully!',
                'voucher_id' => $targetPrintId,
                'print_url' => route('print', $targetPrintId),
                'all_vouchers_url' => route('all_recepit_vochers'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Receive Payment Error: ' . $e->getMessage() . ' Trace: ' . $e->getTraceAsString());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Update an Existing Receive Payment Voucher cleanly (reverses old GL/allocations/ledger and reposts).
     */
    public function updateReceivePayment(Request $request, $id)
    {
        $request->validate([
            'customer_id' => 'required',
            'payment_date' => 'required|date',
            'deposit_account_id' => 'nullable',
            'total_amount' => 'nullable|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
        ]);

        DB::beginTransaction();
        try {
            $voucherMaster = \App\Models\VoucherMaster::where('id', $id)
                ->where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
                ->lockForUpdate()
                ->first();

            if (!$voucherMaster || !$this->isEditableReceivePaymentVoucher($voucherMaster)) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Receipt voucher not found or cannot be edited.'], 404);
            }

            $linked = $this->findLinkedReceiptRecord($voucherMaster);
            $legacyRec = $linked['legacyVoucher'];
            $oldPartyId = (int) $voucherMaster->party_id;
            $oldRemarks = (string) ($voucherMaster->remarks ?? '');
            $oldVoucherNo = (string) ($voucherMaster->voucher_no ?? '');
            $oldCreatedAt = $voucherMaster->created_at;

            $existingCheque = \App\Models\Cheque::where('voucher_master_id', $voucherMaster->id)->first();
            if (!$existingCheque && $legacyRec) {
                $existingCheque = \App\Models\Cheque::where('voucher_type', 'receipt_voucher')
                    ->where('voucher_id', $legacyRec->id)
                    ->first();
            }

            $customerId = (int) $request->customer_id;
            $customer = DB::table('customers')->where('id', $customerId)->first();
            if (!$customer) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Customer not found.'], 404);
            }

            $cashReceived = (float) ($request->total_amount ?? 0);
            $taxAmount = (float) ($request->tax_amount ?? 0);
            $discountAmount = (float) ($request->discount_amount ?? 0);
            $totalSettlement = $cashReceived + $taxAmount + $discountAmount;

            if ($totalSettlement <= 0) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Please enter received cash, tax deduction, or discount amount.'], 422);
            }

            $paymentMode = $request->payment_mode ?: 'Cash';
            $referenceNo = trim((string) ($request->reference_no ?: ''));
            $chequeNo = trim((string) ($request->cheque_no ?: ''));
            $chequeDate = $request->cheque_date ?: '';
            $chequeBank = trim((string) ($request->cheque_bank ?: ''));
            $paymentDate = $request->payment_date;
            $remarks = trim((string) ($request->remarks ?: ''));

            if ($existingCheque && $existingCheque->status !== 'pending') {
                if ($paymentMode !== 'Cheque' || abs($cashReceived - (float) $existingCheque->amount) > 0.01) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => "Yeh cheque already {$existingCheque->status} ho chuka hai. Cleared/bounced cheque ka payment mode ya cash amount direct edit nahi kiya ja sakta.",
                    ], 422);
                }
            }

            $depositAccount = $this->resolveReceiveDepositAccount($request, $paymentMode, $cashReceived);
            if ($depositAccount instanceof \Illuminate\Http\JsonResponse) {
                DB::rollBack();
                return $depositAccount;
            }

            // STEP 1: Reverse old invoice allocations (sales.cash)
            $oldAllocMap = $this->parseSettledAllocationsFromRemarks($oldRemarks, 'customer', $oldPartyId);
            foreach ($oldAllocMap as $saleKey => $oldAmt) {
                if (str_starts_with((string) $saleKey, 'ob_') || $oldAmt <= 0) {
                    continue;
                }
                $oldSale = \App\Models\Sale::find($saleKey);
                if ($oldSale) {
                    $oldSale->cash = max(0, (float) ($oldSale->cash ?? 0) - (float) $oldAmt);
                    $oldSale->save();
                }
            }

            // Reverse any legacy journal entries attached directly to ReceiptsVoucher if present
            if ($legacyRec) {
                app(\App\Services\JournalEntryService::class)->reverseEntriesForSource($legacyRec);
            }

            // STEP 2: Apply new invoice allocations
            $allocResult = $this->applyReceiveInvoiceAllocations($request->input('allocations', []), $customerId);
            $rvid = $legacyRec->rvid ?? $voucherMaster->voucher_no;
            $primaryRef = ($paymentMode === 'Cheque' && $chequeNo) ? $chequeNo : $referenceNo;

            $narrationList = $this->buildReceiveNarration(
                $remarks,
                $cashReceived,
                $taxAmount,
                $discountAmount,
                $totalSettlement,
                $paymentMode,
                $chequeNo,
                $chequeDate,
                $chequeBank,
                $referenceNo,
                $allocResult['settledInvoices']
            );

            $attachmentPath = $this->handleVoucherAttachmentUpload($request, $voucherMaster->attachment);

            // STEP 3: Update or create legacy ReceiptsVoucher record
            $legacyPayload = [
                'receipt_date' => $paymentDate,
                'type' => 'customer',
                'party_id' => $customerId,
                'tel' => $customer->mobile ?? '',
                'remarks' => $narrationList,
                'attachment' => $attachmentPath,
                'narration_id' => json_encode(['Receive Payment - Invoices']),
                'reference_no' => json_encode([$primaryRef]),
                'row_account_head' => json_encode([$depositAccount->head_id ?? 1]),
                'row_account_id' => json_encode([$depositAccount->id ?? 1]),
                'discount_value' => json_encode([$discountAmount]),
                'rate' => json_encode([$cashReceived]),
                'amount' => json_encode([$cashReceived]),
                'tax_amount' => $taxAmount,
                'discount_amount' => $discountAmount,
                'received_amount' => $cashReceived,
                'total_amount' => $totalSettlement,
            ];

            if ($legacyRec) {
                $legacyRec->update($legacyPayload);
            } else {
                $lastRec = DB::table('receipts_vouchers')->latest('id')->first();
                $nextId = $lastRec ? $lastRec->id + 1 : 1;
                $rvid = 'RM-' . str_pad($nextId, 6, '0', STR_PAD_LEFT);
                $legacyRec = \App\Models\ReceiptsVoucher::create(array_merge($legacyPayload, [
                    'rvid' => $rvid,
                    'entry_date' => $voucherMaster->created_at ? $voucherMaster->created_at->format('Y-m-d') : now()->format('Y-m-d'),
                ]));
            }

            // STEP 4: Update VoucherMaster + reverse/repost VoucherDetails & JournalEntries
            $balanceService = app(\App\Services\BalanceService::class);
            $v2Lines = $this->buildReceiveVoucherLines(
                $depositAccount,
                $paymentMode,
                $cashReceived,
                $taxAmount,
                $discountAmount,
                $totalSettlement,
                $balanceService
            );

            app(\App\Services\VoucherService::class)->updateAndRepostVoucher($voucherMaster, [
                'date' => $paymentDate,
                'status' => \App\Models\VoucherMaster::STATUS_POSTED,
                'party_type' => \App\Models\Customer::class,
                'party_id' => $customerId,
                'remarks' => $narrationList,
                'tax_amount' => $taxAmount,
                'discount_amount' => $discountAmount,
                'net_amount' => $cashReceived,
                'attachment' => $attachmentPath,
            ], $v2Lines);

            // STEP 5: Sync CustomerLedger & Customer.previous_balance (both old & new customer if changed)
            $newCustomerBalance = $balanceService->getCustomerBalance($customerId);
            $ledgerDesc = "Receive Payment {$rvid} ({$oldVoucherNo}): " . $narrationList;

            $matchingOldLedger = null;
            if ($oldPartyId) {
                $matchingOldLedger = \App\Models\CustomerLedger::where('customer_id', $oldPartyId)
                    ->where(function ($q) use ($rvid, $oldVoucherNo, $oldRemarks) {
                        if ($oldVoucherNo) {
                            $q->where('description', 'like', "%{$oldVoucherNo}%");
                        }
                        if ($rvid) {
                            $q->orWhere('description', 'like', "%{$rvid}%");
                        }
                        if ($oldRemarks !== '') {
                            $q->orWhere('description', 'like', '%' . $oldRemarks . '%');
                        }
                    })
                    ->orderByDesc('id')
                    ->first();
            }

            if ($matchingOldLedger && $oldPartyId === $customerId) {
                $matchingOldLedger->update([
                    'admin_or_user_id' => auth()->id(),
                    'previous_balance' => $newCustomerBalance + $totalSettlement,
                    'closing_balance' => $newCustomerBalance,
                    'description' => $ledgerDesc,
                ]);
            } else {
                if ($matchingOldLedger) {
                    $matchingOldLedger->delete();
                }
                \App\Models\CustomerLedger::create([
                    'customer_id'      => $customerId,
                    'admin_or_user_id' => auth()->id(),
                    'previous_balance' => $newCustomerBalance + $totalSettlement,
                    'opening_balance'  => 0,
                    'closing_balance'  => $newCustomerBalance,
                    'description'      => $ledgerDesc,
                    'created_at'       => $oldCreatedAt ?? now(),
                ]);
            }

            \App\Models\Customer::where('id', $customerId)->update([
                'previous_balance' => $newCustomerBalance,
            ]);
            if ($oldPartyId && $oldPartyId !== $customerId) {
                \App\Models\Customer::where('id', $oldPartyId)->update([
                    'previous_balance' => $balanceService->getCustomerBalance($oldPartyId),
                ]);
            }

            // STEP 6: Sync Inward Cheque record
            if ($paymentMode === 'Cheque') {
                $chequeData = [
                    'voucher_type' => 'receipt_voucher',
                    'voucher_id' => $legacyRec->id,
                    'voucher_master_id' => $voucherMaster->id,
                    'party_type' => 'customer',
                    'party_id' => $customerId,
                    'cheque_no' => $chequeNo,
                    'cheque_date' => $chequeDate,
                    'issue_date' => $paymentDate,
                    'amount' => $cashReceived,
                    'bank_name' => $chequeBank,
                ];
                if ($existingCheque) {
                    $existingCheque->update($chequeData);
                } else {
                    \App\Models\Cheque::create(array_merge($chequeData, [
                        'type' => 'inward',
                        'status' => 'pending',
                        'alert_days_before' => 1,
                        'created_by' => auth()->id(),
                    ]));
                }
            } elseif ($existingCheque && $existingCheque->status === 'pending') {
                $existingCheque->delete();
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Receipt voucher updated successfully!',
                'voucher_id' => $voucherMaster->id,
                'print_url' => route('print', $voucherMaster->id),
                'all_vouchers_url' => route('all_recepit_vochers'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Update Receive Payment Error: ' . $e->getMessage() . ' Trace: ' . $e->getTraceAsString());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Compare unpaid customer invoices or vendor bills chronologically by bill date, then ID.
     */
    private function compareChronologicalBills(array $a, array $b): int
    {
        $dateCmp = strcmp((string) ($a['date'] ?? ''), (string) ($b['date'] ?? ''));
        if ($dateCmp !== 0) {
            return $dateCmp;
        }
        return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
    }

    public function getCustomerUnpaidInvoices($customerId, Request $request)
    {
        try {
            $customer = DB::table('customers')->where('id', $customerId)->first();
            if (!$customer) {
                return response()->json(['success' => false, 'message' => 'Customer not found.'], 404);
            }

            $oldAllocMap = [];
            $oldTotalSettlement = 0.0;
            $excludeVoucherId = (int) $request->get('exclude_voucher_id', 0);
            if ($excludeVoucherId > 0) {
                $editVm = \App\Models\VoucherMaster::where('id', $excludeVoucherId)
                    ->where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
                    ->first();
                if ($editVm && (int) $editVm->party_id === (int) $customerId) {
                    $oldAllocMap = $this->parseSettledAllocationsFromRemarks($editVm->remarks, 'customer', (int) $customerId);
                    $oldTotalSettlement = (float) $editVm->total_amount;
                }
            }

            $sales = \App\Models\Sale::with('returns')
                ->where('customer_id', $customerId)
                ->where(function ($q) {
                    $q->whereNull('sale_type')->orWhereNotIn('sale_type', ['quotation', 'sales_order']);
                })
                ->orderBy('id', 'asc')
                ->get();

            $invoices = [];
            $totalSalesDue = 0;

            foreach ($sales as $sale) {
                $hasNetOrReturn = ($sale->total_net > 0 || $sale->returned_amount > 0);
                $totalNet = $hasNetOrReturn ? $sale->effective_net : (float) ($sale->total_bill_amount ?? 0);
                $rawPaid = $sale->net_paid;
                $creditBack = (float) ($oldAllocMap[(string) $sale->id] ?? 0);

                $paid = max(0, $rawPaid - $creditBack);
                $rawDue = max(0, $totalNet - $rawPaid);
                $due = max(0, min($totalNet, $rawDue + $creditBack));

                if ($due > 0.01) {
                    $createdAt = $sale->created_at ? \Carbon\Carbon::parse($sale->created_at) : null;
                    $invDate = $createdAt ? $createdAt->format('Y-m-d') : ($sale->sale_date ?? '-');
                    $dueDate = !empty($sale->due_date)
                        ? \Carbon\Carbon::parse($sale->due_date)->format('Y-m-d')
                        : ($createdAt ? $createdAt->copy()->addDays(15)->format('Y-m-d') : '-');
                    $daysOld = $createdAt ? (int) $createdAt->diffInDays(now()) : 0;

                    $invoices[] = [
                        'id' => $sale->id,
                        'invoice_no' => $sale->invoice_no ?: ('INV-' . str_pad($sale->id, 4, '0', STR_PAD_LEFT)),
                        'date' => $invDate,
                        'due_date' => $dueDate,
                        'days_old' => $daysOld,
                        'total_net' => number_format($totalNet, 2, '.', ''),
                        'paid' => number_format($paid, 2, '.', ''),
                        'due' => number_format($due, 2, '.', ''),
                        'raw_total' => round($totalNet, 2),
                        'raw_paid' => round($paid, 2),
                        'raw_due' => round($due, 2),
                    ];
                    $totalSalesDue += $due;
                }
            }

            usort($invoices, [$this, 'compareChronologicalBills']);

            $balanceService = app(\App\Services\BalanceService::class);
            $totalLedgerBalance = $balanceService->getCustomerBalance($customerId) + $oldTotalSettlement;

            $oldObAlloc = (float) ($oldAllocMap['ob_' . $customerId] ?? 0);
            $obDue = max(0, $totalLedgerBalance - $totalSalesDue);
            if ($oldObAlloc > $obDue) {
                $obDue = $oldObAlloc;
            }

            if ($obDue > 0.01 || (count($invoices) === 0 && $totalLedgerBalance > 0.01)) {
                $balanceToShow = ($obDue > 0.01) ? $obDue : $totalLedgerBalance;
                $obDate = $customer->created_at ? \Carbon\Carbon::parse($customer->created_at)->format('Y-m-d') : now()->format('Y-m-d');
                array_unshift($invoices, [
                    'id' => 'ob_' . $customer->id,
                    'invoice_no' => 'OB-' . str_pad($customer->id, 5, '0', STR_PAD_LEFT) . ' (Opening / Prior Due)',
                    'date' => $obDate,
                    'due_date' => '-',
                    'days_old' => 0,
                    'total_net' => number_format($balanceToShow, 2, '.', ''),
                    'paid' => number_format(0, 2, '.', ''),
                    'due' => number_format($balanceToShow, 2, '.', ''),
                    'raw_total' => round($balanceToShow, 2),
                    'raw_paid' => 0,
                    'raw_due' => round($balanceToShow, 2),
                ]);
            }

            return response()->json([
                'success' => true,
                'invoices' => $invoices,
                'customer_balance' => $totalLedgerBalance
            ]);
        } catch (\Exception $e) {
            \Log::error('getCustomerUnpaidInvoices error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Dedicated Make Payment (Vendor Bill Settlement - Splendid ERP Pattern)
     */
    public function makePayment(Request $request)
    {
        $accounts = $this->getCashBankAccounts();
        $vendors = $this->resolveMakePaymentVendors();

        $lastPay = DB::table('payment_vouchers')->latest('id')->first();
        $nextId = $lastPay ? $lastPay->id + 1 : 1;
        $nextPvid = 'PM-' . str_pad($nextId, 6, '0', STR_PAD_LEFT);

        $selectedVendorId = $request->get('vendor_id');
        $isEdit = false;
        $editVoucher = null;
        $editData = null;
        $editAllocations = [];

        return view('admin_panel.vochers.make_payment', compact(
            'accounts',
            'vendors',
            'nextPvid',
            'selectedVendorId',
            'isEdit',
            'editVoucher',
            'editData',
            'editAllocations'
        ));
    }

    /**
     * Show Edit Form for an Existing Make Payment Voucher
     */
    public function editMakePayment($id)
    {
        $voucherMaster = \App\Models\VoucherMaster::where('id', $id)
            ->where('voucher_type', \App\Models\VoucherMaster::TYPE_PAYMENT)
            ->first();

        $legacyPay = null;
        if (!$voucherMaster) {
            $legacyPay = PaymentVoucher::find($id);
        }
        $linked = $this->findLinkedPaymentRecord($voucherMaster, $legacyPay);
        $voucherMaster = $linked['voucherMaster'];
        $legacyPay = $linked['legacyVoucher'];

        if (!$voucherMaster || !$this->isEditableMakePaymentVoucher($voucherMaster)) {
            return redirect()->route('all_Payment_vochers')
                ->with('error', 'This payment voucher is auto-generated or not editable from Make Payment.');
        }

        $editData = $this->extractVoucherEditState($voucherMaster, $legacyPay, 'payment');
        $accounts = $this->getCashBankAccounts();
        if (!empty($editData['account_id']) && !$accounts->contains('id', (int) $editData['account_id'])) {
            $extraAccount = DB::table('accounts')->where('id', (int) $editData['account_id'])->first();
            if ($extraAccount) {
                $accounts->push($extraAccount);
            }
        }

        $vendors = $this->resolveMakePaymentVendors(
            (int) $voucherMaster->party_id,
            (float) $editData['total_settlement']
        );

        $isEdit = true;
        $editVoucher = $voucherMaster;
        $nextPvid = $legacyPay->pvid ?? $voucherMaster->voucher_no;
        $selectedVendorId = $voucherMaster->party_id;
        $editAllocations = $editData['allocations'];

        return view('admin_panel.vochers.make_payment', compact(
            'accounts',
            'vendors',
            'nextPvid',
            'selectedVendorId',
            'isEdit',
            'editVoucher',
            'editData',
            'editAllocations'
        ));
    }

    /**
     * Store Make Payment with Vendor Bill Settlements (Equal / FIFO / Manual)
     */
    public function storeMakePayment(Request $request)
    {
        $request->validate([
            'vendor_id' => 'required',
            'payment_date' => 'required|date',
            'paid_from_account_id' => 'nullable',
            'total_amount' => 'nullable|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
        ]);

        DB::beginTransaction();
        try {
            $vendorId = (int) $request->vendor_id;
            $vendor = DB::table('vendors')->where('id', $vendorId)->first();
            if (!$vendor) {
                return response()->json(['success' => false, 'message' => 'Vendor not found.'], 404);
            }

            $cashPaid = (float) ($request->total_amount ?? 0);
            $taxAmount = (float) ($request->tax_amount ?? 0);
            $discountAmount = (float) ($request->discount_amount ?? 0);
            $totalSettlement = $cashPaid + $taxAmount + $discountAmount;

            if ($totalSettlement <= 0) {
                return response()->json(['success' => false, 'message' => 'Please enter paid cash, tax deduction, or discount amount.'], 422);
            }

            $paymentMode = $request->payment_mode ?: 'Cash';
            $referenceNo = trim((string) ($request->reference_no ?: ''));
            $chequeNo = trim((string) ($request->cheque_no ?: ''));
            $chequeDate = $request->cheque_date ?: '';
            $chequeBank = trim((string) ($request->cheque_bank ?: ''));
            $paymentDate = $request->payment_date;
            $remarks = trim((string) ($request->remarks ?: ''));

            $paidFromAccount = $this->resolveMakePaidFromAccount($request, $paymentMode, $cashPaid);
            if ($paidFromAccount instanceof \Illuminate\Http\JsonResponse) {
                DB::rollBack();
                return $paidFromAccount;
            }

            $primaryRef = ($paymentMode === 'Cheque' && $chequeNo) ? $chequeNo : $referenceNo;

            $lastPay = DB::table('payment_vouchers')->latest('id')->first();
            $nextId = $lastPay ? $lastPay->id + 1 : 1;
            $pvid = $request->pvid ?: ('PM-' . str_pad($nextId, 6, '0', STR_PAD_LEFT));

            $allocResult = $this->applyMakeBillAllocations($request->input('allocations', []), $vendorId);
            $narrationList = $this->buildMakeNarration(
                $remarks,
                $cashPaid,
                $taxAmount,
                $discountAmount,
                $totalSettlement,
                $paymentMode,
                $chequeNo,
                $chequeDate,
                $chequeBank,
                $referenceNo,
                $allocResult['settledBills']
            );

            $attachmentPath = $this->handleVoucherAttachmentUpload($request, null);

            $payVoucher = \App\Models\PaymentVoucher::create([
                'pvid' => $pvid,
                'receipt_date' => $paymentDate,
                'entry_date' => now()->format('Y-m-d'),
                'type' => json_encode(['vendor']),
                'party_id' => json_encode([$vendorId]),
                'remarks' => $narrationList,
                'attachment' => $attachmentPath,
                'narration_id' => json_encode(['Pay Bill - Purchase Settlement']),
                'reference_no' => json_encode([$primaryRef]),
                'row_account_head' => $paidFromAccount->head_id ?? 1,
                'row_account_id' => $paidFromAccount->id ?? 1,
                'discount_value' => json_encode([$discountAmount]),
                'rate' => json_encode([$cashPaid]),
                'amount' => json_encode([$cashPaid]),
                'tax_amount' => $taxAmount,
                'discount_amount' => $discountAmount,
                'paid_amount' => $cashPaid,
                'total_amount' => $totalSettlement,
            ]);

            $balanceService = app(\App\Services\BalanceService::class);
            $v2Lines = $this->buildMakeVoucherLines(
                $paidFromAccount,
                $paymentMode,
                $chequeNo,
                $cashPaid,
                $taxAmount,
                $discountAmount,
                $totalSettlement,
                $balanceService
            );

            $v2Master = null;
            if (!empty($v2Lines)) {
                $v2Master = app(\App\Services\VoucherService::class)->createVoucher([
                    'voucher_type' => 'payment',
                    'date' => $paymentDate,
                    'status' => 'posted',
                    'party_type' => \App\Models\Vendor::class,
                    'party_id' => $vendorId,
                    'remarks' => $narrationList,
                ], $v2Lines, auth()->id());

                if ($v2Master) {
                    $v2Master->tax_amount = $taxAmount;
                    $v2Master->discount_amount = $discountAmount;
                    $v2Master->net_amount = $cashPaid;
                    if ($attachmentPath) {
                        $v2Master->attachment = $attachmentPath;
                    }
                    $v2Master->save();
                }
            }

            $closingBal = $this->getLiveVendorClosingBalance($vendorId, $balanceService);
            \App\Models\VendorLedger::create([
                'vendor_id'        => $vendorId,
                'admin_or_user_id' => auth()->id(),
                'previous_balance' => $closingBal + $totalSettlement,
                'opening_balance'  => 0,
                'closing_balance'  => $closingBal,
            ]);

            if ($paymentMode === 'Cheque') {
                $chequeRecord = \App\Models\Cheque::create([
                    'type' => 'outward',
                    'voucher_type' => 'payment_voucher',
                    'voucher_id' => $payVoucher->id,
                    'voucher_master_id' => $v2Master ? $v2Master->id : null,
                    'party_type' => 'vendor',
                    'party_id' => $vendorId,
                    'cheque_no' => $chequeNo,
                    'cheque_date' => $chequeDate,
                    'issue_date' => $paymentDate,
                    'amount' => $cashPaid,
                    'bank_name' => $chequeBank ?: ($paidFromAccount ? $paidFromAccount->title : null),
                    'bank_account_id' => $paidFromAccount ? $paidFromAccount->id : null,
                    'status' => 'pending',
                    'alert_days_before' => (int) ($request->alert_days_before ?? 5),
                    'created_by' => auth()->id(),
                ]);

                if ($chequeDate <= date('Y-m-d')) {
                    try {
                        app(\App\Services\ChequeAlertService::class)->autoDeductOutwardCheque($chequeRecord);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning("Immediate auto-deduct error: " . $e->getMessage());
                    }
                }
            }

            DB::commit();

            $targetPrintId = $v2Master ? $v2Master->id : $payVoucher->id;

            return response()->json([
                'success' => true,
                'message' => 'Payment made & bills settled successfully!',
                'voucher_id' => $targetPrintId,
                'print_url' => route('Paymentprint', $targetPrintId),
                'all_vouchers_url' => route('all_Payment_vochers'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Make Payment Error: ' . $e->getMessage() . ' Trace: ' . $e->getTraceAsString());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Update an Existing Make Payment Voucher cleanly (reverses old GL/allocations/ledger and reposts).
     */
    public function updateMakePayment(Request $request, $id)
    {
        $request->validate([
            'vendor_id' => 'required',
            'payment_date' => 'required|date',
            'paid_from_account_id' => 'nullable',
            'total_amount' => 'nullable|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
        ]);

        DB::beginTransaction();
        try {
            $voucherMaster = \App\Models\VoucherMaster::where('id', $id)
                ->where('voucher_type', \App\Models\VoucherMaster::TYPE_PAYMENT)
                ->lockForUpdate()
                ->first();

            if (!$voucherMaster || !$this->isEditableMakePaymentVoucher($voucherMaster)) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Payment voucher not found or cannot be edited.'], 404);
            }

            $linked = $this->findLinkedPaymentRecord($voucherMaster);
            $legacyPay = $linked['legacyVoucher'];
            $oldPartyId = (int) $voucherMaster->party_id;
            $oldRemarks = (string) ($voucherMaster->remarks ?? '');
            $oldTotalSettlement = (float) $voucherMaster->total_amount;
            $oldCreatedAt = $voucherMaster->created_at;

            $existingCheque = \App\Models\Cheque::where('voucher_master_id', $voucherMaster->id)->first();
            if (!$existingCheque && $legacyPay) {
                $existingCheque = \App\Models\Cheque::where('voucher_type', 'payment_voucher')
                    ->where('voucher_id', $legacyPay->id)
                    ->first();
            }

            $vendorId = (int) $request->vendor_id;
            $vendor = DB::table('vendors')->where('id', $vendorId)->first();
            if (!$vendor) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Vendor not found.'], 404);
            }

            $cashPaid = (float) ($request->total_amount ?? 0);
            $taxAmount = (float) ($request->tax_amount ?? 0);
            $discountAmount = (float) ($request->discount_amount ?? 0);
            $totalSettlement = $cashPaid + $taxAmount + $discountAmount;

            if ($totalSettlement <= 0) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Please enter paid cash, tax deduction, or discount amount.'], 422);
            }

            $paymentMode = $request->payment_mode ?: 'Cash';
            $referenceNo = trim((string) ($request->reference_no ?: ''));
            $chequeNo = trim((string) ($request->cheque_no ?: ''));
            $chequeDate = $request->cheque_date ?: '';
            $chequeBank = trim((string) ($request->cheque_bank ?: ''));
            $paymentDate = $request->payment_date;
            $remarks = trim((string) ($request->remarks ?: ''));

            if ($existingCheque && $existingCheque->status !== 'pending') {
                if ($paymentMode !== 'Cheque'
                    || abs($cashPaid - (float) $existingCheque->amount) > 0.01
                    || ((int) $request->paid_from_account_id !== (int) $existingCheque->bank_account_id)
                ) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => "Yeh cheque already {$existingCheque->status} ho chuka hai. Cleared/bounced cheque ka payment mode, bank account ya cash amount direct edit nahi kiya ja sakta.",
                    ], 422);
                }
            }

            $paidFromAccount = $this->resolveMakePaidFromAccount($request, $paymentMode, $cashPaid);
            if ($paidFromAccount instanceof \Illuminate\Http\JsonResponse) {
                DB::rollBack();
                return $paidFromAccount;
            }

            // STEP 1: Reverse old purchase bill allocations
            $oldAllocMap = $this->parseSettledAllocationsFromRemarks($oldRemarks, 'vendor', $oldPartyId);
            foreach ($oldAllocMap as $purchKey => $oldAmt) {
                if (str_starts_with((string) $purchKey, 'ob_') || $oldAmt <= 0) {
                    continue;
                }
                $oldPurchase = \App\Models\Purchase::find($purchKey);
                if ($oldPurchase) {
                    $newPaid = max(0, (float) ($oldPurchase->paid_amount ?? 0) - (float) $oldAmt);
                    $oldPurchase->paid_amount = $newPaid;
                    $oldPurchase->due_amount = max(0, (float) $oldPurchase->net_amount - $newPaid);
                    $oldPurchase->save();
                }
            }

            // Reverse any legacy journal entries attached directly to PaymentVoucher if present
            if ($legacyPay) {
                app(\App\Services\JournalEntryService::class)->reverseEntriesForSource($legacyPay);
            }

            // STEP 2: Apply new purchase bill allocations
            $allocResult = $this->applyMakeBillAllocations($request->input('allocations', []), $vendorId);
            $pvid = $legacyPay->pvid ?? $voucherMaster->voucher_no;
            $primaryRef = ($paymentMode === 'Cheque' && $chequeNo) ? $chequeNo : $referenceNo;

            $narrationList = $this->buildMakeNarration(
                $remarks,
                $cashPaid,
                $taxAmount,
                $discountAmount,
                $totalSettlement,
                $paymentMode,
                $chequeNo,
                $chequeDate,
                $chequeBank,
                $referenceNo,
                $allocResult['settledBills']
            );

            $attachmentPath = $this->handleVoucherAttachmentUpload($request, $voucherMaster->attachment);

            // STEP 3: Update or create legacy PaymentVoucher record
            $legacyPayload = [
                'receipt_date' => $paymentDate,
                'type' => json_encode(['vendor']),
                'party_id' => json_encode([$vendorId]),
                'remarks' => $narrationList,
                'attachment' => $attachmentPath,
                'narration_id' => json_encode(['Pay Bill - Purchase Settlement']),
                'reference_no' => json_encode([$primaryRef]),
                'row_account_head' => $paidFromAccount->head_id ?? 1,
                'row_account_id' => $paidFromAccount->id ?? 1,
                'discount_value' => json_encode([$discountAmount]),
                'rate' => json_encode([$cashPaid]),
                'amount' => json_encode([$cashPaid]),
                'tax_amount' => $taxAmount,
                'discount_amount' => $discountAmount,
                'paid_amount' => $cashPaid,
                'total_amount' => $totalSettlement,
            ];

            if ($legacyPay) {
                $legacyPay->update($legacyPayload);
            } else {
                $lastPay = DB::table('payment_vouchers')->latest('id')->first();
                $nextId = $lastPay ? $lastPay->id + 1 : 1;
                $pvid = 'PM-' . str_pad($nextId, 6, '0', STR_PAD_LEFT);
                $legacyPay = \App\Models\PaymentVoucher::create(array_merge($legacyPayload, [
                    'pvid' => $pvid,
                    'entry_date' => $voucherMaster->created_at ? $voucherMaster->created_at->format('Y-m-d') : now()->format('Y-m-d'),
                ]));
            }

            // STEP 4: Update VoucherMaster + reverse/repost VoucherDetails & JournalEntries
            $balanceService = app(\App\Services\BalanceService::class);
            $v2Lines = $this->buildMakeVoucherLines(
                $paidFromAccount,
                $paymentMode,
                $chequeNo,
                $cashPaid,
                $taxAmount,
                $discountAmount,
                $totalSettlement,
                $balanceService
            );

            app(\App\Services\VoucherService::class)->updateAndRepostVoucher($voucherMaster, [
                'date' => $paymentDate,
                'status' => \App\Models\VoucherMaster::STATUS_POSTED,
                'party_type' => \App\Models\Vendor::class,
                'party_id' => $vendorId,
                'remarks' => $narrationList,
                'tax_amount' => $taxAmount,
                'discount_amount' => $discountAmount,
                'net_amount' => $cashPaid,
                'attachment' => $attachmentPath,
            ], $v2Lines);

            // STEP 5: Sync VendorLedger snapshot
            $newClosingBal = $this->getLiveVendorClosingBalance($vendorId, $balanceService);
            $matchingOldVendorLedger = null;
            if ($oldPartyId && $oldCreatedAt) {
                $winStart = $oldCreatedAt->copy()->subSeconds(5)->format('Y-m-d H:i:s');
                $winEnd = $oldCreatedAt->copy()->addSeconds(5)->format('Y-m-d H:i:s');
                $matchingOldVendorLedger = \App\Models\VendorLedger::where('vendor_id', $oldPartyId)
                    ->whereBetween('created_at', [$winStart, $winEnd])
                    ->whereRaw('ABS((previous_balance - closing_balance) - ?) < 0.05', [$oldTotalSettlement])
                    ->orderByDesc('id')
                    ->first();
            }

            if ($matchingOldVendorLedger && $oldPartyId === $vendorId) {
                $matchingOldVendorLedger->update([
                    'admin_or_user_id' => auth()->id(),
                    'previous_balance' => $newClosingBal + $totalSettlement,
                    'closing_balance' => $newClosingBal,
                ]);
            } else {
                if ($matchingOldVendorLedger) {
                    $matchingOldVendorLedger->delete();
                }
                \App\Models\VendorLedger::create([
                    'vendor_id'        => $vendorId,
                    'admin_or_user_id' => auth()->id(),
                    'previous_balance' => $newClosingBal + $totalSettlement,
                    'opening_balance'  => 0,
                    'closing_balance'  => $newClosingBal,
                    'created_at'       => $oldCreatedAt ?? now(),
                ]);
            }

            // STEP 6: Sync Outward Cheque record
            if ($paymentMode === 'Cheque') {
                $chequeData = [
                    'voucher_type' => 'payment_voucher',
                    'voucher_id' => $legacyPay->id,
                    'voucher_master_id' => $voucherMaster->id,
                    'party_type' => 'vendor',
                    'party_id' => $vendorId,
                    'cheque_no' => $chequeNo,
                    'cheque_date' => $chequeDate,
                    'issue_date' => $paymentDate,
                    'amount' => $cashPaid,
                    'bank_name' => $chequeBank ?: ($paidFromAccount ? $paidFromAccount->title : null),
                    'bank_account_id' => $paidFromAccount ? $paidFromAccount->id : null,
                    'alert_days_before' => (int) ($request->alert_days_before ?? 5),
                ];

                if ($existingCheque) {
                    $existingCheque->update($chequeData);
                    $chequeRecord = $existingCheque;
                } else {
                    $chequeRecord = \App\Models\Cheque::create(array_merge($chequeData, [
                        'type' => 'outward',
                        'status' => 'pending',
                        'created_by' => auth()->id(),
                    ]));
                }

                if ($chequeRecord->status === 'pending' && $chequeDate <= date('Y-m-d')) {
                    try {
                        app(\App\Services\ChequeAlertService::class)->autoDeductOutwardCheque($chequeRecord);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning("Immediate auto-deduct error on edit: " . $e->getMessage());
                    }
                }
            } elseif ($existingCheque && $existingCheque->status === 'pending') {
                $existingCheque->delete();
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Payment voucher updated successfully!',
                'voucher_id' => $voucherMaster->id,
                'print_url' => route('Paymentprint', $voucherMaster->id),
                'all_vouchers_url' => route('all_Payment_vochers'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Update Make Payment Error: ' . $e->getMessage() . ' Trace: ' . $e->getTraceAsString());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function getVendorUnpaidBills($vendorId, Request $request)
    {
        try {
            $vendor = DB::table('vendors')->where('id', $vendorId)->first();
            if (!$vendor) {
                return response()->json(['success' => false, 'message' => 'Vendor not found.'], 404);
            }

            $oldAllocMap = [];
            $oldTotalSettlement = 0.0;
            $excludeVoucherId = (int) $request->get('exclude_voucher_id', 0);
            if ($excludeVoucherId > 0) {
                $editVm = \App\Models\VoucherMaster::where('id', $excludeVoucherId)
                    ->where('voucher_type', \App\Models\VoucherMaster::TYPE_PAYMENT)
                    ->first();
                if ($editVm && (int) $editVm->party_id === (int) $vendorId) {
                    $oldAllocMap = $this->parseSettledAllocationsFromRemarks($editVm->remarks, 'vendor', (int) $vendorId);
                    $oldTotalSettlement = (float) $editVm->total_amount;
                }
            }

            $purchases = \App\Models\Purchase::where('vendor_id', $vendorId)
                ->whereIn('purchase_type', ['purchase_invoice', 'direct_purchase', 'purchase'])
                ->orderBy('id', 'asc')
                ->get();

            $bills = [];
            $totalPurchasesDue = 0;

            foreach ($purchases as $purchase) {
                $net = (float) $purchase->net_amount;
                $rawPaid = (float) $purchase->paid_amount;
                $rawDue = (float) $purchase->due_amount;

                if ($rawDue <= 0 && ($net - $rawPaid) > 0.01) {
                    $rawDue = max(0, $net - $rawPaid);
                }

                $creditBack = (float) ($oldAllocMap[(string) $purchase->id] ?? 0);
                $paid = max(0, $rawPaid - $creditBack);
                $due = max(0, min($net, $rawDue + $creditBack));

                if ($due > 0.01) {
                    $billNo = $purchase->invoice_no ?: ($purchase->vendor_bill_no ?: ('BILL-' . str_pad($purchase->id, 4, '0', STR_PAD_LEFT)));
                    $purchaseDate = $purchase->purchase_date ? \Carbon\Carbon::parse($purchase->purchase_date) : ($purchase->created_at ? \Carbon\Carbon::parse($purchase->created_at) : null);
                    $dateStr = $purchaseDate ? $purchaseDate->format('Y-m-d') : '-';
                    $dueDateStr = $purchase->due_date ? \Carbon\Carbon::parse($purchase->due_date)->format('Y-m-d') : ($purchaseDate ? $purchaseDate->copy()->addDays(15)->format('Y-m-d') : '-');
                    $daysOld = $purchaseDate ? (int) $purchaseDate->diffInDays(now()) : 0;

                    $bills[] = [
                        'id' => $purchase->id,
                        'bill_no' => $billNo,
                        'date' => $dateStr,
                        'due_date' => $dueDateStr,
                        'days_old' => $daysOld,
                        'total_net' => number_format($net, 2, '.', ''),
                        'paid' => number_format($paid, 2, '.', ''),
                        'due' => number_format($due, 2, '.', ''),
                        'raw_total' => round($net, 2),
                        'raw_paid' => round($paid, 2),
                        'raw_due' => round($due, 2),
                    ];
                    $totalPurchasesDue += $due;
                }
            }

            usort($bills, [$this, 'compareChronologicalBills']);

            $balanceService = app(\App\Services\BalanceService::class);
            $totalLedgerBalance = $this->getLiveVendorClosingBalance((int) $vendorId, $balanceService) + $oldTotalSettlement;

            $oldObAlloc = (float) ($oldAllocMap['ob_' . $vendorId] ?? 0);
            $obDue = max(0, $totalLedgerBalance - $totalPurchasesDue);
            if ($oldObAlloc > $obDue) {
                $obDue = $oldObAlloc;
            }

            if ($obDue > 0.01 || (count($bills) === 0 && $totalLedgerBalance > 0.01)) {
                $balanceToShow = ($obDue > 0.01) ? $obDue : $totalLedgerBalance;
                $obDate = $vendor->created_at ? \Carbon\Carbon::parse($vendor->created_at)->format('Y-m-d') : now()->format('Y-m-d');
                array_unshift($bills, [
                    'id' => 'ob_' . $vendor->id,
                    'bill_no' => 'OB-' . str_pad($vendor->id, 5, '0', STR_PAD_LEFT) . ' (Opening / Prior Due)',
                    'date' => $obDate,
                    'due_date' => '-',
                    'days_old' => 0,
                    'total_net' => number_format($balanceToShow, 2, '.', ''),
                    'paid' => number_format(0, 2, '.', ''),
                    'due' => number_format($balanceToShow, 2, '.', ''),
                    'raw_total' => round($balanceToShow, 2),
                    'raw_paid' => 0,
                    'raw_due' => round($balanceToShow, 2),
                ]);
            }

            return response()->json([
                'success' => true,
                'bills' => $bills,
                'vendor_balance' => $totalLedgerBalance
            ]);
        } catch (\Exception $e) {
            \Log::error('getVendorUnpaidBills error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    // ==================== PRIVATE RECEIVE / MAKE PAYMENT HELPERS ====================

    private function isEditableReceivePaymentVoucher(object $voucherMaster): bool
    {
        if (($voucherMaster->voucher_type ?? '') !== \App\Models\VoucherMaster::TYPE_RECEIPT) {
            return false;
        }
        $remarks = trim((string) ($voucherMaster->remarks ?? ''));
        if (str_starts_with($remarks, 'Auto-Receipt')) {
            return false;
        }
        return str_contains((string) ($voucherMaster->party_type ?? ''), 'Customer') && !empty($voucherMaster->party_id);
    }

    private function isEditableMakePaymentVoucher(object $voucherMaster): bool
    {
        if (($voucherMaster->voucher_type ?? '') !== \App\Models\VoucherMaster::TYPE_PAYMENT) {
            return false;
        }
        $remarks = trim((string) ($voucherMaster->remarks ?? ''));
        if (str_starts_with($remarks, 'Auto-Payment') || str_starts_with($remarks, 'Refund for Return')) {
            return false;
        }
        return str_contains((string) ($voucherMaster->party_type ?? ''), 'Vendor') && !empty($voucherMaster->party_id);
    }

    private function getCashBankAccounts()
    {
        $cashBankHeadIds = DB::table('account_heads')
            ->where(function ($q) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%cash%'])
                  ->orWhereRaw('LOWER(name) LIKE ?', ['%bank%'])
                  ->orWhereRaw('LOWER(name) LIKE ?', ['%cheque%']);
            })
            ->pluck('id');

        return DB::table('accounts')
            ->where('status', 1)
            ->where(function ($q) use ($cashBankHeadIds) {
                $q->whereIn('head_id', $cashBankHeadIds)
                  ->orWhereRaw('LOWER(title) LIKE ?', ['%cash%'])
                  ->orWhereRaw('LOWER(title) LIKE ?', ['%bank%']);
            })
            ->whereNotIn('account_code', ['AR', 'AP', 'SALES', 'PURCHASE', 'GEN-EXP', 'DISC-EXP', 'DISC-INC', 'TAX-REC', 'WHT-PAY', 'CHQ-001', 'CHQ-002'])
            ->orderBy('title')
            ->get();
    }

    private function resolveReceivePaymentCustomers(?int $extraCustomerId = null, float $extraDueBack = 0.0)
    {
        $customers = DB::table('customers')
            ->select('id', 'customer_name', 'mobile', 'opening_balance', 'customer_type')
            ->orderBy('customer_name')
            ->get();

        $balanceService = app(\App\Services\BalanceService::class);
        foreach ($customers as $c) {
            $bal = $balanceService->getCustomerBalance($c->id);
            if ($extraCustomerId && (int) $c->id === $extraCustomerId) {
                $bal += $extraDueBack;
            }
            $c->current_balance = $bal;
        }

        return $customers;
    }

    private function resolveMakePaymentVendors(?int $extraVendorId = null, float $extraDueBack = 0.0)
    {
        $vendors = DB::table('vendors')
            ->select('id', 'name', 'phone', 'opening_balance')
            ->orderBy('name')
            ->get();

        $balanceService = app(\App\Services\BalanceService::class);
        foreach ($vendors as $v) {
            $bal = $this->getLiveVendorClosingBalance((int) $v->id, $balanceService);
            if ($extraVendorId && (int) $v->id === $extraVendorId) {
                $bal += $extraDueBack;
            }
            $v->current_balance = $bal;
        }

        return $vendors;
    }

    private function getLiveVendorClosingBalance(int $vendorId, \App\Services\BalanceService $balanceService): float
    {
        $ledgerData = $balanceService->getVendorLedger($vendorId, '2000-01-01', now()->format('Y-m-d'));
        $bal = (float) ($ledgerData['closing_balance'] ?? 0);
        if ($bal <= 0) {
            $bal = $balanceService->getVendorBalance($vendorId);
        }
        if ($bal <= 0) {
            $latestLedger = DB::table('vendor_ledgers')
                ->where('vendor_id', $vendorId)
                ->orderByDesc('id')
                ->first();
            if ($latestLedger) {
                $bal = (float) $latestLedger->closing_balance;
            } else {
                $bal = (float) (DB::table('vendors')->where('id', $vendorId)->value('opening_balance') ?? 0);
            }
        }
        return $bal;
    }

    private function findLinkedReceiptRecord(?\App\Models\VoucherMaster $vm = null, ?ReceiptsVoucher $rv = null): array
    {
        if ($vm && !$rv) {
            $chq = \App\Models\Cheque::where('voucher_master_id', $vm->id)->where('voucher_type', 'receipt_voucher')->first();
            if ($chq && $chq->voucher_id) {
                $rv = ReceiptsVoucher::find($chq->voucher_id);
            }
            if (!$rv) {
                $rv = ReceiptsVoucher::where('rvid', $vm->voucher_no)
                    ->orWhere('remarks', 'like', "%{$vm->voucher_no}%")
                    ->first();
            }
            if (!$rv && preg_match('/Ref:\s*([^)]+)/', $vm->remarks ?? '', $m)) {
                $rv = ReceiptsVoucher::where('rvid', trim($m[1]))->first();
            }
            if (!$rv && $vm->party_id) {
                $dateStr = $vm->date ? $vm->date->format('Y-m-d') : null;
                $q = ReceiptsVoucher::where('type', 'customer')
                    ->where('party_id', (string) $vm->party_id)
                    ->where('total_amount', $vm->total_amount);
                if ($dateStr) {
                    $q->whereDate('receipt_date', $dateStr);
                }
                if (!empty($vm->remarks)) {
                    $q->where('remarks', $vm->remarks);
                }
                $createdStr = $vm->created_at ? $vm->created_at->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s');
                $rv = $q->orderByRaw('ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC', [$createdStr])->first();
            }
        } elseif ($rv && !$vm) {
            $chq = \App\Models\Cheque::where('voucher_type', 'receipt_voucher')->where('voucher_id', $rv->id)->first();
            if ($chq && $chq->voucher_master_id) {
                $vm = \App\Models\VoucherMaster::find($chq->voucher_master_id);
            }
            if (!$vm) {
                $vm = \App\Models\VoucherMaster::where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
                    ->where(function ($q) use ($rv) {
                        $q->where('voucher_no', $rv->rvid)
                          ->orWhere('remarks', 'like', "%{$rv->rvid}%");
                    })
                    ->first();
            }
            if (!$vm && $rv->party_id) {
                $createdStr = $rv->created_at ? $rv->created_at->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s');
                $vm = \App\Models\VoucherMaster::where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
                    ->where('party_type', \App\Models\Customer::class)
                    ->where('party_id', (int) $rv->party_id)
                    ->whereDate('date', $rv->receipt_date)
                    ->where('total_amount', $rv->total_amount)
                    ->where('remarks', $rv->remarks)
                    ->orderByRaw('ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC', [$createdStr])
                    ->first();
            }
        }

        return ['voucherMaster' => $vm, 'legacyVoucher' => $rv];
    }

    private function findLinkedPaymentRecord(?\App\Models\VoucherMaster $vm = null, ?PaymentVoucher $pv = null): array
    {
        if ($vm && !$pv) {
            $chq = \App\Models\Cheque::where('voucher_master_id', $vm->id)->where('voucher_type', 'payment_voucher')->first();
            if ($chq && $chq->voucher_id) {
                $pv = PaymentVoucher::find($chq->voucher_id);
            }
            if (!$pv) {
                $pv = PaymentVoucher::where('pvid', $vm->voucher_no)
                    ->orWhere('remarks', 'like', "%{$vm->voucher_no}%")
                    ->first();
            }
            if (!$pv && preg_match('/Ref:\s*([^)]+)/', $vm->remarks ?? '', $m)) {
                $pv = PaymentVoucher::where('pvid', trim($m[1]))->first();
            }
            if (!$pv && $vm->party_id) {
                $dateStr = $vm->date ? $vm->date->format('Y-m-d') : null;
                $pid = (string) $vm->party_id;
                $q = PaymentVoucher::where(function ($sub) use ($pid) {
                    $sub->where('party_id', $pid)
                        ->orWhere('party_id', 'like', '%"' . $pid . '"%')
                        ->orWhere('party_id', 'like', '%[' . $pid . ']%');
                })->where('total_amount', $vm->total_amount);
                if ($dateStr) {
                    $q->whereDate('receipt_date', $dateStr);
                }
                if (!empty($vm->remarks)) {
                    $q->where('remarks', $vm->remarks);
                }
                $createdStr = $vm->created_at ? $vm->created_at->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s');
                $pv = $q->orderByRaw('ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC', [$createdStr])->first();
            }
        } elseif ($pv && !$vm) {
            $chq = \App\Models\Cheque::where('voucher_type', 'payment_voucher')->where('voucher_id', $pv->id)->first();
            if ($chq && $chq->voucher_master_id) {
                $vm = \App\Models\VoucherMaster::find($chq->voucher_master_id);
            }
            if (!$vm) {
                $vm = \App\Models\VoucherMaster::where('voucher_type', \App\Models\VoucherMaster::TYPE_PAYMENT)
                    ->where(function ($q) use ($pv) {
                        $q->where('voucher_no', $pv->pvid)
                          ->orWhere('remarks', 'like', "%{$pv->pvid}%");
                    })
                    ->first();
            }
            if (!$vm && $pv->party_id) {
                $decodedIds = json_decode($pv->party_id, true);
                $pid = is_array($decodedIds) ? (int) ($decodedIds[0] ?? 0) : (int) $pv->party_id;
                if ($pid > 0) {
                    $createdStr = $pv->created_at ? $pv->created_at->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s');
                    $vm = \App\Models\VoucherMaster::where('voucher_type', \App\Models\VoucherMaster::TYPE_PAYMENT)
                        ->where('party_type', \App\Models\Vendor::class)
                        ->where('party_id', $pid)
                        ->whereDate('date', $pv->receipt_date)
                        ->where('total_amount', $pv->total_amount)
                        ->where('remarks', $pv->remarks)
                        ->orderByRaw('ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC', [$createdStr])
                        ->first();
                }
            }
        }

        return ['voucherMaster' => $vm, 'legacyVoucher' => $pv];
    }

    private function parseSettledAllocationsFromRemarks(?string $remarks, string $mode, int $partyId): array
    {
        $map = [];
        if (empty($remarks) || $partyId <= 0) {
            return $map;
        }

        $keyword = ($mode === 'vendor') ? 'Bills Settled:' : 'Invoices Settled:';
        $pos = stripos($remarks, $keyword);
        if ($pos === false) {
            return $map;
        }

        $settledSegment = substr($remarks, $pos + strlen($keyword));
        if (preg_match_all('/([^,|]+?)\s*\(PKR\s*([\d,]+\.?\d*)\)/i', $settledSegment, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $label = trim($m[1]);
                $amt = (float) str_replace(',', '', $m[2]);
                if ($amt <= 0 || $label === '') {
                    continue;
                }

                if (stripos($label, 'Opening/Prior Due') !== false) {
                    $key = 'ob_' . $partyId;
                    $map[$key] = ($map[$key] ?? 0) + $amt;
                    continue;
                }

                if ($mode === 'customer') {
                    $sale = \App\Models\Sale::where('customer_id', $partyId)
                        ->where('invoice_no', $label)
                        ->first();
                    if (!$sale && preg_match('/^INV-0*(\d+)$/i', $label, $im)) {
                        $sale = \App\Models\Sale::where('customer_id', $partyId)->find((int) $im[1]);
                    }
                    if ($sale) {
                        $key = (string) $sale->id;
                        $map[$key] = ($map[$key] ?? 0) + $amt;
                    }
                } else {
                    $purchase = \App\Models\Purchase::where('vendor_id', $partyId)
                        ->where(function ($q) use ($label) {
                            $q->where('invoice_no', $label)
                              ->orWhere('vendor_bill_no', $label);
                        })
                        ->first();
                    if (!$purchase && preg_match('/^(?:BILL|PINV)-0*(\d+)$/i', $label, $bm)) {
                        $purchase = \App\Models\Purchase::where('vendor_id', $partyId)->find((int) $bm[1]);
                    }
                    if ($purchase) {
                        $key = (string) $purchase->id;
                        $map[$key] = ($map[$key] ?? 0) + $amt;
                    }
                }
            }
        }

        return $map;
    }

    private function extractCustomRemarksFromVoucher(?string $fullRemarks, string $kind): string
    {
        if (empty($fullRemarks)) {
            return '';
        }

        $parts = array_map('trim', explode('|', $fullRemarks));
        $custom = [];
        $autoPrefixes = [
            'Received: PKR',
            'Paid: PKR',
            'Tax WHT: PKR',
            'Discount: PKR',
            'Total Settle: PKR',
            'Cheque (',
            'Ref:',
            'Invoices Settled:',
            'Bills Settled:',
            'Payment Received from Customer',
            'Payment Made to Vendor',
        ];

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $isAuto = false;
            foreach ($autoPrefixes as $prefix) {
                if (stripos($part, $prefix) === 0) {
                    $isAuto = true;
                    break;
                }
            }
            if (!$isAuto) {
                $custom[] = $part;
            }
        }

        $joined = implode(' | ', $custom);
        return trim((string) preg_replace('/\s*\(Ref:\s*(?:RVID|PVID|RM|PM)-[^)]+\)\s*$/i', '', $joined));
    }

    private function extractVoucherEditState(\App\Models\VoucherMaster $vm, ?object $legacyRecord, string $kind): array
    {
        $vm->loadMissing('details.account.head');
        $remarks = (string) ($vm->remarks ?? '');

        $chequeType = ($kind === 'payment') ? 'payment_voucher' : 'receipt_voucher';
        $cheque = \App\Models\Cheque::where('voucher_master_id', $vm->id)->first();
        if (!$cheque && $legacyRecord) {
            $cheque = \App\Models\Cheque::where('voucher_type', $chequeType)
                ->where('voucher_id', $legacyRecord->id)
                ->first();
        }

        $taxAmount = (float) ($vm->tax_amount ?? 0);
        $discountAmount = (float) ($vm->discount_amount ?? 0);
        $cashAccountId = null;
        $cashDetailAmount = 0.0;
        $isChqDetail = false;

        foreach ($vm->details as $d) {
            $code = strtoupper((string) ($d->account->account_code ?? ''));
            $amt = ($kind === 'payment') ? (float) $d->credit : (float) $d->debit;
            if ($amt <= 0) {
                continue;
            }
            if ($code === 'TAX-REC' || $code === 'WHT-PAY') {
                if ($taxAmount <= 0) {
                    $taxAmount = $amt;
                }
                continue;
            }
            if ($code === 'DISC-EXP' || $code === 'DISC-INC') {
                if ($discountAmount <= 0) {
                    $discountAmount = $amt;
                }
                continue;
            }
            if (in_array($code, ['AR', 'AP', 'SALES', 'PURCHASE', 'GEN-EXP'], true)) {
                continue;
            }
            if ($code === 'CHQ-001' || $code === 'CHQ-002') {
                $isChqDetail = true;
            }
            if ($cashAccountId === null) {
                $cashAccountId = (int) $d->account_id;
            }
            $cashDetailAmount += $amt;
        }

        $totalSettlement = (float) $vm->total_amount;
        $cashAmount = (float) ($vm->net_amount ?? 0);
        if ($cashAmount <= 0 && ($totalSettlement > 0 || $cashDetailAmount > 0)) {
            $cashAmount = $cashDetailAmount > 0 ? $cashDetailAmount : max(0, $totalSettlement - $taxAmount - $discountAmount);
        }

        // Resolve payment mode & account ID
        $hasChequeMarker = $cheque !== null || str_contains($remarks, 'Cheque (') || ($isChqDetail && $cheque === null && $kind === 'receipt');
        $chequeNo = $cheque->cheque_no ?? '';
        $chequeDate = ($cheque && $cheque->cheque_date) ? \Carbon\Carbon::parse($cheque->cheque_date)->format('Y-m-d') : ($vm->date ? $vm->date->format('Y-m-d') : date('Y-m-d'));
        $chequeBank = $cheque->bank_name ?? '';
        $alertDays = $cheque ? (int) ($cheque->alert_days_before ?? 5) : 5;

        if (!$cheque && str_contains($remarks, 'Cheque (')) {
            if (preg_match('/Chq\s*#:\s*([^,)]+)/i', $remarks, $m)) {
                $chequeNo = trim($m[1]);
            }
            if (preg_match('/Date:\s*(\d{4}-\d{2}-\d{2})/i', $remarks, $m)) {
                $chequeDate = trim($m[1]);
            }
            if (preg_match('/Bank:\s*([^)]+)/i', $remarks, $m)) {
                $chequeBank = trim($m[1]);
            }
        }

        $legacyAccId = null;
        if ($legacyRecord && isset($legacyRecord->row_account_id)) {
            $decodedAcc = is_string($legacyRecord->row_account_id) ? json_decode($legacyRecord->row_account_id, true) : $legacyRecord->row_account_id;
            $legacyAccId = is_array($decodedAcc) ? (int) ($decodedAcc[0] ?? 0) : (int) $decodedAcc;
        }

        if ($hasChequeMarker && ($cheque !== null || str_contains($remarks, 'Cheque ('))) {
            $paymentMode = 'Cheque';
            if ($kind === 'payment') {
                $selectedAccountId = ($cheque && $cheque->bank_account_id) ? (int) $cheque->bank_account_id : ($legacyAccId ?: $cashAccountId);
            } else {
                $selectedAccountId = $cashAccountId ?: $legacyAccId;
            }
        } else {
            $selectedAccountId = $cashAccountId ?: $legacyAccId;
            $accObj = $selectedAccountId ? DB::table('accounts')->where('id', $selectedAccountId)->first() : null;
            $headName = ($accObj && $accObj->head_id) ? (string) DB::table('account_heads')->where('id', $accObj->head_id)->value('name') : '';
            $titleStr = strtolower((string) ($accObj->title ?? '') . ' ' . $headName);
            $paymentMode = str_contains($titleStr, 'bank') ? 'Bank' : 'Cash';
        }

        // Extract reference_no
        $referenceNo = '';
        if ($legacyRecord && isset($legacyRecord->reference_no)) {
            $decodedRef = is_string($legacyRecord->reference_no) ? json_decode($legacyRecord->reference_no, true) : $legacyRecord->reference_no;
            $candidateRef = is_array($decodedRef) ? trim((string) ($decodedRef[0] ?? '')) : trim((string) $decodedRef);
            if ($candidateRef !== '' && ($paymentMode !== 'Cheque' || $candidateRef !== $chequeNo)) {
                $referenceNo = $candidateRef;
            }
        }
        if ($referenceNo === '' && preg_match('/(?:^|\|)\s*Ref:\s*([^|]+)/i', $remarks, $rm)) {
            $referenceNo = trim($rm[1]);
        }

        $allocations = $this->parseSettledAllocationsFromRemarks(
            $remarks,
            $kind === 'payment' ? 'vendor' : 'customer',
            (int) $vm->party_id
        );

        return [
            'account_id' => $selectedAccountId,
            'payment_mode' => $paymentMode,
            'payment_date' => $vm->date ? $vm->date->format('Y-m-d') : date('Y-m-d'),
            'reference_no' => $referenceNo,
            'remarks' => $this->extractCustomRemarksFromVoucher($remarks, $kind),
            'cash_amount' => round($cashAmount, 2),
            'tax_amount' => round($taxAmount, 2),
            'discount_amount' => round($discountAmount, 2),
            'total_settlement' => round($totalSettlement, 2),
            'cheque_no' => $chequeNo,
            'cheque_date' => $chequeDate,
            'cheque_bank' => $chequeBank,
            'alert_days_before' => $alertDays,
            'cheque_status' => $cheque->status ?? null,
            'attachment' => $vm->attachment ?? ($legacyRecord->attachment ?? null),
            'allocations' => $allocations,
        ];
    }

    private function resolveReceiveDepositAccount(Request $request, string $paymentMode, float $cashReceived)
    {
        if ($paymentMode === 'Cheque') {
            $depositAccount = !empty($request->deposit_account_id)
                ? DB::table('accounts')->where('id', $request->deposit_account_id)->first()
                : null;

            if (!$depositAccount) {
                $chequeAcc = DB::table('accounts')
                    ->where('account_code', 'CHQ-001')
                    ->orWhereRaw('LOWER(title) LIKE ?', ['%cheques in hand%'])
                    ->first();

                if (!$chequeAcc) {
                    $head = \App\Models\AccountHead::whereRaw('LOWER(name) LIKE ?', ['%bank%'])
                        ->orWhereRaw('LOWER(name) LIKE ?', ['%cash%'])
                        ->orWhereRaw('LOWER(name) LIKE ?', ['%asset%'])
                        ->first();

                    if (!$head) {
                        $head = \App\Models\AccountHead::create([
                            'name' => 'Bank & Cheque Clearing',
                            'opening_balance' => 0
                        ]);
                    }

                    $chequeAccId = DB::table('accounts')->insertGetId([
                        'title' => 'Cheques in Hand',
                        'account_code' => 'CHQ-001',
                        'head_id' => $head->id,
                        'type' => 'Debit',
                        'status' => 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $depositAccount = DB::table('accounts')->where('id', $chequeAccId)->first();
                } else {
                    $depositAccount = $chequeAcc;
                }
            }
            return $depositAccount;
        }

        $depositAccount = !empty($request->deposit_account_id)
            ? DB::table('accounts')->where('id', $request->deposit_account_id)->first()
            : null;

        if (!$depositAccount && $cashReceived > 0) {
            return response()->json(['success' => false, 'message' => 'Please select the Deposit Account (Cash/Bank).'], 422);
        }
        if (!$depositAccount) {
            $depositAccount = DB::table('accounts')->where('status', 1)->first();
        }
        return $depositAccount;
    }

    private function resolveMakePaidFromAccount(Request $request, string $paymentMode, float $cashPaid)
    {
        if ($paymentMode === 'Cheque') {
            if (empty($request->paid_from_account_id)) {
                return response()->json(['success' => false, 'message' => 'Please select the Issuing Bank Account (Checkbook Account).'], 422);
            }
            $paidFromAccount = DB::table('accounts')->where('id', $request->paid_from_account_id)->first();
            if (!$paidFromAccount) {
                return response()->json(['success' => false, 'message' => 'Selected Issuing Bank Account not found.'], 422);
            }
            return $paidFromAccount;
        }

        $paidFromAccount = !empty($request->paid_from_account_id)
            ? DB::table('accounts')->where('id', $request->paid_from_account_id)->first()
            : null;

        if (!$paidFromAccount && $cashPaid > 0) {
            return response()->json(['success' => false, 'message' => 'Please select the Paid From Account (Cash/Bank).'], 422);
        }
        if (!$paidFromAccount) {
            $paidFromAccount = DB::table('accounts')->where('status', 1)->first();
        }
        return $paidFromAccount;
    }

    private function applyReceiveInvoiceAllocations($allocations, int $customerId): array
    {
        $settledInvoices = [];
        $totalAllocated = 0.0;

        if (is_array($allocations)) {
            foreach ($allocations as $saleId => $allocatedAmt) {
                $allocatedAmt = (float) $allocatedAmt;
                if ($allocatedAmt <= 0) {
                    continue;
                }
                if (str_starts_with((string) $saleId, 'ob_')) {
                    $settledInvoices[] = "Opening/Prior Due (PKR " . number_format($allocatedAmt, 2) . ")";
                    $totalAllocated += $allocatedAmt;
                    continue;
                }
                $sale = \App\Models\Sale::find($saleId);
                if ($sale && (int) $sale->customer_id === $customerId) {
                    $sale->cash = (float) ($sale->cash ?? 0) + $allocatedAmt;
                    $sale->save();
                    $invNum = $sale->invoice_no ?: ('INV-' . str_pad($sale->id, 4, '0', STR_PAD_LEFT));
                    $settledInvoices[] = "{$invNum} (PKR " . number_format($allocatedAmt, 2) . ")";
                    $totalAllocated += $allocatedAmt;
                }
            }
        }

        return ['settledInvoices' => $settledInvoices, 'totalAllocated' => $totalAllocated];
    }

    private function applyMakeBillAllocations($allocations, int $vendorId): array
    {
        $settledBills = [];
        $totalAllocated = 0.0;

        if (is_array($allocations)) {
            foreach ($allocations as $purchaseId => $allocatedAmt) {
                $allocatedAmt = (float) $allocatedAmt;
                if ($allocatedAmt <= 0) {
                    continue;
                }
                if (str_starts_with((string) $purchaseId, 'ob_')) {
                    $settledBills[] = "Opening/Prior Due (PKR " . number_format($allocatedAmt, 2) . ")";
                    $totalAllocated += $allocatedAmt;
                    continue;
                }
                $purchase = \App\Models\Purchase::find($purchaseId);
                if ($purchase && (int) $purchase->vendor_id === $vendorId) {
                    $newPaid = (float) ($purchase->paid_amount ?? 0) + $allocatedAmt;
                    $purchase->paid_amount = $newPaid;
                    $purchase->due_amount = max(0, (float) $purchase->net_amount - $newPaid);
                    $purchase->save();

                    $billNum = $purchase->invoice_no ?: ($purchase->vendor_bill_no ?: ('BILL-' . str_pad($purchase->id, 4, '0', STR_PAD_LEFT)));
                    $settledBills[] = "{$billNum} (PKR " . number_format($allocatedAmt, 2) . ")";
                    $totalAllocated += $allocatedAmt;
                }
            }
        }

        return ['settledBills' => $settledBills, 'totalAllocated' => $totalAllocated];
    }

    private function buildReceiveNarration(
        string $remarks,
        float $cashReceived,
        float $taxAmount,
        float $discountAmount,
        float $totalSettlement,
        string $paymentMode,
        string $chequeNo,
        string $chequeDate,
        string $chequeBank,
        string $referenceNo,
        array $settledInvoices
    ): string {
        $chequeInfo = [];
        if ($paymentMode === 'Cheque') {
            if ($chequeNo) $chequeInfo[] = "Chq #: {$chequeNo}";
            if ($chequeDate) $chequeInfo[] = "Date: {$chequeDate}";
            if ($chequeBank) $chequeInfo[] = "Bank: {$chequeBank}";
        }

        $breakdownParts = ["Received: PKR " . number_format($cashReceived, 2)];
        if ($taxAmount > 0) {
            $breakdownParts[] = "Tax WHT: PKR " . number_format($taxAmount, 2);
        }
        if ($discountAmount > 0) {
            $breakdownParts[] = "Discount: PKR " . number_format($discountAmount, 2);
        }
        if ($taxAmount > 0 || $discountAmount > 0) {
            $breakdownParts[] = "Total Settle: PKR " . number_format($totalSettlement, 2);
        }

        $narrationParts = [];
        if ($remarks !== '') {
            $narrationParts[] = $remarks;
        }
        $narrationParts[] = implode(' | ', $breakdownParts);

        if (!empty($chequeInfo)) {
            $narrationParts[] = "Cheque (" . implode(', ', $chequeInfo) . ")";
        } elseif ($referenceNo !== '') {
            $narrationParts[] = "Ref: {$referenceNo}";
        }

        $narrationParts[] = !empty($settledInvoices)
            ? ("Invoices Settled: " . implode(', ', $settledInvoices))
            : "Payment Received from Customer";

        return implode(' | ', $narrationParts);
    }

    private function buildMakeNarration(
        string $remarks,
        float $cashPaid,
        float $taxAmount,
        float $discountAmount,
        float $totalSettlement,
        string $paymentMode,
        string $chequeNo,
        string $chequeDate,
        string $chequeBank,
        string $referenceNo,
        array $settledBills
    ): string {
        $chequeInfo = [];
        if ($paymentMode === 'Cheque') {
            if ($chequeNo) $chequeInfo[] = "Chq #: {$chequeNo}";
            if ($chequeDate) $chequeInfo[] = "Date: {$chequeDate}";
            if ($chequeBank) $chequeInfo[] = "Bank: {$chequeBank}";
        }

        $breakdownParts = ["Paid: PKR " . number_format($cashPaid, 2)];
        if ($taxAmount > 0) {
            $breakdownParts[] = "Tax WHT: PKR " . number_format($taxAmount, 2);
        }
        if ($discountAmount > 0) {
            $breakdownParts[] = "Discount: PKR " . number_format($discountAmount, 2);
        }
        if ($taxAmount > 0 || $discountAmount > 0) {
            $breakdownParts[] = "Total Settle: PKR " . number_format($totalSettlement, 2);
        }

        $narrationParts = [];
        if ($remarks !== '') {
            $narrationParts[] = $remarks;
        }
        $narrationParts[] = implode(' | ', $breakdownParts);

        if (!empty($chequeInfo)) {
            $narrationParts[] = "Cheque (" . implode(', ', $chequeInfo) . ")";
        } elseif ($referenceNo !== '') {
            $narrationParts[] = "Ref: {$referenceNo}";
        }

        $narrationParts[] = !empty($settledBills)
            ? ("Bills Settled: " . implode(', ', $settledBills))
            : "Payment Made to Vendor";

        return implode(' | ', $narrationParts);
    }

    private function buildReceiveVoucherLines(
        ?object $depositAccount,
        string $paymentMode,
        float $cashReceived,
        float $taxAmount,
        float $discountAmount,
        float $totalSettlement,
        \App\Services\BalanceService $balanceService
    ): array {
        $creditAccountId = $balanceService->getAccountsReceivableId();
        if (!$creditAccountId) {
            return [];
        }

        $v2Lines = [];
        if ($cashReceived > 0 && $depositAccount) {
            $v2Lines[] = [
                'account_id' => $depositAccount->id,
                'debit' => $cashReceived,
                'credit' => 0,
                'narration' => "Deposit via {$paymentMode}",
            ];
        }
        if ($taxAmount > 0) {
            $v2Lines[] = [
                'account_id' => $balanceService->getTaxDeductedReceivableAccountId(),
                'debit' => $taxAmount,
                'credit' => 0,
                'narration' => "Tax Deducted (WHT)",
            ];
        }
        if ($discountAmount > 0) {
            $v2Lines[] = [
                'account_id' => $balanceService->getDiscountAllowedAccountId(),
                'debit' => $discountAmount,
                'credit' => 0,
                'narration' => "Discount Allowed",
            ];
        }
        if ($totalSettlement > 0) {
            $v2Lines[] = [
                'account_id' => $creditAccountId,
                'debit' => 0,
                'credit' => $totalSettlement,
                'narration' => "Credit Settlement",
            ];
        }

        return $v2Lines;
    }

    private function buildMakeVoucherLines(
        ?object $paidFromAccount,
        string $paymentMode,
        string $chequeNo,
        float $cashPaid,
        float $taxAmount,
        float $discountAmount,
        float $totalSettlement,
        \App\Services\BalanceService $balanceService
    ): array {
        $debitAccountId = $balanceService->getAccountsPayableId();
        if (!$debitAccountId) {
            return [];
        }

        $v2Lines = [];
        if ($totalSettlement > 0) {
            $v2Lines[] = [
                'account_id' => $debitAccountId,
                'debit' => $totalSettlement,
                'credit' => 0,
                'narration' => "Debit Payable",
            ];
        }

        $creditGlAccountId = $paidFromAccount ? $paidFromAccount->id : null;
        if ($paymentMode === 'Cheque') {
            $chqPayableAccount = DB::table('accounts')->where('account_code', 'CHQ-002')
                ->orWhereRaw('LOWER(title) LIKE ?', ['%cheques payable%'])
                ->first();
            if ($chqPayableAccount) {
                $creditGlAccountId = $chqPayableAccount->id;
            }
        }

        if ($cashPaid > 0 && $creditGlAccountId) {
            $v2Lines[] = [
                'account_id' => $creditGlAccountId,
                'debit' => 0,
                'credit' => $cashPaid,
                'narration' => ($paymentMode === 'Cheque') ? "Cheques Payable (Chq #{$chequeNo})" : "Paid via {$paymentMode}",
            ];
        }
        if ($taxAmount > 0) {
            $v2Lines[] = [
                'account_id' => $balanceService->getTaxWithheldPayableAccountId(),
                'debit' => 0,
                'credit' => $taxAmount,
                'narration' => "Withholding Tax (WHT)",
            ];
        }
        if ($discountAmount > 0) {
            $v2Lines[] = [
                'account_id' => $balanceService->getDiscountReceivedAccountId(),
                'debit' => 0,
                'credit' => $discountAmount,
                'narration' => "Discount Received",
            ];
        }

        return $v2Lines;
    }

    private function handleVoucherAttachmentUpload(Request $request, ?string $existingAttachment): ?string
    {
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $file->move(public_path('uploads/attachments'), $filename);
            return $filename;
        }
        return $existingAttachment;
    }
}

