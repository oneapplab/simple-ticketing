<?php

namespace Yeknava\SimpleTicketing\Filament\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Yeknava\SimpleTicketing\Filament\TicketResource;

final class ListTickets extends ListRecords
{
    protected static string $resource = TicketResource::class;

    protected function authorizeAccess(): void
    {
        TicketResource::authorizeViewAny();
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('simple-ticketing::tickets.actions.new')),
        ];
    }
}
