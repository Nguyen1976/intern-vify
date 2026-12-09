<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'billing_address'          => 'array',
            'access_scopes'            => 'array',
            'plan_partner_development' => 'boolean',
            'plan_shopify_plus'        => 'boolean',
            'synced_at'                => 'datetime',
            'uninstalled_at'           => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
