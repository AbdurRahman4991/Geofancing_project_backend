<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryChallan extends Model
{
    protected $fillable = ['company_id', 'order_id', 'warehouse_id', 'created_by', 'challan_number', 'challan_date', 'status', 'receiver_name', 'vehicle_number', 'notes'];

    protected function casts(): array { return ['challan_date' => 'date']; }

    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function items(): HasMany { return $this->hasMany(DeliveryChallanItem::class); }
    public function invoice(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(Invoice::class); }
}
