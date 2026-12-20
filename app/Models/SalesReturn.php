<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesReturn extends Model
{
    protected $fillable = ['company_id', 'invoice_id', 'delivery_challan_id', 'warehouse_id', 'created_by', 'return_number', 'return_date', 'reason', 'return_amount'];

    protected function casts(): array
    {
        return ['return_date' => 'date', 'return_amount' => 'decimal:2'];
    }

    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function challan(): BelongsTo { return $this->belongsTo(DeliveryChallan::class, 'delivery_challan_id'); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function items(): HasMany { return $this->hasMany(SalesReturnItem::class); }
}
