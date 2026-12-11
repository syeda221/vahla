<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryChallan extends Model
{
    protected $table = 'delivery_challans';

    protected $fillable = [
        'sale_id',
        'customer_id',
        'dc_number',
        'reference_no',
        'dc_date',
        'status',
        'is_invoiced',
        'invoice_id',
        'remarks',
        'comment',
        'created_by',
        'attachment',
        'uuid',
        'is_synced',
    ];

    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) \Illuminate\Support\Str::uuid();
            }
        });

        static::saving(function ($model) {
            if (!$model->isDirty('is_synced')) {
                $model->is_synced = 0;
            }
        });
    }

    public function invoice()
    {
        return $this->belongsTo(Sale::class, 'invoice_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function getCustomerRecordAttribute()
    {
        return $this->customer ?: optional($this->sale)->customer_relation;
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    public function items()
    {
        return $this->hasMany(DeliveryChallanItem::class, 'delivery_challan_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
