<?php

namespace App\Services\FollowUps;

use App\Models\User;

/** One message a user qualifies for right now. Whether it is actually sent is the runner's call. */
final class Due
{
    /**
     * @param  string  $key  the message, as named in lang/{en,bn}/followups.php
     * @param  string  $scope  what it is about ("container:…", "domain:…"); '' for a message about the account
     * @param  list<'email'|'sms'>  $channels
     * @param  array<string, string>  $params  values for the text's placeholders; "url" is the button's link
     * @param  bool  $urgent  a service alert: its email goes out even to someone who unsubscribed
     */
    public function __construct(
        public readonly User $user,
        public readonly string $key,
        public readonly string $scope = '',
        public readonly array $channels = ['email'],
        public readonly array $params = [],
        public readonly bool $urgent = false,
    ) {}
}
