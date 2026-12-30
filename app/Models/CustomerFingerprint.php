<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

class CustomerFingerprint extends Model
{
    public const ENROLLED = 'enrolled';

    public const MISSING = 'missing';

    public const FINGERS = [
        1 => 'ښي لاس بټه ګوته',
        2 => 'ښي لاس د شهادت ګوته',
        3 => 'ښي لاس منځنۍ ګوته',
        4 => 'ښي لاس د ګوتمۍ ګوته',
        5 => 'ښي لاس کوچنۍ ګوته',
        6 => 'کیڼ لاس بټه ګوته',
        7 => 'کیڼ لاس د شهادت ګوته',
        8 => 'کیڼ لاس منځنۍ ګوته',
        9 => 'کیڼ لاس د ګوتمۍ ګوته',
        10 => 'کیڼ لاس کوچنۍ ګوته',
    ];

    public const MISSING_REASONS = [
        'cut' => 'پرې شوې',
        'injured' => 'ټپي',
        'unreadable' => 'نه لوستل کېږي',
    ];

    public const READERS = ['realscan', 'zk9500'];

    protected $fillable = [
        'finger',
        'status',
        'missing_reason',
        'template',
        'image_path',
        'reader',
        'captured_by',
    ];

    protected $hidden = [
        'template',
        'image_path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'template' => 'encrypted',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customers::class, 'customer_id');
    }

    public static function folderFor(int $customerId): string
    {
        return 'customer_fingerprints/'.$customerId;
    }

    /**
     * Saves a pressed finger: the picture as an encrypted file, the template in the row.
     */
    public static function enroll(Customers $customer, int $finger, string $template, string $png, string $reader, int $userId): self
    {
        $path = self::folderFor($customer->id).'/'.$finger.'.enc';

        if (! Storage::disk('local')->put($path, Crypt::encryptString(base64_encode($png)))) {
            abort(500);
        }

        $fingerprint = $customer->fingerprints()->updateOrCreate(['finger' => $finger], [
            'status' => self::ENROLLED,
            'missing_reason' => null,
            'template' => $template,
            'image_path' => $path,
            'reader' => $reader,
            'captured_by' => $userId,
        ]);

        // A redo with the very same template would leave the time alone, and the sync reads by that time.
        $fingerprint->touch();

        return $fingerprint;
    }

    public static function markMissing(Customers $customer, int $finger, string $reason, int $userId): self
    {
        $fingerprint = $customer->fingerprints()->updateOrCreate(['finger' => $finger], [
            'status' => self::MISSING,
            'missing_reason' => $reason,
            'template' => null,
            'image_path' => null,
            'reader' => null,
            'captured_by' => $userId,
        ]);

        Storage::disk('local')->delete(self::folderFor($customer->id).'/'.$finger.'.enc');

        return $fingerprint;
    }

    /**
     * The picture as PNG bytes, or null when the row has none or the file is gone.
     */
    public function png(): ?string
    {
        if ($this->status !== self::ENROLLED || $this->image_path === null) {
            return null;
        }

        $stored = Storage::disk('local')->get($this->image_path);

        try {
            return $stored === null ? null : base64_decode(Crypt::decryptString($stored));
        } catch (DecryptException) {
            // Written with another APP_KEY. The finger must be taken again.
            return null;
        }
    }

    /**
     * What one slot shows on the fingers page and the details page.
     *
     * @return array{finger: int, status: string, reason: ?string, image: ?string}
     */
    public function slot(): array
    {
        return [
            'finger' => $this->finger,
            'status' => $this->status,
            'reason' => $this->missing_reason,
            // The time stops the browser from showing the old picture after a redo.
            'image' => $this->status === self::ENROLLED
                ? route('customer.fingerprint.image', [$this->customer_id, $this->finger, 'v' => $this->updated_at?->timestamp], false)
                : null,
        ];
    }

    /**
     * All ten slots of a customer, keyed by finger number. An empty slot has a null status.
     *
     * @return array<int, array{finger: int, status: ?string, reason: ?string, image: ?string}>
     */
    public static function slotsFor(Customers $customer): array
    {
        $rows = $customer->fingerprints()->get()->keyBy('finger');
        $slots = [];

        foreach (array_keys(self::FINGERS) as $finger) {
            $slots[$finger] = $rows->has($finger)
                ? $rows[$finger]->slot()
                : ['finger' => $finger, 'status' => null, 'reason' => null, 'image' => null];
        }

        return $slots;
    }
}
