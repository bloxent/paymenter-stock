<?php

namespace Paymenter\Extensions\Others\BloxentStock\Admin\Resources\RuleResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\BloxentStock\Admin\Resources\RuleResource;

class ManageRules extends ManageRecords
{
    protected static string $resource = RuleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New')];
    }
}
