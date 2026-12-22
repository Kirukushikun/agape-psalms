<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Checks a PIN with throttling: 5 wrong tries lock that person for 30 seconds, and 15 wrong tries
 * within the hour lock them for the rest of the hour. A locked person is refused even with the right PIN.
 */
class PinSignIn
{
    public const SHORT_TRIES = 5;

    public const SHORT_SECONDS = 30;

    public const HOUR_TRIES = 15;

    public const HOUR_SECONDS = 3600;

    /** @return array{status:'ok'|'bad'|'locked', left:int, wait:int} */
    public function attempt(User $user, string $pin): array
    {
        $short = "pin:short:{$user->id}";
        $hour = "pin:hour:{$user->id}";

        foreach ([$short, $hour] as $key) {
            $max = $key === $short ? self::SHORT_TRIES : self::HOUR_TRIES;
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return ['status' => 'locked', 'left' => 0, 'wait' => RateLimiter::availableIn($key)];
            }
        }

        if (! $user->active || ! $user->hasPin() || ! preg_match('/^\d{4,6}$/', $pin) || ! Hash::check($pin, $user->pin_hash)) {
            RateLimiter::hit($short, self::SHORT_SECONDS);
            RateLimiter::hit($hour, self::HOUR_SECONDS);
            Activity::record('sign-in.failed', $user, userId: $user->id);

            if (RateLimiter::tooManyAttempts($short, self::SHORT_TRIES) || RateLimiter::tooManyAttempts($hour, self::HOUR_TRIES)) {
                $wait = max(RateLimiter::availableIn($short), RateLimiter::tooManyAttempts($hour, self::HOUR_TRIES) ? RateLimiter::availableIn($hour) : 0);

                return ['status' => 'locked', 'left' => 0, 'wait' => $wait];
            }

            return ['status' => 'bad', 'left' => RateLimiter::remaining($short, self::SHORT_TRIES), 'wait' => 0];
        }

        RateLimiter::clear($short);
        $this->login($user);

        return ['status' => 'ok', 'left' => self::SHORT_TRIES, 'wait' => 0];
    }

    /** Sign in and stay signed in on this phone. */
    public function login(User $user): void
    {
        Auth::login($user, remember: true);
        session()->regenerate();
        Activity::record('sign-in', $user, userId: $user->id);
    }
}
