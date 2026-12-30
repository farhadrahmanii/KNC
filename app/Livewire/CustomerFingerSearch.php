<?php

namespace App\Livewire;

use App\Http\Controllers\FingerprintLoginController;
use Illuminate\View\View;
use Livewire\Component;

/**
 * The finger search popup. It sits once at the end of every admin page.
 * The match runs on the office PC, the result comes from the search-result route.
 */
class CustomerFingerSearch extends Component
{
    public static function isAvailable(): bool
    {
        return auth()->check() && FingerprintLoginController::isAvailable();
    }

    public function render(): View
    {
        return view('livewire.customer-finger-search', ['available' => static::isAvailable()]);
    }
}
