<?php

namespace Yeknava\SimpleTicketing\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rule;
use Yeknava\SimpleTicketing\Exceptions\TicketNotOpen;
use Yeknava\SimpleTicketing\Filament\TicketResource;
use Yeknava\SimpleTicketing\SimpleTicket;
use Yeknava\SimpleTicketing\SimpleTicketMessage;
use Yeknava\SimpleTicketing\TicketAttachments;
use Yeknava\SimpleTicketing\TicketService;
use Yeknava\SimpleTicketing\TicketStatus;

/** @extends ViewRecord<SimpleTicket> */
final class ViewTicket extends ViewRecord
{
    protected static string $resource = TicketResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('changeStatus')
                ->label(__('simple-ticketing::tickets.actions.change_status'))->color('gray')
                ->visible(TicketResource::isStaffPanel(...))
                ->fillForm(fn (SimpleTicket $record): array => ['status' => $record->status->value])
                ->schema([
                    Select::make('status')->label(__('simple-ticketing::tickets.fields.status'))
                        ->options(TicketStatus::class)->required()->rules([Rule::enum(TicketStatus::class)])
                        ->validationMessages(TicketResource::validationMessages()),
                ])
                ->successNotificationTitle(__('simple-ticketing::tickets.notifications.status_updated'))
                ->action(function (Action $action, array $data, SimpleTicket $record, TicketService $tickets): void {
                    abort_unless(TicketResource::isStaffPanel(), 403);
                    TicketResource::authorizeView($record);

                    $status = $data['status'];
                    $this->record = $tickets->changeStatus($record, $status instanceof TicketStatus ? $status : TicketStatus::from($status));
                    $action->success();
                }),
        ];
    }

    #[Unexposed]
    public function replyAction(): Action
    {
        return Action::make('reply')
            ->label(__('simple-ticketing::tickets.actions.reply'))
            ->icon(Heroicon::OutlinedChatBubbleLeft)
            ->modalSubmitActionLabel(__('simple-ticketing::tickets.actions.send_reply'))
            ->visible(fn (SimpleTicket $record) => $record->status->acceptsReplies())
            ->schema(TicketResource::messageFields())
            ->successNotificationTitle(__('simple-ticketing::tickets.notifications.replied'))
            ->failureNotificationTitle(__('simple-ticketing::tickets.notifications.not_open'))
            ->action(function (Action $action, array $data, SimpleTicket $record, TicketService $tickets): void {
                TicketResource::authorizeView($record);
                $author = TicketResource::actor();

                try {
                    app(TicketAttachments::class)->send(
                        $data,
                        fn (string $body, ?string $type): SimpleTicketMessage => TicketResource::isStaffPanel()
                            ? $tickets->staffReply($record, $body, $author, $type)
                            : $tickets->reply($record, $body, $author, $type),
                    );
                } catch (TicketNotOpen) {
                    $this->record = TicketResource::getEloquentQuery()->findOrFail($record->getKey());
                    $action->failure();

                    return;
                }

                $this->record = TicketResource::getEloquentQuery()->findOrFail($record->getKey());
                $action->success();
            });
    }
}
