<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    protected $fillable = ['company_id', 'delivery_challan_id', 'created_by', 'invoice_number', 'invoice_date', 'subtotal', 'discount', 'tax', 'total', 'paid_amount', 'returned_amount', 'status', 'notes'];
    protected $appends = ['balance_due', 'customer_credit'];
    protected function casts(): array { return ['invoice_date' => 'date', 'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'tax' => 'decimal:2', 'total' => 'decimal:2', 'paid_amount' => 'decimal:2', 'returned_amount' => 'decimal:2']; }
    public function challan(): BelongsTo { return $this->belongsTo(DeliveryChallan::class, 'delivery_challan_id'); }
    public function items(): HasMany { return $this->hasMany(InvoiceItem::class); }
    public function payments(): HasMany { return $this->hasMany(InvoicePayment::class); }
    public function salesReturns(): HasMany { return $this->hasMany(SalesReturn::class); }

    public function getBalanceDueAttribute(): string
    {
        return number_format(max((float) $this->total - (float) $this->returned_amount - (float) $this->paid_amount, 0), 2, '.', '');
    }

    public function getCustomerCreditAttribute(): string
    {
        return number_format(max((float) $this->paid_amount + (float) $this->returned_amount - (float) $this->total, 0), 2, '.', '');
    }
}
