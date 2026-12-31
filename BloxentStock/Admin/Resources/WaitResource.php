<?php

namespace Paymenter\Extensions\Others\BloxentStock\Admin\Resources;

use App\Admin\Resources\UserResource;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Others\BloxentStock\Models\Wait;
use Paymenter\Extensions\Others\BloxentStock\Places;

class WaitResource extends Resource
{
    protected static ?string $model = Wait::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-hourglass-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Stock';

    protected static ?string $navigationLabel = 'Waiting lists';

    protected static ?string $modelLabel = 'place in line';

    protected static ?string $pluralModelLabel = 'Waiting lists';

    protected static ?string $slug = 'bloxent-stock-waiting';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        return ($many = Wait::where('state', 'waits')->count()) ? (string) $many : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('product.plans.prices', 'user'))->defaultSort('id')
            ->description(fn (): ?string => Places::wanted()->take(5)->map(fn (array $one): string => ($one['product']?->name ?? '?').': '.$one['waits'].' waiting'.($one['free'] ? ', '.$one['free'].' kept' : ''))->implode(' · ') ?: null)
            ->emptyStateHeading('Nobody waits')->emptyStateDescription('When a product is sold out, people can get in line on its page.')
            ->columns([
                TextColumn::make('user.name')->label('Customer')->description(fn (Wait $record): ?string => $record->user?->email)->url(fn (Wait $record): ?string => $record->user ? UserResource::getUrl('edit', ['record' => $record->user]) : null)->searchable(['first_name', 'last_name', 'email']),
                TextColumn::make('product.name')->label('Product')->searchable(),
                TextColumn::make('state')->label('State')->state(fn (Wait $record): string => match ($record->state) {
                    'waits' => 'Number '.Places::number($record), 'free' => 'Kept until '.$record->until?->format('d.m. H:i'), 'bought' => 'Ordered', 'missed' => 'Did not come', default => 'Left'
                }),
                TextColumn::make('created_at')->label('Since')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('state')->label('State')->options(['now' => 'In line now', 'bought' => 'Ordered', 'missed' => 'Did not come', 'left' => 'Left'])->default('now')->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                    'now' => $query->whereIn('state', ['waits', 'free']), null, '' => $query, default => $query->where('state', $data['value'])
                }),
                SelectFilter::make('product')->label('Product')->relationship('product', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                Action::make('first')->label('Keep one now')->visible(fn (Wait $record): bool => $record->state === 'waits' && auth()->user()->hasPermission('admin.bxstock.update'))->requiresConfirmation()
                    ->modalDescription('Keeps a place for this customer at once, before all others in line, also when nothing is free.')->action(fn (Wait $record) => Places::now($record)),
                Action::make('out')->label('Take out')->color('danger')->visible(fn (Wait $record): bool => in_array($record->state, ['waits', 'free'], true) && auth()->user()->hasPermission('admin.bxstock.update'))->requiresConfirmation()->action(fn (Wait $record) => Places::back($record, 'left')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => WaitResource\Pages\ManageWaits::route('/')];
    }
}
