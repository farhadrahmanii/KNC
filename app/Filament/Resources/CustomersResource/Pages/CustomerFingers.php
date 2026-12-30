<?php

namespace App\Filament\Resources\CustomersResource\Pages;

use App\Filament\Resources\CustomersResource;
use App\Filament\Resources\CustomersResource\Pages\Concerns\FindsOtherCustomer;
use App\Models\CustomerFingerprint;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;

class CustomerFingers extends Page
{
    use FindsOtherCustomer;
    use InteractsWithRecord;

    protected static string $resource = CustomersResource::class;

    protected static string $view = 'filament.resources.customers.fingers';

    protected static ?string $title = 'د پېرودونکی د لسو ګوتو ثبت';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getSubheading(): ?string
    {
        return $this->getRecord()->name.' ('.$this->getRecord()->customer_code.')';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'slots' => CustomerFingerprint::slotsFor($this->getRecord()),
            'skipUrl' => CustomersResource::getUrl('view', ['record' => $this->getRecord()]),
        ];
    }
}
