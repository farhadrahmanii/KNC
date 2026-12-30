<?php

namespace App\Support;

use App\Models\CustomerFingerprint;
use App\Models\Customers;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fingers pressed on the new customer form, before the customer exists.
 * Each form gets a random token. The fingers wait as encrypted files under that token,
 * inside the staff member's own folder, and move to the customer when the form is saved.
 */
class PendingCustomerFingers
{
    private const FOLDER = 'customer_fingerprints/pending';

    private const KEEP_HOURS = 24;

    /**
     * @param  array<string, string>  $finger
     */
    public static function put(int $userId, string $token, int $number, array $finger): void
    {
        if (! Storage::disk('local')->put(self::folder($userId, $token).'/'.$number.'.enc', Crypt::encryptString(json_encode($finger)))) {
            abort(500);
        }
    }

    /**
     * The waiting fingers by finger number. A file this app cannot read is left out.
     *
     * @return array<int, array<string, string>>
     */
    public static function all(int $userId, string $token): array
    {
        $fingers = [];

        if (! Str::isUuid($token)) {
            return $fingers;
        }

        foreach (Storage::disk('local')->files(self::folder($userId, $token)) as $file) {
            $number = (int) basename($file, '.enc');

            if (! array_key_exists($number, CustomerFingerprint::FINGERS)) {
                continue;
            }

            try {
                $fingers[$number] = json_decode(Crypt::decryptString(Storage::disk('local')->get($file)), true);
            } catch (DecryptException) {
                continue;
            }
        }

        return $fingers;
    }

    /**
     * Moves the waiting fingers to the new customer and returns how many there were.
     */
    public static function attach(int $userId, string $token, Customers $customer): int
    {
        $fingers = self::all($userId, $token);

        foreach ($fingers as $number => $finger) {
            if ($finger['status'] === CustomerFingerprint::ENROLLED) {
                CustomerFingerprint::enroll($customer, $number, $finger['template'], base64_decode($finger['image']), $finger['reader'], $userId);
            } else {
                CustomerFingerprint::markMissing($customer, $number, $finger['reason'], $userId);
            }
        }

        if (Str::isUuid($token)) {
            Storage::disk('local')->deleteDirectory(self::folder($userId, $token));
        }

        return count($fingers);
    }

    /**
     * Removes this staff member's forms that were opened and never saved.
     */
    public static function prune(int $userId): void
    {
        $disk = Storage::disk('local');
        $old = now()->subHours(self::KEEP_HOURS)->getTimestamp();

        foreach ($disk->directories(self::FOLDER.'/'.$userId) as $folder) {
            $files = $disk->files($folder);

            if ($files === [] || max(array_map(fn (string $file): int => $disk->lastModified($file), $files)) < $old) {
                $disk->deleteDirectory($folder);
            }
        }
    }

    private static function folder(int $userId, string $token): string
    {
        abort_unless(Str::isUuid($token), 404);

        return self::FOLDER.'/'.$userId.'/'.$token;
    }
}
