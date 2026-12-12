<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A record served by the `local` DNS driver (dev machines only). */
class LocalDnsRecord extends Model
{
    protected $fillable = ['host', 'type', 'value'];
}
