<?php

namespace App\Livewire;

use App\Models\UserFingerprint;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Joaopaulolndev\FilamentEditProfile\Concerns\HasSort;
use Livewire\Component;

class FingerprintForm extends Component
{
    use HasSort;

    protected static int $sort = 25;

    /**
     * The page shows success only when this returns true. A failed validation returns null to it.
     */
    public function save(int $slot, string $template): bool
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);

        // A SourceAFIS template is usually under 2 KB. The limit only stops junk.
        Validator::make(['slot' => $slot, 'template' => $template], [
            'slot' => [Rule::in(UserFingerprint::SLOTS)],
            'template' => ['required', 'max:8192', 'regex:/\A[A-Za-z0-9+\/]+={0,2}\z/'],
        ])->validate();

        $fingerprint = $user->fingerprints()->updateOrCreate(['slot' => $slot], ['template' => $template]);

        activity('Access')
            ->causedBy($user)
            ->event($fingerprint->wasRecentlyCreated ? 'fingerprint_enroll' : 'fingerprint_replace')
            ->withProperties(['slot' => $slot])
            ->log($fingerprint->wasRecentlyCreated ? 'Fingerprint enrolled' : 'Fingerprint replaced');

        Notification::make()
            ->title('د ګوتې نښه ثبت شوه.')
            ->success()
            ->send();

        return true;
    }

    public function render(): View
    {
        return view('livewire.fingerprint-form', [
            'enrolledSlots' => auth()->user()->fingerprints()->pluck('slot')->all(),
        ]);
    }
}
