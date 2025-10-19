<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    protected $fillable = [
        'order_id','buyer_name','gross_amount','payment_type','bank',
        'item_details','midtrans_status','midtrans_response','va_number','qris_qr_url'
    ];
    protected $casts = [
        'item_details' => 'array',
    ];
}
