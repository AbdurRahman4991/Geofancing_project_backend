<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryChallanItem extends Model
{
    protected $fillable = ['product_id', 'quantity'];
    protected function casts(): array { return ['quantity' => 'decimal:3']; }
    public function challan(): BelongsTo { return $this->belongsTo(DeliveryChallan::class, 'delivery_challan_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
}
