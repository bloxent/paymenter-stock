<?php

namespace Paymenter\Extensions\Others\BloxentStock\Admin\Resources;

use App\Models\Category;
use App\Models\Product;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentStock\Models\Rule;

class RuleResource extends Resource
{
    protected static ?string $model = Rule::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-user-settings-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Stock';

    protected static ?string $navigationLabel = 'Who may order';

    protected static ?string $modelLabel = 'rule';

    protected static ?string $pluralModelLabel = 'Who may order';

    protected static ?string $slug = 'bloxent-stock-rules';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        $products = fn (): array => Product::orderBy('name')->pluck('name', 'id')->all();
        $number = fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->integer()->minValue(1)->maxValue(100000)->placeholder('No limit');

        return $schema->columns(2)->components([
            TextInput::make('name')->label('Name')->required()->maxLength(160)->placeholder('Small game servers')->helperText('Customers read it when the rule stops them.')->columnSpanFull(),
            Select::make('categories')->label('Categories')->multiple()->options(fn (): array => Category::orderBy('name')->pluck('name', 'id')->all())->native(false)->requiredWithout('products'),
            Select::make('products')->label('Products')->multiple()->options($products)->native(false),
            $number('most', 'At a time, for each customer'),
            $number('ever', 'Ever, for each customer')->helperText('Cancelled ones count too.'),
            $number('days', 'Only when the account is so many days old')->placeholder('At once'),
            Select::make('needs')->label('Only with one of these running')->multiple()->options($products)->native(false),
            Toggle::make('is_on')->label('On')->default(true)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->emptyStateHeading('Everybody may order as much as they like')->emptyStateDescription('Limit how many somebody has at a time, or sell an extra only to those who have a server.')
            ->columns([
                TextColumn::make('name')->label('Name')->searchable(),
                TextColumn::make('says')->label('What it says')->wrap()->state(fn (Rule $record): string => implode(', ', array_filter([$record->most ? "$record->most at a time" : null, $record->ever ? "$record->ever ever" : null, $record->days ? "after $record->days days" : null, $record->needs ? 'only with another product' : null])) ?: 'Nothing yet'),
                TextColumn::make('is_on')->label('On')->state(fn (Rule $record): string => $record->is_on ? 'Yes' : 'No'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => RuleResource\Pages\ManageRules::route('/')];
    }
}
