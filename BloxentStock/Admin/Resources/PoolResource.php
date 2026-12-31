<?php

namespace Paymenter\Extensions\Others\BloxentStock\Admin\Resources;

use App\Models\Product;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentStock\Models\Pool;
use Paymenter\Extensions\Others\BloxentStock\Places;

class PoolResource extends Resource
{
    protected static ?string $model = Pool::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-stack-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Stock';

    protected static ?string $navigationLabel = 'Shared stock';

    protected static ?string $modelLabel = 'shared stock';

    protected static ?string $pluralModelLabel = 'Shared stock';

    protected static ?string $slug = 'bloxent-stock-pools';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('name')->label('Name')->required()->maxLength(120)->placeholder('Memory in Vienna'),
            TextInput::make('size')->label('How much there is')->numeric()->required()->minValue(0)->maxValue(1e9)->placeholder('256'),
            TextInput::make('unit')->label('Of what')->maxLength(20)->placeholder('GB'),
            Repeater::make('parts')->label('Products that take from it')->relationship()->columns(2)->columnSpanFull()->minItems(1)->addActionLabel('Another product')->schema([
                Select::make('product_id')->label('Product')->options(fn (): array => Product::orderBy('name')->pluck('name', 'id')->all())->searchable()->required()->distinct()->unique('ext_bloxent_stock_parts', 'product_id', ignoreRecord: true)->validationMessages(['unique' => 'This product takes from another shared stock already.']),
                TextInput::make('takes')->label('One of it takes')->numeric()->required()->minValue(0.01)->maxValue(1e9),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->emptyStateHeading('Each product counts for itself')->emptyStateDescription('Products that run on the same machine can share what it has. Selling one leaves less for the others.')
            ->columns([
                TextColumn::make('name')->label('Name')->searchable(),
                TextColumn::make('size')->label('There is')->state(fn (Pool $record): string => self::say($record->size, $record)),
                TextColumn::make('free')->label('Left')->state(fn (Pool $record): string => self::say(Places::room($record), $record))->color(fn (Pool $record): ?string => Places::room($record) < 0 ? 'danger' : null)
                    ->description(fn (Pool $record): ?string => Places::room($record) < 0 ? 'More was sold than there is' : null),
                TextColumn::make('fits')->label('So many still fit')->state(fn (Pool $record): array => $record->parts->map(fn ($one): string => max(0, (int) floor(Places::room($record) / $one->takes + 1e-6)).' × '.($one->product?->name ?? '?'))->all())->listWithLineBreaks()->limitList(4),
            ])
            ->recordActions([EditAction::make()->after(fn (Pool $record) => Places::fill($record)), DeleteAction::make()->modalDescription('The products keep the number they have now and count for themselves again.')]);
    }

    private static function say(float $many, Pool $pool): string
    {
        return rtrim(rtrim(number_format($many, 2), '0'), '.').($pool->unit ? " $pool->unit" : '');
    }

    public static function getPages(): array
    {
        return ['index' => PoolResource\Pages\ManagePools::route('/')];
    }
}
