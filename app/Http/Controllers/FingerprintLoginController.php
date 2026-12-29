<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use App\Models\UserFingerprint;
use Filament\Facades\Filament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The second login step. Every route needs a correct password first.
 */
class FingerprintLoginController extends Controller
{
    private const NONCE_SECONDS = 120;

    private const PENDING_MINUTES = 5;

    private const PENDING_KEY = 'fingerprint_pending';

    public static function isAvailable(): bool
    {
        return filled(config('services.fingerprint.helper_secret')) && ! request()->isSecure();
    }

    public static function waitForFinger(User $user, bool $remember): void
    {
        session()->put(self::PENDING_KEY, [
            'user_id' => $user->id,
            'remember' => $remember,
            'expires_at' => now()->addMinutes(self::PENDING_MINUTES)->timestamp,
        ]);
    }

    public function challenge(): JsonResponse
    {
        $this->pendingOrFail();

        $nonce = Str::random(40);
        $expiry = now()->addSeconds(self::NONCE_SECONDS);
        Cache::put('fingerprint-nonce:'.$nonce, true, $expiry);

        return response()->json(['nonce' => $nonce, 'expiry' => $expiry->toIso8601String()]);
    }

    public function templates(): JsonResponse
    {
        $pending = $this->pendingOrFail();

        return response()->json([
            'templates' => UserFingerprint::query()
                ->where('user_id', $pending['user_id'])
                ->get(['user_id', 'slot', 'template']),
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $pending = $this->pendingOrFail();

        // Same key as the password form, so both share its five tries a minute.
        $throttleKey = 'livewire-rate-limiter:'.sha1(Login::class.'|authenticate|'.$request->ip());
        abort_if(RateLimiter::tooManyAttempts($throttleKey, 5), 429);
        RateLimiter::hit($throttleKey);

        $data = $request->validate([
            'slot' => ['nullable', 'integer'],
            'nonce' => ['nullable', 'string', 'max:64'],
            'signature' => ['nullable', 'string', 'max:64'],
        ]);

        $nonce = $data['nonce'] ?? '';
        $nonceIsFresh = Cache::pull('fingerprint-nonce:'.$nonce) === true;

        // The account comes from the password step, never from the browser.
        $fingerprint = UserFingerprint::query()
            ->with('user')
            ->where('user_id', $pending['user_id'])
            ->where('slot', $data['slot'] ?? null)
            ->first();

        if (
            ! $nonceIsFresh
            || ! $fingerprint
            || ! hash_equals($this->signature($fingerprint, $nonce), $data['signature'] ?? '')
            || ! $fingerprint->user->canAccessPanel(Filament::getDefaultPanel())
        ) {
            activity('Access')
                ->event('fingerprint_login_failed')
                ->withProperties(['ip' => $request->ip(), 'user_id' => $pending['user_id']])
                ->log('Fingerprint login failed');

            return response()->json(['message' => 'دا ګوته د دې حساب سره سمون نه لري. بیا هڅه وکړئ.'], 422);
        }

        $request->session()->forget(self::PENDING_KEY);
        Filament::getDefaultPanel()->auth()->login($fingerprint->user, $pending['remember']);
        $request->session()->regenerate();

        activity('Access')
            ->causedBy($fingerprint->user)
            ->event('fingerprint_login')
            ->withProperties(['ip' => $request->ip(), 'slot' => $fingerprint->slot])
            ->log('Fingerprint login');

        return response()->json(['redirect' => redirect()->intended('/admin')->getTargetUrl()]);
    }

    /**
     * @return array{user_id: int, remember: bool, expires_at: int}
     */
    private function pendingOrFail(): array
    {
        abort_unless(self::isAvailable(), 404);

        $pending = session(self::PENDING_KEY);
        abort_if($pending === null || $pending['expires_at'] < now()->timestamp, 403);

        return $pending;
    }

    /**
     * Signs the stored template too. Without it, someone could hand the helper
     * their own template under another user id and sign in as that user.
     */
    private function signature(UserFingerprint $fingerprint, string $nonce): string
    {
        return hash_hmac(
            'sha256',
            implode('|', [$fingerprint->user_id, $fingerprint->slot, $nonce, $fingerprint->template]),
            config('services.fingerprint.helper_secret'),
        );
    }
}
