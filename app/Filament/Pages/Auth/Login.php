<?php

namespace App\Filament\Pages\Auth;

use App\Http\Controllers\FingerprintLoginController;
use App\Models\User;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Facades\Filament;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Filament\Pages\Auth\Login as BaseLogin;

class Login extends BaseLogin
{
    /**
     * Same as the parent, except that staff with an enrolled finger are not signed
     * in here. The password only opens the finger step in FingerprintLoginController.
     */
    public function authenticate(): ?LoginResponse
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        $data = $this->form->getState();
        $remember = $data['remember'] ?? false;
        $needsFinger = false;

        $signedIn = Filament::auth()->attemptWhen(
            $this->getCredentialsFromFormData($data),
            function (User $user) use ($remember, &$needsFinger): bool {
                if (! $user->canAccessPanel(Filament::getCurrentPanel())) {
                    return false;
                }

                $needsFinger = FingerprintLoginController::isAvailable() && $user->fingerprints()->exists();

                if ($needsFinger) {
                    FingerprintLoginController::waitForFinger($user, $remember);
                }

                return ! $needsFinger;
            },
            $remember,
        );

        if ($needsFinger) {
            $this->dispatch('fingerprint-required');

            return null;
        }

        if (! $signedIn) {
            $this->throwFailureValidationException();
        }

        session()->regenerate();

        return app(LoginResponse::class);
    }
}
