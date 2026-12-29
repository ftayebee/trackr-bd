<?php

namespace App\Support;

use App\Models\User;

/**
 * The token in every follow-up email's unsubscribe link: the user's id and a signature made with the app key,
 * so nobody can unsubscribe someone else by guessing. It never expires: an old email's link must keep working.
 */
class UnsubscribeToken
{
    public static function for(User $user): string
    {
        return self::encode((string) $user->getKey()).'.'.self::sign((string) $user->getKey());
    }

    /** The user a token belongs to, or null for anything that was not issued by for(). */
    public static function user(?string $token): ?User
    {
        $parts = explode('.', (string) $token);
        if (count($parts) !== 2) {
            return null;
        }
        $id = base64_decode(strtr($parts[0], '-_', '+/'), true);
        if ($id === false || ! ctype_digit($id) || ! hash_equals(self::sign($id), $parts[1])) {
            return null;
        }

        return User::find((int) $id);
    }

    private static function sign(string $id): string
    {
        return self::encode(hash_hmac('sha256', "unsubscribe|{$id}", (string) config('app.key'), true));
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
