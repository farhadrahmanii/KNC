<?php

namespace App\Filament\Resources\CustomersResource\Pages;

use App\Filament\Resources\CustomersResource;
use App\Livewire\CustomerFingerSearch;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListCustomers extends ListRecords
{
    protected static string $resource = CustomersResource::class;

    protected static ?string $title = 'دپیرودونکو لیست';

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('fingerSearch')
                ->label('د ګوتې له لارې لټون')
                ->icon('heroicon-o-finger-print')
                ->visible(fn (): bool => CustomerFingerSearch::isAvailable())
                ->alpineClickHandler("\$dispatch('customer-finger-search', { mode: 'open' })"),
            // Actions\CreateAction::make()
            //     ->label('ثبت کول'),
        ];
    }
}
