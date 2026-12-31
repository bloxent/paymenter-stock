<?php

namespace Paymenter\Extensions\Others\BloxentStock\Admin\Resources\PoolResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\BloxentStock\Admin\Resources\PoolResource;
use Paymenter\Extensions\Others\BloxentStock\Models\Pool;
use Paymenter\Extensions\Others\BloxentStock\Places;

class ManagePools extends ManageRecords
{
    protected static string $resource = PoolResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New')->after(fn (Pool $record) => Places::fill($record))];
    }
}
