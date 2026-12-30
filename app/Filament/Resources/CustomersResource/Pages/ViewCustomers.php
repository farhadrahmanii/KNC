<?php

namespace App\Filament\Resources\CustomersResource\Pages;

use App\Filament\Resources\CustomersResource;
use App\Models\CustomerFingerprint;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewCustomers extends ViewRecord
{
    protected static string $resource = CustomersResource::class;

    protected static ?string $title = 'د پېرودونکی د معلوماتو کتل';

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // This page shows the finger pictures, so every opening is on record.
        if ($this->getRecord()->fingerprints()->where('status', CustomerFingerprint::ENROLLED)->exists()) {
            activity('Customer fingerprints')
                ->causedBy(auth()->user())
                ->performedOn($this->getRecord())
                ->event('customer_fingerprints_viewed')
                ->log('Customer fingerprints viewed');
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('fingers')
                ->label('د ګوتو ثبت')
                ->icon('heroicon-o-finger-print')
                ->color('gray')
                ->url(fn (): string => CustomersResource::getUrl('fingers', ['record' => $this->getRecord()])),
            Actions\EditAction::make()
                ->label('تغیر کول'),
        ];
    }
}
