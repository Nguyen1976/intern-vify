<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Osiset\ShopifyApp\Contracts\ShopModel as IShopModel;
use Osiset\ShopifyApp\Traits\ShopModel;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'shopify_offline_refresh_token'])]
class User extends Authenticatable implements IShopModel
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, ShopModel;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            // KHÔNG có 'password' => 'hashed' vì password chứa access token
        ];
    }

    public function shopProfile(): HasOne
    {
        return $this->hasOne(ShopProfile::class);
    }

    public function shopPlan(): HasOne
    {
        return $this->hasOne(ShopPlan::class);
    }

    public function appSubscriptions(): HasMany
    {
        return $this->hasMany(AppSubscription::class);
    }
}
