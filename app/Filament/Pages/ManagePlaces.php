<?php

namespace App\Filament\Pages;

use App\Models\ExtraPlace;
use App\Support\AfghanistanPlaces;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

class ManagePlaces extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-m-map';

    protected static ?string $navigationLabel = 'ولسوالی او کلی';

    protected static ?string $title = 'ولسوالی او کلی';

    protected static string $view = 'filament.pages.manage-places';

    /** @var array<string, mixed>|null */
    public ?array $districtData = [];

    /** @var array<string, mixed>|null */
    public ?array $villageData = [];

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public function getHeading(): string|Htmlable
    {
        return 'ولسوالی او کلی';
    }

    public function mount(): void
    {
        $this->districtForm->fill();
        $this->villageForm->fill();
    }

    /**
     * @return array<string>
     */
    protected function getForms(): array
    {
        return [
            'districtForm',
            'villageForm',
        ];
    }

    public function districtForm(Form $form): Form
    {
        return $form
            ->schema([
                Select::make('province')
                    ->label('ولایت')
                    ->placeholder('ولایت انتخاب کړی.')
                    ->options(fn (): array => AfghanistanPlaces::provinces())
                    ->searchable()
                    ->required(),
                TextInput::make('name')
                    ->label('ولسوالی')
                    ->placeholder('د نوې ولسوالۍ نوم')
                    ->required()
                    ->maxLength(191),
            ])
            ->statePath('districtData');
    }

    public function villageForm(Form $form): Form
    {
        return $form
            ->schema([
                Select::make('province')
                    ->label('ولایت')
                    ->placeholder('ولایت انتخاب کړی.')
                    ->options(fn (): array => AfghanistanPlaces::provinces())
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('district', null);
                    })
                    ->required(),
                Select::make('district')
                    ->label('ولسوالی')
                    ->placeholder('ولسوالی انتخاب کړی.')
                    ->options(fn (Get $get): array => AfghanistanPlaces::districts($get('province')))
                    ->searchable()
                    ->required(),
                TextInput::make('name')
                    ->label('کلی')
                    ->placeholder('د نوي کلي نوم')
                    ->required()
                    ->maxLength(191),
            ])
            ->statePath('villageData');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(ExtraPlace::query())
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('kind')
                    ->label('ډول')
                    ->formatStateUsing(fn (string $state): string => $state === ExtraPlace::KIND_VILLAGE ? 'کلی' : 'ولسوالی'),
                TextColumn::make('province')
                    ->label('ولایت'),
                TextColumn::make('district')
                    ->label('ولسوالی')
                    ->placeholder('—'),
                TextColumn::make('name')
                    ->label('نوم'),
                TextColumn::make('created_at')
                    ->label('نېټه')
                    ->dateTime('Y-m-d H:i'),
            ])
            ->actions([
                Action::make('delete')
                    ->label('حذف کول')
                    ->icon('heroicon-m-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('دا ځای حذف کړی؟')
                    ->modalDescription(function (ExtraPlace $record): string {
                        if ($record->kind === ExtraPlace::KIND_DISTRICT) {
                            return 'دا ولسوالی به حذف شي. که تر دې لاندې اضافي کلي وي، هغه هم حذف کېږي.';
                        }

                        return 'دا کلی به له لیست څخه حذف شي.';
                    })
                    ->modalSubmitActionLabel('حذف کول')
                    ->action(function (ExtraPlace $record): void {
                        $kind = $record->kind;
                        $record->removeFromLists();

                        Notification::make()
                            ->title($kind === ExtraPlace::KIND_VILLAGE ? 'کلی حذف شو.' : 'ولسوالی حذف شوه.')
                            ->success()
                            ->send();
                    }),
            ])
            ->paginated([10, 25, 50])
            ->emptyStateHeading('تر اوسه هیڅ اضافي ځای نه دی ثبت شوی.');
    }

    public function saveDistrict(): void
    {
        $data = $this->districtForm->getState();

        try {
            ExtraPlace::addDistrict((string) ($data['province'] ?? ''), (string) ($data['name'] ?? ''));
        } catch (ValidationException $exception) {
            $this->notifyValidation($exception, 'districtForm');

            return;
        }

        $this->districtForm->fill();
        $this->resetTable();

        Notification::make()
            ->title('ولسوالی ثبت شوه.')
            ->success()
            ->send();
    }

    public function saveVillage(): void
    {
        $data = $this->villageForm->getState();

        try {
            ExtraPlace::addVillage(
                (string) ($data['province'] ?? ''),
                (string) ($data['district'] ?? ''),
                (string) ($data['name'] ?? ''),
            );
        } catch (ValidationException $exception) {
            $this->notifyValidation($exception, 'villageForm');

            return;
        }

        $this->villageForm->fill();
        $this->resetTable();

        Notification::make()
            ->title('کلی ثبت شو.')
            ->success()
            ->send();
    }

    private function notifyValidation(ValidationException $exception, string $form): void
    {
        foreach ($exception->errors() as $field => $messages) {
            $this->addError($form.'.'.$field, $messages[0]);
        }

        Notification::make()
            ->title($exception->validator->errors()->first())
            ->danger()
            ->send();
    }
}
