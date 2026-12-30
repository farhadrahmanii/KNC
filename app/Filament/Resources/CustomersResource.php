<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomersResource\Pages;
use App\Filament\Resources\CustomersResource\RelationManagers\NumerahasRelationManager;
use App\Http\Controllers\FingerprintLoginController;
use App\Models\CustomerFingerprint;
use App\Models\Customers;
use App\Support\AfghanistanPlaces;
use App\Support\PendingCustomerFingers;
use Awcodes\FilamentBadgeableColumn\Components\Badge;
use Awcodes\FilamentBadgeableColumn\Components\BadgeableColumn;
use Closure;
use Filament\Forms\Components\Card;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\View as ViewComponent;
use Filament\Forms\Components\ViewField;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CustomersResource extends Resource
{
    protected static ?string $model = Customers::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'دپیرودونکو مدیریت';

    protected static ?string $navigationLabel = 'پیرودونکو لیست';

    public static ?string $label = 'مـشتریان';

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 7;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Card::make()->schema([
                    Grid::make(1)->schema([
                        TextInput::make('name')
                            ->label('نوم')
                            // ->helperText('مکمل نوم')
                            ->required()
                            ->prefixIcon('heroicon-o-user')
                            ->placeholder('نام')
                            ->maxLength(191),
                        TextInput::make('father_name')
                            ->label('د پلار نوم')
                            ->placeholder('د پلار نوم')
                            ->prefixIcon('heroicon-o-user')
                            ->maxLength(191),
                        TextInput::make('grand_father_name')
                            ->label('د نیکه نوم')
                            ->placeholder('د نیکه نوم')
                            ->prefixIcon('heroicon-o-user')
                            ->maxLength(191),
                        static::placeSelect('province')
                            ->helperText('دایمی اوسیدو ولایت'),
                        static::placeSelect('district'),
                        static::placeSelect('village'),
                    ])->columnSpan(6),
                    Grid::make(1)->schema([
                        TextInput::make('job')
                            ->label('دنده')
                            ->placeholder('دنده')
                            ->prefixIcon('heroicon-o-identification')
                            ->maxLength(191),
                        static::mobileInput(),
                        static::tazkiraInput(),
                        TextInput::make('customer_code')
                            ->label('د پېرودونکی کوډ')
                            ->prefixIcon('heroicon-o-hashtag')
                            ->disabled()
                            ->dehydrated(false)
                            ->hiddenOn('create'),
                        FileUpload::make('Customer_image')
                            ->directory('Customers_images')
                            ->downloadable()
                            ->placeholder('تصویر پېرودونکی')
                            ->openable()
                            ->uploadingMessage('د پېرودونکی عکس د اپلوډ په حال کی دی...')
                            ->previewable()
                            ->required()
                            ->label('د پېرودونکی تصویر'),
                    ])->columnSpan(6),
                ])->columns(12),
                static::responsableSection(),
                static::fingersSection(),
                Section::make('د ګوتو نښې')
                    ->collapsible()
                    ->visibleOn('view')
                    ->schema([
                        ViewComponent::make('filament.resources.customers.finger-slots'),
                    ]),
            ]);
    }

    /**
     * Shown and stored as 1234-5678-90000. An older number in another format stays valid until someone changes it.
     */
    public static function tazkiraInput(string $name = 'tazkira', bool $required = true): TextInput
    {
        return static::dashedNumberInput($name, '9999-9999-99999', '/^\d{13}$/')
            ->label('تذکره نمبر')
            ->placeholder('1234-5678-90000')
            ->helperText(static::ltrNumber('۱۳ عددونه ولیکئ، ډشونه پخپله اضافه کېږي. بېلګه: ', '1234-5678-90000'))
            ->prefixIcon('heroicon-o-identification')
            ->required($required)
            ->dehydrateStateUsing(fn (?string $state): ?string => preg_match('/^(\d{4})(\d{4})(\d{5})$/', Customers::digits($state), $parts)
                ? "{$parts[1]}-{$parts[2]}-{$parts[3]}"
                : $state)
            ->validationMessages([
                'required' => 'تذکره نمبر ضروري دی.',
                'dashed_number' => static::ltrNumber('تذکره نمبر باید پوره ۱۳ عددونه وي. بېلګه: ', '1234-5678-90000'),
            ]);
    }

    /**
     * Shown as 079-123-4567, stored as the 10 digits.
     */
    public static function mobileInput(string $name = 'mobile_number'): TextInput
    {
        return static::dashedNumberInput($name, '999-999-9999', '/^07\d{8}$/')
            ->label('د اړیکو شمیری')
            ->placeholder('079-123-4567')
            ->helperText(static::ltrNumber('۱۰ عددونه ولیکئ چې په 07 پیل شي. بېلګه: ', '079-123-4567'))
            ->prefixIcon('heroicon-o-phone')
            ->type('tel')
            ->dehydrateStateUsing(fn (?string $state): ?string => preg_match('/^07\d{8}$/', Customers::digits($state))
                ? Customers::digits($state)
                : $state)
            ->validationMessages([
                'dashed_number' => static::ltrNumber('د اړیکو شمېره باید ۱۰ عددونه وي او په 07 پیل شي. بېلګه: ', '079-123-4567'),
            ]);
    }

    /**
     * $pattern is checked against the digits only. A saved value that does not fit it keeps its own format,
     * so the mask is off for it and saving the record without touching it still works.
     */
    private static function dashedNumberInput(string $name, string $mask, string $pattern): TextInput
    {
        $fits = fn (?string $value): bool => preg_match($pattern, Customers::digits($value)) === 1;

        return TextInput::make($name)
            ->mask(fn (?Model $record): ?string => blank($record?->getAttribute($name)) || $fits($record->getAttribute($name)) ? $mask : null)
            ->inputMode('numeric')
            ->autocomplete(false)
            ->extraInputAttributes(['dir' => 'ltr'])
            // Runs on the wrapper before the mask sees the value, because the mask drops digits that are not Latin.
            ->extraAttributes([
                'x-on:input.capture' => 'if (/[٠-٩۰-۹]/.test($event.target.value)) $event.target.value = $event.target.value.replace(/[٠-٩۰-۹]/g, (digit) => digit.charCodeAt(0) & 15)',
            ])
            ->maxLength(191)
            ->rule(fn (?Model $record, TextInput $component): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record, $component, $name, $fits): void {
                if ($fits((string) $value) || (string) $value === (string) $record?->getAttribute($name)) {
                    return;
                }

                $fail($component->getValidationMessages()['dashed_number']);
            });
    }

    /**
     * Isolates a dashed number, or the right-to-left text around it shows its parts in reverse order.
     */
    private static function ltrNumber(string $text, string $number): string
    {
        return $text."\u{2066}".$number."\u{2069}";
    }

    /**
     * Province, then that province's districts, then that district's villages.
     * $field is province, district, village, or the same names with a responsable_ prefix.
     */
    public static function placeSelect(string $field): Select
    {
        $kind = str_ends_with($field, 'district') ? 'district' : (str_ends_with($field, 'village') ? 'village' : 'province');
        $prefix = substr($field, 0, -strlen($kind));
        $province = $prefix.'province';
        $district = $prefix.'district';
        $village = $prefix.'village';

        $select = Select::make($field)
            ->label(match ($kind) {
                'district' => 'ولسوالی',
                'village' => 'کلی',
                default => 'ولایت',
            })
            ->placeholder(match ($kind) {
                'district' => 'ولسوالی انتخاب کړی.',
                'village' => 'کلی انتخاب کړی.',
                default => 'ولایت انتخاب کړی.',
            })
            ->prefixIcon(match ($kind) {
                'district' => 'heroicon-m-map',
                'village' => 'heroicon-m-map-pin',
                default => 'heroicon-m-globe-alt',
            })
            ->searchable()
            ->optionsLimit(200)
            ->options(function (Get $get) use ($kind, $field, $province, $district): array {
                $options = match ($kind) {
                    'district' => AfghanistanPlaces::districts($get($province)),
                    'village' => AfghanistanPlaces::villages($get($province), $get($district)),
                    default => AfghanistanPlaces::provinces(),
                };
                $current = $get($field);
                if (is_string($current) && $current !== '' && ! array_key_exists($current, $options)) {
                    $options = [$current => $current] + $options;
                }

                return $options;
            });

        if ($kind === 'province') {
            $select->live()->afterStateUpdated(function (Set $set) use ($district, $village): void {
                $set($district, null);
                $set($village, null);
            });
        }

        if ($kind === 'district') {
            $select->live()->afterStateUpdated(function (Set $set) use ($village): void {
                $set($village, null);
            });
        }

        return $select;
    }

    /**
     * The ten fingers on the new customer form. They are saved together with the customer.
     */
    public static function fingersSection(): Section
    {
        return Section::make('د لسو ګوتو ثبت')
            ->description('د پېرودونکی لس واړه ګوتې همدلته ثبت کړئ. ګوتې د فورمې سره یو ځای ثبتېږي.')
            ->icon('heroicon-o-finger-print')
            ->visible(fn (string $operation): bool => $operation === 'create' && FingerprintLoginController::isAvailable())
            ->schema([
                ViewField::make('fingers_token')
                    ->hiddenLabel()
                    ->view('filament.resources.customers.finger-field')
                    ->default(fn (): string => (string) Str::uuid())
                    ->dehydrated(false)
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        if ($get('fingers_skip')) {
                            return;
                        }

                        if (count(PendingCustomerFingers::all(auth()->id(), (string) $value)) < count(CustomerFingerprint::FINGERS)) {
                            $fail('ټولې لس ګوتې ثبت کړئ. هغه ګوته چې نشته، «نشته» یې ووهئ.');
                        }
                    }),
                Checkbox::make('fingers_skip')
                    ->label('اوس د ګوتو ثبت نه شي کېدای (ریډر نشته یا خراب دی). وروسته به یې بشپړ کړم.')
                    ->dehydrated(false),
            ]);
    }

    public static function responsableSection(): Section
    {
        return Section::make('د مسئول (خپلوان) معلومات')
            ->collapsible()
            ->schema([
                Grid::make(1)->schema([
                    TextInput::make('responsable_name')
                        ->label('نوم')
                        ->placeholder('نوم')
                        ->prefixIcon('heroicon-o-user')
                        ->maxLength(191),
                    TextInput::make('responsable_father_name')
                        ->label('د پلار نوم')
                        ->placeholder('د پلار نوم')
                        ->prefixIcon('heroicon-o-user')
                        ->maxLength(191),
                    TextInput::make('responsable_grand_father_name')
                        ->label('د نیکه نوم')
                        ->placeholder('د نیکه نوم')
                        ->prefixIcon('heroicon-o-user')
                        ->maxLength(191),
                    static::placeSelect('responsable_province'),
                    static::placeSelect('responsable_district'),
                    static::placeSelect('responsable_village'),
                ])->columnSpan(6),
                Grid::make(1)->schema([
                    TextInput::make('responsable_job')
                        ->label('دنده')
                        ->placeholder('دنده')
                        ->prefixIcon('heroicon-o-identification')
                        ->maxLength(191),
                    static::mobileInput('responsable_mobile_number'),
                    static::tazkiraInput('responsable_tazkira', required: false),
                    FileUpload::make('responsable_image')
                        ->directory('Customers_images')
                        ->downloadable()
                        ->openable()
                        ->previewable()
                        ->image()
                        ->uploadingMessage('د مسئول عکس د اپلوډ په حال کی دی...')
                        ->label('د مسئول تصویر'),
                ])->columnSpan(6),
            ])->columns(12);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount(['numerahas', 'fingerprints']))
            ->columns([
                Tables\Columns\TextColumn::make('row_number')
                    ->label('نمبر')
                    ->rowIndex(),
                Tables\Columns\TextColumn::make('customer_code')
                    ->label('د پېرودونکی کوډ')
                    ->sortable()
                    ->toggleable()
                    ->copyable()
                    ->searchable(),
                BadgeableColumn::make('name')
                    ->sortable()
                    ->label('نوم')
                    ->toggleable()
                    ->searchable()
                    ->suffixBadges([
                        Badge::make('hot')
                            ->label(fn ($record) => ' نمری (ځمکی): '.$record->numerahas_count)
                            ->color('success')
                            ->visible(fn ($record) => $record->numerahas_count > 0),
                    ]),
                Tables\Columns\TextColumn::make('fingerprints_count')
                    ->label('ګوتې')
                    ->badge()
                    ->formatStateUsing(fn (?int $state): string => (int) $state.' / 10')
                    ->color(fn (?int $state): string => $state >= 10 ? 'success' : 'warning')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('father_name')
                    ->sortable()
                    ->label('د پلار نوم')
                    ->toggleable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('grand_father_name')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->label('د نیکه نوم')
                    ->searchable(),
                Tables\Columns\TextColumn::make('province')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->label('ولایت')
                    ->searchable(),
                Tables\Columns\TextColumn::make('village')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->label('کلی')
                    ->searchable(),
                Tables\Columns\TextColumn::make('tazkira')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->label('تذکره نمبر')
                    ->searchable(),
                Tables\Columns\TextColumn::make('mobile_number')
                    ->sortable()
                    ->toggleable()
                    ->label('د اړیکو شمیری')
                    ->searchable(),
                Tables\Columns\TextColumn::make('job')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: false)
                    ->label('دنده')
                    ->searchable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->label('د ثبت نیټه ')
                    ->date()
                    ->sortable()
                    ->since()
                    ->dateTimeTooltip()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->date()
                    ->label('د بدلون نیټه')
                    ->sortable()
                    ->since()
                    ->dateTimeTooltip()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('due_price_range')
                    ->label('قرزداران')
                    ->form([
                        TextInput::make('min_due_price')
                            ->label('کمترین قرز')
                            ->numeric(),

                        TextInput::make('max_due_price')
                            ->label('جګ ترین قرز')
                            ->numeric(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $min = $data['min_due_price'] ?? null;
                        $max = $data['max_due_price'] ?? null;

                        if (blank($min) && blank($max)) {
                            return $query;
                        }

                        return $query->inDebt(
                            filled($min) ? (float) $min : null,
                            filled($max) ? (float) $max : null,
                        );
                    })
                    ->indicateUsing(function (array $data): array {
                        // Display current filter range
                        $indicators = [];

                        if ($data['min_due_price'] ?? null) {
                            $indicators['min_due_price'] = 'Min Due Price: $'.$data['min_due_price'];
                        }

                        if ($data['max_due_price'] ?? null) {
                            $indicators['max_due_price'] = 'Max Due Price: $'.$data['max_due_price'];
                        }

                        return $indicators;
                    }),
                Filter::make('unfinished_fingers')
                    ->label('نیمګړې ګوتې')
                    ->query(fn (Builder $query) => $query->has('fingerprints', '<', 10)),
                Filter::make('ټول قرزداران')
                    ->query(fn (Builder $query) => $query->inDebt()),
            ])
            ->actions([
                ActionGroup::make([
                    Tables\Actions\ViewAction::make()
                        ->label('کتل'),
                    Tables\Actions\EditAction::make()
                        ->label('بدلون'),
                ]),
                Tables\Actions\ViewAction::make()
                    ->label('کتل'),
                Tables\Actions\EditAction::make()
                    ->label('بدلون'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    // Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            NumerahasRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomers::route('/create'),
            'view' => Pages\ViewCustomers::route('/{record}'),
            'edit' => Pages\EditCustomers::route('/{record}/edit'),
            'fingers' => Pages\CustomerFingers::route('/{record}/fingers'),
        ];
    }
}
