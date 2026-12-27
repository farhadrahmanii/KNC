<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomersResource\Pages;
use App\filament\Resources\CustomersResource\RelationManagers\NumerahasRelationManager;
use App\Models\Customers;
use App\Support\AfghanistanPlaces;
use Awcodes\FilamentBadgeableColumn\Components\Badge;
use Awcodes\FilamentBadgeableColumn\Components\BadgeableColumn;
use Filament\Forms;
use Filament\Forms\Components\Card;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Support\RawJs;
use Filament\Tables;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
                        Forms\Components\TextInput::make('name')
                            ->label('نوم')
                            // ->helperText('مکمل نوم')
                            ->required()
                            ->prefixIcon('heroicon-o-user')
                            ->placeholder('نام')
                            ->maxLength(191),
                        Forms\Components\TextInput::make('father_name')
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
                        TextInput::make('mobile_number')
                            ->label('د اړیکو شمیری')
                            ->prefixIcon('heroicon-o-phone')
                            ->numeric()
                            ->placeholder(' 234 5678 071')
                            ->extraAttributes([
                                'oninput' => 'this.value = this.value.replace(/[٠-٩]/g, function(d) { return d.charCodeAt(0) - 1632; });',
                            ])
                            // ->helperText('07 په اتومات ډول خپله سیستم لیکی تاسی خپل باقی نمبر ټایپ کړی')
                            ->mask(RawJs::make(<<<'JS'
                                    $input.startsWith('07') ? '079-999-9999' : '079-999-9999'? :''
                            JS))
                            ->maxLength(12),
                        static::tazkiraInput(),
                        TextInput::make('customer_code')
                            ->label('د پېرودونکی کوډ')
                            ->prefixIcon('heroicon-o-hashtag')
                            ->disabled()
                            ->dehydrated(false)
                            ->hiddenOn('create'),
                        FileUpload::make('Customer_image')
                            ->directory('Customers_images')
                            ->preserveFilenames()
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
            ]);
    }

    /**
     * The customer code takes the last 5 digits, so the tazkira needs at least 5.
     */
    public static function tazkiraInput(): TextInput
    {
        return TextInput::make('tazkira')
            ->label('تذکره نمبر')
            ->placeholder('تذکره نمبر')
            ->prefixIcon('heroicon-o-identification')
            ->required()
            ->regex('/^(?:[^0-9٠-٩۰-۹]*[0-9٠-٩۰-۹]){5}/u')
            ->validationMessages(['regex' => 'تذکره نمبر باید لږ تر لږه ۵ عددونه ولري.'])
            ->maxLength(191);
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
                    TextInput::make('responsable_mobile_number')
                        ->label('د اړیکو شمیری')
                        ->prefixIcon('heroicon-o-phone')
                        ->numeric()
                        ->placeholder(' 234 5678 071')
                        ->extraAttributes([
                            'oninput' => 'this.value = this.value.replace(/[٠-٩]/g, function(d) { return d.charCodeAt(0) - 1632; });',
                        ])
                        ->mask(RawJs::make(<<<'JS'
                                $input.startsWith('07') ? '079-999-9999' : '079-999-9999'? :''
                        JS))
                        ->maxLength(12),
                    TextInput::make('responsable_tazkira')
                        ->label('تذکره نمبر')
                        ->placeholder('تذکره نمبر')
                        ->prefixIcon('heroicon-o-identification')
                        ->maxLength(191),
                    FileUpload::make('responsable_image')
                        ->directory('Customers_images')
                        ->preserveFilenames()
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
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('numerahas'))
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
                Tables\Columns\TextColumn::make('name')
                    ->sortable()
                    ->label('نوم')
                    ->toggleable()
                    ->searchable(),
                BadgeableColumn::make('name')
                    ->suffixBadges([
                        Badge::make('hot')
                            ->label(fn ($record) => ' نمری (ځمکی): '.$record->numerahas_count)
                            ->color('success')
                            ->visible(fn ($record) => $record->numerahas_count > 0),
                    ]),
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
                Tables\Columns\TextColumn::make('parmanent_address')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->label('دایمی داوسیدو پته ')
                    ->searchable(),
                Tables\Columns\TextColumn::make('current_address')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->label('اوسنی داوسیدو پته ')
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
                        Forms\Components\TextInput::make('min_due_price')
                            ->label('کمترین قرز')
                            ->numeric(),

                        Forms\Components\TextInput::make('max_due_price')
                            ->label('جګ ترین قرز')
                            ->numeric(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        // Ensure min and max values are set
                        $min = $data['min_due_price'] ?? null;
                        $max = $data['max_due_price'] ?? null;

                        // Filter logic
                        return $query->when($min !== null, fn ($query) => $query->whereRaw('total_price - payed_price >= ?', [$min]))
                            ->when($max !== null, fn ($query) => $query->whereRaw('total_price - payed_price <= ?', [$max]));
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
                Filter::make('ټول قرزداران')
                    ->query(fn (Builder $query) => $query->whereColumn('total_price', '>', 'payed_price')),
            ])
            ->actions([
                \Filament\Tables\Actions\ActionGroup::make([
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
        ];
    }
}
