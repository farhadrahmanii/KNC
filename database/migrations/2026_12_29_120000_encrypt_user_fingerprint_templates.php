<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Fingers enrolled before the model encrypted them are plain text. Only those rows change.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('user_fingerprints')->lockForUpdate()->get(['id', 'template']) as $row) {
                if ($this->decrypted($row->template) === null) {
                    DB::table('user_fingerprints')
                        ->where('id', $row->id)
                        ->update(['template' => Crypt::encryptString($row->template)]);
                }
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('user_fingerprints')->lockForUpdate()->get(['id', 'template']) as $row) {
                $template = $this->decrypted($row->template);

                if ($template !== null) {
                    DB::table('user_fingerprints')->where('id', $row->id)->update(['template' => $template]);
                }
            }
        });
    }

    private function decrypted(string $value): ?string
    {
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }
};
