<?php

namespace App\Filament\Resources\CustomersResource\Pages\Concerns;

use App\Filament\Resources\CustomersResource;
use App\Models\Customers;

trait FindsOtherCustomer
{
    /**
     * The customer who already has the pressed finger, for the duplicate warning.
     *
     * @return array{name: string, customer_code: ?string, url: string}|null
     */
    public function otherCustomer(int $id): ?array
    {
        $customer = Customers::query()->find($id);

        return $customer === null ? null : [
            'name' => $customer->name,
            'customer_code' => $customer->customer_code,
            'url' => CustomersResource::getUrl('view', ['record' => $customer]),
        ];
    }
}
