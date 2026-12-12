<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** An admin channel for platform events: email recipients, a Slack incoming webhook, or a signed webhook. */
#[Fillable(['type', 'name', 'config', 'enabled'])]
class NotificationChannel extends Model
{
    /** Config keys that are secrets: never returned, only "set" plus the last 4 characters. */
    public const SECRET_KEYS = ['slack' => ['url'], 'webhook' => ['secret'], 'email' => []];

    protected function casts(): array
    {
        return ['config' => 'encrypted:array', 'enabled' => 'boolean'];
    }

    public function events(): array
    {
        return DB::table('notification_routes')->where('channel_id', $this->id)->pluck('event')->all();
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class, 'channel_id');
    }

    /** The config as admins see it, with secrets masked. */
    public function maskedConfig(): array
    {
        $config = $this->config ?? [];
        foreach (self::SECRET_KEYS[$this->type] ?? [] as $key) {
            $value = (string) ($config[$key] ?? '');
            $config[$key] = ['set' => $value !== '', 'hint' => $value !== '' ? substr($value, -4) : ''];
        }

        return $config;
    }
}
