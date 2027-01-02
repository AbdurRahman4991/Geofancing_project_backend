<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use SoftDeletes;
     protected $fillable = [
        'company_id',
        'supplier_code',
        'supplier_name',
        'contact_person',
        'phone',
        'alternative_phone',
        'email',
        'website',
        'country_hiearchy_node_id',
        'address',
        'postal_code',
        'trade_license_no',
        'bin_no',
        'tin_no',
        'opening_balance',
        'credit_limit',
        'credit_days',
        'bank_name',
        'bank_account_name',
        'bank_account_number',
        'bank_branch',
        'status',
        'remarks',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
        'credit_limit' => 'decimal:2',
    ];

    public function countryHierarchyNode()
    {
        return $this->belongsTo(
            CountryHiearchyNode::class,
            'country_hiearchy_node_id'
        );
    }
}
