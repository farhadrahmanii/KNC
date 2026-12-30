@php
    use App\Filament\Resources\CustomersResource;
    use App\Models\CustomerFingerprint;

    $record = $getRecord();
    $slots = CustomerFingerprint::slotsFor($record);
@endphp

@include('filament.resources.customers.finger-styles')

<div class="grid gap-y-4">
    <div class="customer-fingers">
        @foreach ($slots as $finger => $slot)
            <div class="customer-finger {{ $slot['status'] }}">
                <span class="customer-finger-name text-gray-950 dark:text-white">{{ CustomerFingerprint::FINGERS[$finger] }}</span>

                <div class="customer-finger-picture">
                    @if ($slot['status'] === CustomerFingerprint::ENROLLED)
                        <img src="{{ $slot['image'] }}" alt="{{ CustomerFingerprint::FINGERS[$finger] }}" loading="lazy" />
                    @elseif ($slot['status'] === CustomerFingerprint::MISSING)
                        <span>نشته: {{ CustomerFingerprint::MISSING_REASONS[$slot['reason']] ?? '' }}</span>
                    @else
                        <span>نه ده ثبت شوې</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <div>
        <x-filament::button
            tag="a"
            color="gray"
            icon="heroicon-o-finger-print"
            :href="CustomersResource::getUrl('fingers', ['record' => $record])"
        >
            د ګوتو ثبت او بدلون
        </x-filament::button>
    </div>
</div>
