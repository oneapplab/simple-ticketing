<?php

namespace Yeknava\SimpleTicketing\Filament\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Yeknava\SimpleTicketing\Filament\TicketResource;
use Yeknava\SimpleTicketing\SimpleTicket;
use Yeknava\SimpleTicketing\SimpleTicketMessage;
use Yeknava\SimpleTicketing\TicketAttachments;
use Yeknava\SimpleTicketing\TicketService;

/** @extends CreateRecord<SimpleTicket> */
final class CreateTicket extends CreateRecord
{
    protected static string $resource = TicketResource::class;

    protected static bool $canCreateAnother = false;

    protected Width|string|null $maxContentWidth = Width::FourExtraLarge;

    public function getTitle(): string
    {
        return __('simple-ticketing::tickets.actions.new');
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('simple-ticketing::tickets.actions.submit'))->icon(Heroicon::OutlinedPaperAirplane);
    }

    protected function getCreatedNotificationTitle(): string
    {
        return __('simple-ticketing::tickets.notifications.submitted');
    }

    protected function handleRecordCreation(array $data): SimpleTicket
    {
        $requester = TicketResource::actor();
        $attributes = config('simple-ticketing.filament.contact_attributes', [
            'name' => 'name',
            'email' => 'email',
            'phone' => 'phone',
        ]);
        $contact = [];
        foreach (Arr::only($attributes, ['name', 'email', 'phone']) as $field => $attribute) {
            $value = $requester->hasAttribute($attribute) ? $requester->getAttribute($attribute) : null;
            $contact[$field] = is_string($value) && filled($value) ? $value : null;
        }

        $priority = config('simple-ticketing.filament.default_priority', 2);
        if (! in_array($priority, array_column(config('simple-ticketing.priorities'), 'value'))) {
            $priority = null;
        }
        $message = app(TicketAttachments::class)->send($data, function (string $body, ?string $type) use ($data, $requester, $contact, $priority): SimpleTicketMessage {
            $ticket = app(TicketService::class)->submit([
                'title' => $data['title'],
                'category' => $data['category'] ?? null,
                'priority' => $priority,
                'type' => $type,
                'body' => $body,
                ...$contact,
            ], requester: $requester, tenant: TicketResource::currentTenant());

            abort_if($ticket === null, 403);

            return SimpleTicketMessage::query()->whereBelongsTo($ticket, 'ticket')->sole();
        });

        $ticket = $message->ticket;
        abort_unless($ticket instanceof SimpleTicket, 404);

        return $ticket;
    }
}
