<?php

namespace App\Http\Controllers;

use App\Filament\Resources\CustomersResource;
use App\Models\CustomerFingerprint;
use App\Models\Customers;
use App\Support\PendingCustomerFingers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Customer fingers: save, mark missing, sync to the office PC helper, search, and the pictures.
 * Every route needs a signed in staff member. Templates and pictures never go to the activity log.
 */
class CustomerFingerprintController extends Controller
{
    private const MAX_IMAGE_BYTES = 4 * 1024 * 1024;

    private const LOG = 'Customer fingerprints';

    /**
     * What the helper needs to bring its cache up to date.
     */
    public function templates(Request $request): JsonResponse
    {
        $this->availableOrFail();

        $data = $request->validate(['since' => ['nullable', 'date']]);

        // Read first, so a finger saved while this runs is sent again next time and never skipped.
        $syncedAt = now();

        $enrolled = CustomerFingerprint::query()->where('status', CustomerFingerprint::ENROLLED);

        $ids = (clone $enrolled)
            ->toBase()
            ->get(['customer_id', 'finger'])
            ->map(fn (object $row): string => $row->customer_id.':'.$row->finger);

        $changed = $enrolled
            ->when(
                filled($data['since'] ?? null),
                fn ($query) => $query->where('updated_at', '>=', Carbon::parse($data['since'])->setTimezone(config('app.timezone'))),
            )
            ->get(['id', 'customer_id', 'finger', 'template'])
            ->map(fn (CustomerFingerprint $row): array => [
                'id' => $row->customer_id.':'.$row->finger,
                'template' => $row->template,
            ]);

        return response()->json([
            'synced_at' => $syncedAt->toIso8601String(),
            'ids' => $ids,
            'changed' => $changed,
        ]);
    }

    public function store(Request $request, Customers $customer, string $finger): JsonResponse
    {
        $this->availableOrFail();

        $data = $this->validatePress($request, $finger);
        $existed = $customer->fingerprints()->where('finger', $data['finger'])->exists();

        $fingerprint = CustomerFingerprint::enroll(
            $customer,
            $data['finger'],
            $data['template'],
            $this->pngOrFail($data['image']),
            $data['reader'],
            $request->user()->id,
        );

        $this->log($existed ? 'customer_fingerprint_replace' : 'customer_fingerprint_enroll', $customer, ['finger' => $fingerprint->finger]);

        return response()->json($fingerprint->slot());
    }

    public function missing(Request $request, Customers $customer, string $finger): JsonResponse
    {
        $this->availableOrFail();

        $data = $this->validateMissing($request, $finger);
        $fingerprint = CustomerFingerprint::markMissing($customer, $data['finger'], $data['reason'], $request->user()->id);

        $this->log('customer_fingerprint_missing', $customer, ['finger' => $fingerprint->finger, 'reason' => $data['reason']]);

        return response()->json($fingerprint->slot());
    }

    /**
     * A finger pressed on the new customer form. It waits on the server until the form is saved.
     */
    public function storePending(Request $request, string $token, string $finger): JsonResponse
    {
        $this->availableOrFail();

        $data = $this->validatePress($request, $finger);
        $this->pngOrFail($data['image']);

        PendingCustomerFingers::put($request->user()->id, $token, $data['finger'], [
            'status' => CustomerFingerprint::ENROLLED,
            'template' => $data['template'],
            'image' => $data['image'],
            'reader' => $data['reader'],
        ]);

        // The page already has the picture it just took, so none is sent back.
        return response()->json(['finger' => $data['finger'], 'status' => CustomerFingerprint::ENROLLED, 'reason' => null, 'image' => null]);
    }

    public function missingPending(Request $request, string $token, string $finger): JsonResponse
    {
        $this->availableOrFail();

        $data = $this->validateMissing($request, $finger);

        PendingCustomerFingers::put($request->user()->id, $token, $data['finger'], [
            'status' => CustomerFingerprint::MISSING,
            'reason' => $data['reason'],
        ]);

        return response()->json(['finger' => $data['finger'], 'status' => CustomerFingerprint::MISSING, 'reason' => $data['reason'], 'image' => null]);
    }

    /**
     * The helper matched on the office PC and names a row. This turns that into a customer.
     */
    public function searchResult(Request $request): JsonResponse
    {
        $this->availableOrFail();

        $data = $request->validate(['id' => ['nullable', 'string', 'regex:/\A\d{1,18}:\d{1,2}\z/']]);

        if (($data['id'] ?? null) === null) {
            $this->log('customer_fingerprint_search', null, ['found' => false]);

            return response()->json(new stdClass);
        }

        [$customerId, $finger] = array_map('intval', explode(':', $data['id']));

        $fingerprint = CustomerFingerprint::query()
            ->with('customer')
            ->where('customer_id', $customerId)
            ->where('finger', $finger)
            ->where('status', CustomerFingerprint::ENROLLED)
            ->first();

        if ($fingerprint === null || $fingerprint->customer === null) {
            throw ValidationException::withMessages(['id' => 'دا ګوته په سیستم کې نشته. بیا هڅه وکړئ.']);
        }

        $this->log('customer_fingerprint_search', $fingerprint->customer, ['found' => true, 'finger' => $finger]);

        return response()->json([
            'customer_id' => $fingerprint->customer->id,
            'name' => $fingerprint->customer->name,
            'customer_code' => $fingerprint->customer->customer_code,
            'url' => CustomersResource::getUrl('view', ['record' => $fingerprint->customer]),
        ]);
    }

    /**
     * The path comes from the row, never from the request.
     */
    public function image(Customers $customer, string $finger): Response
    {
        $png = $customer->fingerprints()->where('finger', (int) $finger)->first()?->png();
        abort_if($png === null, 404);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function availableOrFail(): void
    {
        abort_unless(FingerprintLoginController::isAvailable(), 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePress(Request $request, string $finger): array
    {
        return $this->validateWithFinger($request, $finger, [
            // Same rule as the staff login finger. A SourceAFIS template is small, the limit only stops junk.
            'template' => ['required', 'string', 'max:8192', 'regex:/\A[A-Za-z0-9+\/]+={0,2}\z/'],
            'image' => ['required', 'string'],
            'reader' => ['required', Rule::in(CustomerFingerprint::READERS)],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateMissing(Request $request, string $finger): array
    {
        return $this->validateWithFinger($request, $finger, [
            'reason' => ['required', Rule::in(array_keys(CustomerFingerprint::MISSING_REASONS))],
        ]);
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function validateWithFinger(Request $request, string $finger, array $rules): array
    {
        $validator = Validator::make(
            ['finger' => $finger] + $request->only(array_keys($rules)),
            ['finger' => ['required', 'integer', Rule::in(array_keys(CustomerFingerprint::FINGERS))]] + $rules,
        );

        // Staff see this text, so it is one Pashto note and not the framework's English one.
        if ($validator->fails()) {
            throw ValidationException::withMessages([
                $validator->errors()->keys()[0] => 'معلومات سم نه دي. بیا هڅه وکړئ.',
            ]);
        }

        $data = $validator->validated();

        $data['finger'] = (int) $data['finger'];

        return $data;
    }

    private function pngOrFail(string $image): string
    {
        $fail = fn (): ValidationException => ValidationException::withMessages(['image' => 'د ګوتې انځور سم نه دی. بیا هڅه وکړئ.']);

        // Checked on the text first, so an oversized upload is never decoded.
        if (strlen($image) > (int) ceil(self::MAX_IMAGE_BYTES / 3) * 4) {
            throw $fail();
        }

        $png = base64_decode($image, true);

        if ($png === false || strlen($png) > self::MAX_IMAGE_BYTES || ! str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw $fail();
        }

        $size = @getimagesizefromstring($png);

        if ($size === false || $size['mime'] !== 'image/png') {
            throw $fail();
        }

        return $png;
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(string $event, ?Customers $customer, array $properties): void
    {
        $entry = activity(self::LOG)
            ->causedBy(auth()->user())
            ->event($event)
            ->withProperties($properties);

        if ($customer !== null) {
            $entry->performedOn($customer);
        }

        $entry->log(str_replace('_', ' ', ucfirst($event)));
    }
}
