<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'phone', 'address', 'credit_balance', 'whatsapp_opt_in', 'whatsapp_reminder_opt_in'])]
class Customer extends Model
{
    protected function casts(): array
    {
        return [
            'credit_balance' => 'integer',
            'whatsapp_opt_in' => 'boolean',
            'whatsapp_reminder_opt_in' => 'boolean',
        ];
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }
}
