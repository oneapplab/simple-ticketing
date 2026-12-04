<?php

namespace Yeknava\SimpleTicketing\Filament\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Yeknava\SimpleTicketing\Filament\TicketResource;
use Yeknava\SimpleTicketing\SimpleTicket;
use Yeknava\SimpleTicketing\TicketService;

/** @extends CreateRecord<SimpleTicket> */
final class CreateTicket extends CreateRecord
{
    protected static string $resource = TicketResource::class;

    protected static bool $canCreateAnother = false;

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('simple-ticketing::tickets.actions.submit'));
    }

    protected function getCreatedNotificationTitle(): string
    {
        return __('simple-ticketing::tickets.notifications.submitted');
    }

    protected function handleRecordCreation(array $data): SimpleTicket
    {
        $ticket = app(TicketService::class)->submit(
            $data,
            requester: TicketResource::actor(),
            tenant: TicketResource::currentTenant(),
        );

        abort_if($ticket === null, 403);

        return $ticket;
    }
}
