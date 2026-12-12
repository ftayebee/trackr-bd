<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Paddle\Billable;

/** Cashier's billable: one Paddle customer per billing email, shared by the workspaces that bill to it. */
#[Fillable(['email', 'name'])]
class BillingAccount extends Model
{
    use Billable;

    public function workspaces(): HasMany
    {
        return $this->hasMany(Workspace::class);
    }

    public function paddleEmail(): ?string
    {
        return $this->email;
    }

    public function paddleName(): ?string
    {
        return $this->name;
    }
}
