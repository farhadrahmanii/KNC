<x-filament-panels::page>
    <x-filament::section>
        @include('filament.resources.customers.finger-capture', [
            'storeUrl' => route('customer.fingerprint.store', [$record, '__finger__'], false),
            'missingUrl' => route('customer.fingerprint.missing', [$record, '__finger__'], false),
            'exclude' => $record->id.':',
        ])
    </x-filament::section>
</x-filament-panels::page>
