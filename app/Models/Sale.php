<?php

// app/Models/Sale.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    protected $fillable = [
        'customer_id', 'warehouse_id', 'reference', 'total_amount_Words', 'total_bill_amount',
        'overall_discount_type', 'overall_discount_value',
        'total_extradiscount', 'shipping_charges', 'cutting_charges', 'total_net',
        'returned_amount', 'return_status', 'cash', 'card', 'change', 'change_account_id',
        'advance_adjusted', 'advance_settlement_note',
        'total_items', 'discount_type', 'sale_status', 'invoice_no', 'is_booking',
        'sale_type', 'delivery_status', 'parent_quotation_id', 'attachment', 'comment'
    ];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id', 'id');
    }

    public function customer_relation()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function change_account()
    {
        return $this->belongsTo(Account::class, 'change_account_id', 'id');
    }

    public function product_relation()
    {
        return $this->belongsTo(Product::class, 'product', 'id');
    }

    public function getIsWalkinAttribute()
    {
        return empty($this->customer_id) || !empty($this->walkin_name);
    }

    public static function generateInvoiceNo($prefix = null)
    {
        return \App\Models\InvoiceSeries::generateNextNo($prefix);
    }

    public function items()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function journalEntries()
    {
        return $this->morphMany(JournalEntry::class, 'source');
    }

    public function returns()
    {
        return $this->hasMany(SaleReturn::class, 'sale_id');
    }

    public function deliveryChallans()
    {
        return $this->hasMany(DeliveryChallan::class, 'sale_id');
    }

    public function quotation()
    {
        return $this->belongsTo(Sale::class, 'parent_quotation_id');
    }

    public function recalculateDeliveryStatus()
    {
        $this->load(['items', 'deliveryChallans.items']);

        if ($this->items->isEmpty()) {
            return;
        }

        $allDelivered = true;
        $anyDelivered = false;

        foreach ($this->items as $item) {
            $deliveredQty = \App\Models\DeliveryChallanItem::whereHas('deliveryChallan', function ($q) {
                $q->where('sale_id', $this->id);
            })
            ->where(function ($q) use ($item) {
                $q->where('sale_item_id', $item->id)
                  ->orWhere(function ($q2) use ($item) {
                      $q2->whereNull('sale_item_id')
                         ->where('product_id', $item->product_id);
                  });
            })
            ->sum('delivered_qty');

            $item->delivered_qty = (float) $deliveredQty;
            $item->save();

            $targetQty = (float) ($item->total_pieces > 0 ? $item->total_pieces : $item->qty);

            if (($targetQty - $item->delivered_qty) > 0.0001) {
                $allDelivered = false;
            }

            if ($item->delivered_qty > 0.0001) {
                $anyDelivered = true;
            }
        }

        if ($allDelivered && $anyDelivered) {
            $this->delivery_status = 'delivered';
        } elseif ($anyDelivered) {
            $this->delivery_status = 'partial';
        } else {
            $this->delivery_status = 'pending';
        }

        $this->save();
    }

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) \Illuminate\Support\Str::uuid();
            }
            if (!isset($model->is_synced)) {
                $model->is_synced = 0;
            }
        });
    }

    protected $casts = [
        'advance_adjusted' => 'decimal:2',
        'cash' => 'decimal:2',
        'card' => 'decimal:2',
        'shipping_charges' => 'decimal:2',
        'cutting_charges' => 'decimal:2',
        'total_net' => 'decimal:2',
        'returned_amount' => 'decimal:2',
    ];

    /**
     * Get posted/active SaleReturn records for this sale without triggering N+1 when eager-loaded.
     */
    public function getValidReturns()
    {
        $returns = $this->relationLoaded('returns')
            ? $this->getRelation('returns')
            : $this->returns()->get();

        return $returns->filter(function ($ret) {
            $status = strtolower(trim((string) ($ret->status ?? '')));
            if ($status !== '' && !in_array($status, ['posted', 'approved', 'completed', 'returned'], true)) {
                return false;
            }
            if (!empty($ret->return_status) && !in_array(strtolower(trim((string) $ret->return_status)), ['approved', 'completed'], true)) {
                return false;
            }
            return true;
        });
    }

    /**
     * Total net amount returned against this invoice.
     */
    public function getReturnedAmountAttribute()
    {
        if ($this->relationLoaded('returns')) {
            return round((float) $this->getValidReturns()->sum('net_amount'), 2);
        }

        if (array_key_exists('returned_amount', $this->attributes) && $this->attributes['returned_amount'] !== null) {
            return round((float) $this->attributes['returned_amount'], 2);
        }

        return round((float) $this->getValidReturns()->sum('net_amount'), 2);
    }

    /**
     * Total cash/bank refund actually paid out to customer across returns for this invoice.
     */
    public function getRefundedAmountAttribute()
    {
        return round((float) $this->getValidReturns()->sum('paid'), 2);
    }

    /**
     * Remaining net invoice value after subtracting returned items.
     */
    public function getEffectiveNetAttribute()
    {
        return round(max(0, (float) $this->total_net - $this->returned_amount), 2);
    }

    /**
     * Original amount paid on this invoice (cash + card + advance adjusted - change given).
     */
    public function getGrossPaidAttribute()
    {
        $paid = (float) ($this->cash ?? 0) + (float) ($this->card ?? 0) + (float) ($this->advance_adjusted ?? 0);
        $change = (float) ($this->change ?? 0);
        if ($change > 0) {
            $paid = max(0, $paid - $change);
        }

        return round(min((float) $this->total_net, max(0, $paid)), 2);
    }

    /**
     * Net payment retained on this invoice after deducting any cash/bank refunds paid back.
     */
    public function getNetPaidAttribute()
    {
        return round(max(0, $this->gross_paid - $this->refunded_amount), 2);
    }

    public function getTotalPaidAttribute()
    {
        return $this->net_paid;
    }

    /**
     * Remaining receivable due on this invoice after returns and refunds.
     */
    public function getDueAmountAttribute()
    {
        return round(max(0, $this->effective_net - $this->net_paid), 2);
    }

    /**
     * Overpaid/credit amount left with customer when retained payments exceed remaining net invoice.
     */
    public function getReturnCreditAttribute()
    {
        return round(max(0, $this->net_paid - $this->effective_net), 2);
    }

    /**
     * Recompute and persist returned_amount, return_status, and full-return sale_status on this invoice.
     */
    public function syncReturnSummary(): void
    {
        $this->load(['items', 'returns.items']);

        $validReturns = $this->getValidReturns();
        $returnedAmount = round((float) $validReturns->sum('net_amount'), 2);

        $totalSoldPieces = (float) $this->items->sum(function ($item) {
            return $item->total_pieces > 0 ? (float) $item->total_pieces : (float) $item->qty;
        });
        $totalReturnedPieces = (float) $validReturns->sum(function ($ret) {
            return (float) $ret->items->sum('qty');
        });

        $isFullReturn = ($totalSoldPieces > 0 && $totalReturnedPieces >= ($totalSoldPieces - 0.001))
            || ((float) $this->total_net > 0 && $returnedAmount >= ((float) $this->total_net - 0.01));

        if ($isFullReturn && ($returnedAmount > 0.001 || $totalReturnedPieces > 0.001)) {
            $returnStatus = 'full';
            $this->sale_status = 'returned';
        } elseif ($returnedAmount > 0.001 || $totalReturnedPieces > 0.001) {
            $returnStatus = 'partial';
        } else {
            $returnStatus = 'none';
        }

        $this->returned_amount = $returnedAmount;
        $this->return_status = $returnStatus;
        $this->save();
    }

}
