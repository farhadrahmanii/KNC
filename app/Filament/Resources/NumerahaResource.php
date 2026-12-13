<?php

namespace App\Filament\Resources;

use App\Filament\Resources\NumerahaResource\Pages;
use App\Filament\Resources\NumerahaResource\Pages\ListNumerahas;
use App\Filament\Resources\NumerahaResource\RelationManagers\CustomersRelationManager;
use App\Models\Numeraha;
use App\Models\Stage;
use Awcodes\FilamentBadgeableColumn\Components\Badge;
use Awcodes\FilamentBadgeableColumn\Components\BadgeableColumn;
use Filament\Forms;
use Filament\Forms\Components\Card;
use Filament\Forms\Components\Grid;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Support\Enums\ActionSize;
use Filament\Tables;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use LaravelArchivable\Scopes\ArchivableScope;
use Okeonline\FilamentArchivable\Tables\Actions\ArchiveAction;
use Okeonline\FilamentArchivable\Tables\Actions\UnArchiveAction;
use Okeonline\FilamentArchivable\Tables\Filters\ArchivedFilter;
use pxlrbt\FilamentExcel\Actions\Tables\ExportAction;
use pxlrbt\FilamentExcel\Columns\Column;
use pxlrbt\FilamentExcel\Exports\ExcelExport;

class NumerahaResource extends Resource
{
    protected static ?string $model = Numeraha::class;

    protected static ?string $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationLabel = 'د نمرو مکمل لیست';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::count();
    }

    public static ?string $label = 'نمری (ځمکی)';

    // custome code for saving data

    // Add this method in the appropriate place (e.g., Filament Resource or Table class)

    protected function handleExcelImport($records)
    {
        // Define your import logic here
        foreach ($records as $record) {
            // Process each record, e.g., save to the database
        }
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class, // only if soft deleting is also active, otherwise it can be ommitted
                ArchivableScope::class,
            ])
            ->with(['sales', 'stage']);
    }

    /**
     * One condition for a stage, type, or size filter: `none` means the plot has no value yet.
     */
    public static function whereFilterValue(Builder $query, string $column, mixed $value): Builder
    {
        if (blank($value)) {
            return $query;
        }

        return $value === 'none'
            ? $query->whereNull($column)
            : $query->where($column, $value);
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Card::make()->schema([
                    Grid::make()->schema([
                        Forms\Components\TextInput::make('numera_id')
                            ->label('د نمری آی ډی')
                            ->unique(ignoreRecord: true)
                            ->default('GM-'.Str::substr((string) Str::uuid(), 0, 8)) // Auto-generate a unique save number
                            ->disabled()
                            ->dehydrated()
                            ->prefixIcon('heroicon-o-sparkles')
                            ->required(),
                        Forms\Components\TextInput::make('Land_Area')
                            ->label('د نمری (ځمکی) مساحت')
                            ->placeholder('د نمری (ځمکی) مساحت')
                            ->numeric()
                            ->prefix(' متر مربع (m2)')
                            ->autofocus()
                            ->required()
                            ->maxLength(191),
                    ])->columns(2),
                    Grid::make()->schema([
                        Forms\Components\Select::make('stage_id')
                            ->label('پړاو')
                            ->relationship('stage', 'number', fn (Builder $query) => $query->orderBy('number'))
                            ->getOptionLabelFromRecordUsing(fn (Stage $record): string => $record->label)
                            ->searchable()
                            ->preload()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->createOptionForm([
                                Forms\Components\TextInput::make('number')
                                    ->label('د پړاو شمېره')
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(65535)
                                    ->required()
                                    ->unique('stages', 'number')
                                    ->validationMessages(['unique' => 'دا پړاو مخکې ثبت شوی دی.']),
                            ]),
                        Forms\Components\Select::make('plot_type')
                            ->label('د نمرې ډول')
                            ->options(Numeraha::plotTypeOptions())
                            ->searchable()
                            ->required(fn (string $operation): bool => $operation === 'create'),
                        Forms\Components\Select::make('numera_type')
                            ->label('د نمرې اندازه')
                            ->placeholder('د نمرې اندازه')
                            ->prefixIcon('heroicon-o-chat-bubble-bottom-center-text')
                            ->options(Numeraha::SIZES)
                            ->required()
                            ->searchable(),
                    ])->columns(3),
                    Forms\Components\RichEditor::make('description')
                        ->label('اضافی معلومات')
                        ->placeholder('اضافی معلومات')
                        ->maxLength(1000),
                ])->columnSpan(6),
                Card::make()->schema([
                    // Grid::make()->schema([
                    // ]),
                    Grid::make()->schema([
                        Forms\Components\TextInput::make('north')
                            ->label('شمال')
                            ->required()
                            ->placeholder('د نمری (ځمکی) شمال طرف')
                            ->maxLength(191),
                        Forms\Components\TextInput::make('south')
                            ->label('جنوب')
                            ->required()
                            ->placeholder('د نمری (ځمکی) جنوب طرف')
                            ->maxLength(191),
                        Forms\Components\TextInput::make('east')
                            ->label('شرق')
                            ->required()
                            ->placeholder('د نمری (ځمکی) شرق طرف')
                            ->maxLength(191),
                        Forms\Components\TextInput::make('west')
                            ->label('غرب')
                            ->required()
                            ->placeholder('د نمری (ځمکی) غرب طرف')
                            ->maxLength(191),
                        Forms\Components\TextInput::make('date')
                            ->label('نیټه')
                            ->default(now()->toDateString())
                            ->placeholder('نیټه')
                            ->prefixIcon('heroicon-o-calendar-days')
                            ->required()
                            ->maxLength(191),
                    ])->columns(2),
                    // Forms\Components\FileUpload::make('documents')
                    //     ->directory('Numeraha_documents')
                    //     ->preserveFilenames()
                    //     ->downloadable()
                    //     // ->multiple()
                    //     ->rules('required|array') // validate as an array
                    //     ->placeholder('اسناد')
                    //     // ->multiple()
                    //     ->openable()
                    //     ->uploadingMessage('فایل شما در حال اپلود به دیتابیس هست...')
                    //     ->previewable()
                    //     // ->minFiles(1)
                    //     // ->maxFiles(5)
                    //     // ->required()
                    //     ->label('د ځمکی اسناد'),
                ])->columnSpan(6),
            ])->columns(12);

    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('row_number')
                    ->label('نمبر')
                    ->rowIndex(),
                // Tables\Columns\TextColumn::make('numeraha.payed_price')
                //     ->label('رسید پیسی')
                //     ->numeric()
                //     ->sortable()
                //     ->searchable(),
                // Tables\Columns\TextColumn::make('numeraha.total_price')
                //     ->label('ټولټال پیسی')
                //     ->numeric()
                //     ->sortable()
                //     ->searchable()
                //     ->summarize(Sum::make()->label('ټولټال پیسی')),
                // Tables\Columns\TextColumn::make('due_price')
                //     ->getStateUsing(fn($record) => $record->total_price - $record->payed_price)
                //     ->badge()
                //     ->label('باقی پیسی')
                //     ->color('success'),
                // Tables\Columns\TextColumn::make('customer.name')
                //     ->label('د مشتری نوم')
                //     ->sortable()
                //     ->searchable(),
                // Tables\Columns\TextColumn::make('numeraha.numera_id')
                //     ->label('د نمری آی ډی')
                //     ->sortable()
                //     ->searchable(),
                // Tables\Columns\TextColumn::make('first_phase')
                //     ->label('لمړی قسط')
                //     ->sortable()
                //     ->searchable(),
                // Tables\Columns\TextColumn::make('second_phase')
                //     ->label('دوهم قسط')
                //     ->sortable()
                //     ->searchable(),
                // Tables\Columns\TextColumn::make('third_phase')
                //     ->label('دریم قسط')
                //     ->sortable()
                //     ->searchable(),
                // Tables\Columns\TextColumn::make('fourth_phase')
                //     ->label('څلورم قسط')
                //     ->sortable()
                //     ->searchable(),
                // Tables\Columns\TextColumn::make('fifth_phase')
                //     ->label('پنځم قسط')
                //     ->sortable()
                //     ->searchable(),
                // Tables\Columns\TextColumn::make('sixth_phase')
                //     ->label('شپژم قسط')
                //     ->sortable()
                //     ->searchable(),
                //////////////////////////////////////////////////////////////////
                Tables\Columns\TextColumn::make('numera_id')
                    ->sortable()
                    ->toggleable(),
                BadgeableColumn::make('numera_id')
                    ->label('د نمری آی ډی')
                    ->searchable()
                    ->suffixBadges([
                        Badge::make('hot')
                            ->label(fn ($record) => 'پیرودونکی: '.$record->customers()->count())
                            ->color('success')
                            ->visible(fn ($record) => $record->customers()->count() > 0),
                    ]),
                Tables\Columns\TextColumn::make('stage.label')
                    ->label('پړاو')
                    ->placeholder('بې پړاوه')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('plot_type')
                    ->label('د نمرې ډول')
                    ->formatStateUsing(fn (string $state): string => Numeraha::plotTypeOptions()[$state] ?? $state)
                    ->placeholder('بې ډوله')
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('numera_type')
                    ->sortable()
                    ->label('د نمرې اندازه')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('Land_Area')
                    ->sortable()
                    ->label('د نمری مساحت')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('description')
                    ->sortable()
                    ->label('ملاحظات')
                    ->searchable()
                    ->toggleable()
                    ->html(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->label('د ثبت نیټه')
                    ->date()
                    ->since()
                    ->dateTimeTooltip()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->date()
                    ->label('د بدلون نیټه')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters(
                [
                    SelectFilter::make('stage')
                        ->label('پړاو')
                        ->placeholder('ټول پړاوونه')
                        ->options(fn (): array => Stage::query()->orderBy('number')->get()
                            ->mapWithKeys(fn (Stage $stage): array => [$stage->id => $stage->label])
                            ->put('none', 'بې پړاوه')
                            ->all())
                        ->searchable()
                        ->query(fn (Builder $query, array $data): Builder => static::whereFilterValue($query, 'numerahas.stage_id', $data['value'] ?? null))
                        ->modifyFormFieldUsing(fn (Forms\Components\Select $field) => $field
                            ->afterStateUpdated(fn (Forms\Set $set) => $set('../plot_type.value', null))),
                    SelectFilter::make('plot_type')
                        ->label('د نمرې ډول')
                        ->placeholder('ټول ډولونه')
                        ->options(Numeraha::plotTypeOptions() + ['none' => 'بې ډوله'])
                        ->query(fn (Builder $query, array $data): Builder => static::whereFilterValue($query, 'numerahas.plot_type', $data['value'] ?? null)),
                    SelectFilter::make('size')
                        ->label('د نمرې اندازه')
                        ->placeholder('ټولې اندازې')
                        ->options(fn (ListNumerahas $livewire): array => $livewire->sizeOptionsWithCounts())
                        ->query(fn (Builder $query, array $data): Builder => static::whereFilterValue($query, 'numerahas.numera_type', $data['value'] ?? null)),
                    ArchivedFilter::make(),
                    // SelectFilter::make('customer')
                    //     ->label('به اساس مشتری')
                    //     ->relationship('customers', 'name'),
                    //  layout: FiltersLayout::AboveContent
                    TernaryFilter::make('پلورل شوی نمری (ځمکی)')
                        ->label('د نمرو (ځمکو) فلتر')
                        ->placeholder('د فلتر انتخاب')
                        ->trueLabel('پلورل شوی نمری (ځمکی)')
                        ->falseLabel(' هغه نمری (ځمکی) جی ندی پلورل شوی.')
                        ->queries(
                            true: fn (Builder $query) => $query->whereHas('customers'),
                            false: fn (Builder $query) => $query->whereDoesntHave('customers'),
                            blank: fn (Builder $query) => $query,
                        ),
                    // Filter::make('هغه نمری (ځمکی) چی نه دی پلورل شوی.')
                    //     ->query(fn(Builder $query) => $query->where(function ($query) {
                    //         $query->where('customer_id', '=', 0)
                    //             ->orWhereNull('customer_id');
                    //     })),
                ],
                layout: FiltersLayout::AboveContent,
            )
            ->filtersFormColumns(5)
            ->emptyStateActions([
                Tables\Actions\Action::make('clearFilters')
                    ->label('فلترونه پاک کړی')
                    ->icon('heroicon-o-x-mark')
                    ->action(fn (ListNumerahas $livewire) => $livewire->removeTableFilters()),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('downloadInvoice')
                        ->label('تعرفه ترلاسه کړی')
                        ->url(fn (Numeraha $record) => route('download.invoice', $record->sales->max('id')))
                        ->icon('heroicon-o-printer')
                        ->color('primary')
                        ->requiresConfirmation(),
                    Tables\Actions\Action::make('downloadSoldPdf')
                        ->label('سند PDF فایل')
                        ->url(fn (Numeraha $record) => route('download.soldDocs', $record->sales->max('id')))
                        ->icon('heroicon-o-printer')
                        ->color('success')
                        ->requiresConfirmation(),
                    Tables\Actions\Action::make('downloadSoldWord')
                        ->label('سند  word فایل')
                        ->url(fn (Numeraha $record) => route('download.word', $record->sales->max('id')))
                        ->icon('heroicon-o-printer')
                        ->color('success')
                        ->requiresConfirmation(),
                ])
                    ->label('سند دنلوډ کړی')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->size(ActionSize::Small)
                    ->color('primary')
                    ->button()
                    // shortcut: several sales on one plot print the latest sale, add a picker when that happens
                    ->visible(fn (Numeraha $record): bool => $record->sales->isNotEmpty()),
                Tables\Actions\ViewAction::make()
                    ->label('کتل'),
                Tables\Actions\EditAction::make()
                    ->label('بدلون'),
                // ExportAction::make()
                //     ->label('ډنلوډ کول')
                //     ->color('success')
                //     ->icon('heroicon-o-document-arrow-down')
                //     ->exports([
                //         ExcelExport::make()->withColumns([
                //             Column::make('numero_number'),
                //             Column::make('save_number'),
                //             Column::make('date'),
                //             Column::make('numera_price'),
                //             Column::make('sharwali_tarifa_price'),
                //             Column::make('Customer_image'),
                //             Column::make('documents'),
                //             // Column::make('created_at'),
                //             // Column::make('updated_at'),
                //             // Column::make('customer_id'),
                //             Column::make('numera_type'),
                //         ]),
                //     ]),
                ArchiveAction::make()
                    ->label('آرشیف کړی'),
                UnArchiveAction::make()
                    ->label('آرشیف نه حذف کړی'),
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
            CustomersRelationManager::class,
        ];
    }

    public static function getWidgets(): array
    {
        return [
            NumerahaResource\Widgets\PlotCounts::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListNumerahas::route('/'),
            'create' => Pages\CreateNumeraha::route('/create'),
            'view' => Pages\ViewNumeraha::route('/{record}'),
            'edit' => Pages\EditNumeraha::route('/{record}/edit'),
        ];
    }
}
