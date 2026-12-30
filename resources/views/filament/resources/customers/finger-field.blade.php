@php
    use App\Models\CustomerFingerprint;

    $token = $getState();
    $empty = array_map(
        fn (int $finger): array => ['finger' => $finger, 'status' => null, 'reason' => null, 'image' => null],
        array_combine(array_keys(CustomerFingerprint::FINGERS), array_keys(CustomerFingerprint::FINGERS)),
    );
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    {{-- "Create and create another" gives the form a new token. The key then swaps this panel for an empty one. --}}
    <div wire:key="customer-fingers-{{ $token }}">
        @include('filament.resources.customers.finger-capture', [
            'slots' => $empty,
            'storeUrl' => route('customer.fingerprint.pending.store', [$token, '__finger__'], false),
            'missingUrl' => route('customer.fingerprint.pending.missing', [$token, '__finger__'], false),
            'inForm' => true,
        ])
    </div>
</x-dynamic-component>
