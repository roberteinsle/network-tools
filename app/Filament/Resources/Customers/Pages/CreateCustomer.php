<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateCustomer extends CreateRecord
{
    protected static string $resource = CustomerResource::class;

    protected static ?string $title = 'Kunden hinzufügen';

    protected static ?string $breadcrumb = 'Hinzufügen';

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Kunden hinzufügen');
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()->label('Hinzufügen und nächsten anlegen');
    }
}
