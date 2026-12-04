<?php

namespace Yeknava\SimpleTicketing;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use LogicException;
use Throwable;
use Yeknava\SimpleTicketing\Exceptions\TicketNotOpen;

final class TicketService
{
    public function submit(
        array $input,
        ?Model $requester = null,
        ?Model $source = null,
        array $metadata = [],
        ?Model $tenant = null,
    ): ?SimpleTicket {
        $data = Validator::make($input, $this->submissionRules($requester === null))->validate();
        $recipient = config('simple-ticketing.admin_email');
        $notification = new TicketNotification(
            $data['title'],
            $data['body'],
            array_intersect_key($data, array_flip(['name', 'email', 'phone'])),
        );

        if (!config('simple-ticketing.store_in_database')) {
            if (!$recipient) {
                throw new LogicException('Email-only ticketing requires an administrator email address.');
            }

            Notification::route('mail', $recipient)->notify($notification);

            return null;
        }

        $connection = (new SimpleTicket())->getConnection();

        return $connection->transaction(function () use ($data, $requester, $source, $metadata, $tenant, $connection, $recipient, $notification) {
            $ticket = new SimpleTicket(Arr::except($data, ['body', 'type']) + ['metadata' => $metadata]);
            if ($requester !== null) {
                $this->requirePersisted($requester);
                $ticket->requester()->associate($requester);
            }
            if ($source !== null) {
                $this->requirePersisted($source);
                $ticket->source()->associate($source);
            }
            if ($tenant !== null) {
                $this->requirePersisted($tenant);
                $ticket->tenant()->associate($tenant);
            }

            $this->save($ticket);
            $this->saveMessage($ticket, $data['body'], $requester, SimpleTicketMessage::ROLE_CUSTOMER, $data['type'] ?? null);
            $this->notifyAfterCommit($connection, $recipient, $notification);

            return $ticket;
        }, 3);
    }

    public function reply(SimpleTicket $ticket, string $body, Model $author, ?string $type = null): SimpleTicketMessage
    {
        return $this->appendMessage($ticket, $body, $author, $type, staff: false);
    }

    public function staffReply(SimpleTicket $ticket, string $body, Model $author, ?string $type = null): SimpleTicketMessage
    {
        return $this->appendMessage($ticket, $body, $author, $type, staff: true);
    }

    public function changeStatus(SimpleTicket $ticket, TicketStatus $status): SimpleTicket
    {
        return $this->updateTicket($ticket, function (SimpleTicket $ticket) use ($status): void {
            $ticket->status = $status;
        });
    }

    public function assign(SimpleTicket $ticket, ?Model $assignee): SimpleTicket
    {
        if ($assignee !== null) {
            $this->requirePersisted($assignee);
        }

        return $this->updateTicket($ticket, function (SimpleTicket $ticket) use ($assignee): void {
            $ticket->assignee()->associate($assignee);
        });
    }

    public function addParticipant(SimpleTicket $ticket, Model $user): TicketParticipant
    {
        $this->requirePersisted($ticket);
        $this->requirePersisted($user);

        return $ticket->participants()->firstOrCreate([
            'user_type' => $user->getMorphClass(),
            'user_id' => (string) $user->getKey(),
        ]);
    }

    public function removeParticipant(SimpleTicket $ticket, Model $user): bool
    {
        $this->requirePersisted($ticket);
        $this->requirePersisted($user);

        return $ticket->participants()->where([
            'user_type' => $user->getMorphClass(),
            'user_id' => (string) $user->getKey(),
        ])->delete() > 0;
    }

    private function appendMessage(
        SimpleTicket $ticket,
        string $body,
        Model $author,
        ?string $type,
        bool $staff,
    ): SimpleTicketMessage {
        $this->requirePersisted($ticket);
        $this->requirePersisted($author);
        Validator::make(['body' => $body, 'type' => $type], $this->messageRules())->validate();
        $connection = $ticket->getConnection();

        return $connection->transaction(function () use ($ticket, $body, $author, $type, $staff, $connection) {
            $ticket = $ticket->newQuery()->lockForUpdate()->findOrFail($ticket->getKey());
            if (!$staff && !$ticket->newQuery()->visibleTo($author)->whereKey($ticket->getKey())->exists()) {
                throw new AuthorizationException(__('simple-ticketing::tickets.errors.author_cannot_access'));
            }
            if (!$ticket->status->acceptsReplies()) {
                throw new TicketNotOpen(__('simple-ticketing::tickets.errors.reopen_before_reply'));
            }

            $role = $staff ? SimpleTicketMessage::ROLE_STAFF : SimpleTicketMessage::ROLE_CUSTOMER;
            $message = $this->saveMessage($ticket, $body, $author, $role, $type);
            $ticket->updated_at = $ticket->freshTimestamp();
            $this->save($ticket);

            $recipient = $staff
                ? (config('simple-ticketing.notify_requester_on_reply') ? $ticket->email : null)
                : config('simple-ticketing.admin_email');
            $this->notifyAfterCommit($connection, $recipient, new TicketNotification($ticket->title, $body));

            return $message;
        }, 3);
    }

    private function updateTicket(SimpleTicket $ticket, Closure $update): SimpleTicket
    {
        $this->requirePersisted($ticket);

        return $ticket->getConnection()->transaction(function () use ($ticket, $update) {
            $ticket = $ticket->newQuery()->lockForUpdate()->findOrFail($ticket->getKey());
            $update($ticket);
            $this->save($ticket);

            return $ticket;
        }, 3);
    }

    private function saveMessage(
        SimpleTicket $ticket,
        string $body,
        ?Model $author,
        string $role,
        ?string $type,
    ): SimpleTicketMessage {
        $message = $ticket->messages()->make(['body' => $body, 'role' => $role, 'type' => $type]);
        if ($author !== null) {
            $message->author()->associate($author);
        }
        $this->save($message);

        return $message;
    }

    public function submissionRules(bool $guest): array
    {
        $required = config('simple-ticketing.required_contact_fields');
        $presence = static fn (string $field): string => in_array($field, $required, true) ? 'required' : 'nullable';

        return [
            'title' => ['required', 'string', 'max:200'],
            ...$this->messageRules(),
            'category' => ['nullable', 'string', 'max:100', Rule::in(array_column(config('simple-ticketing.categories'), 'value'))],
            'priority' => ['nullable', 'integer', 'between:0,32767', Rule::in(array_column(config('simple-ticketing.priorities'), 'value'))],
            'email' => [$guest ? 'required' : $presence('email'), 'email', 'max:255'],
            'name' => [$presence('name'), 'string', 'max:255'],
            'phone' => [$presence('phone'), 'string', 'max:50', ...config('simple-ticketing.phone_rules')],
        ];
    }

    public function messageRules(): array
    {
        return [
            'body' => $this->bodyRules(),
            'type' => ['nullable', 'string', Rule::in([SimpleTicketMessage::TYPE_IMAGE, SimpleTicketMessage::TYPE_FILE])],
        ];
    }

    public function bodyRules(): array
    {
        return ['required', 'string', 'max:10000'];
    }

    private function save(Model $model): void
    {
        if (!$model->save()) {
            throw new LogicException('A model event prevented the ticketing change from being saved.');
        }
    }

    private function requirePersisted(Model $model): void
    {
        if (!$model->exists || $model->getKey() === null) {
            throw new InvalidArgumentException('Save the model before associating it with a ticket.');
        }
    }

    private function notifyAfterCommit(Connection $connection, ?string $recipient, TicketNotification $notification): void
    {
        if (!$recipient) {
            return;
        }

        $connection->afterCommit(function () use ($recipient, $notification): void {
            try {
                Notification::route('mail', $recipient)->notify($notification);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }
}
