<?php

namespace App\Filament\Resources\CustomersResource\Pages;

use App\Filament\Resources\CustomersResource;
use App\Filament\Resources\CustomersResource\Pages\Concerns\FindsOtherCustomer;
use App\Support\PendingCustomerFingers;
use Filament\Resources\Pages\CreateRecord;

class CreateCustomers extends CreateRecord
{
    use FindsOtherCustomer;

    protected static string $resource = CustomersResource::class;

    protected static ?string $title = 'نوی پېرودونکی ثبت';

    public function mount(): void
    {
        PendingCustomerFingers::prune(auth()->id());

        parent::mount();
    }

    /**
     * The fingers pressed on the form waited under its token. They now move to the new customer.
     */
    protected function afterCreate(): void
    {
        $count = PendingCustomerFingers::attach(auth()->id(), (string) ($this->data['fingers_token'] ?? ''), $this->getRecord());

        if ($count > 0) {
            activity('Customer fingerprints')
                ->causedBy(auth()->user())
                ->performedOn($this->getRecord())
                ->event('customer_fingerprints_registered')
                ->withProperties(['fingers' => $count])
                ->log('Customer fingerprints registered');
        }
    }

    /**
     * With all ten fingers done the customer page opens. Otherwise the fingers page, to finish them.
     * "Create and create another" does not use this.
     */
    protected function getRedirectUrl(): string
    {
        $complete = $this->getRecord()->fingerprints()->count() === 10;

        return CustomersResource::getUrl($complete ? 'view' : 'fingers', ['record' => $this->getRecord()]);
    }
}
