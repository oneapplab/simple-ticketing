@php
    $staffPanel = \Yeknava\SimpleTicketing\Filament\TicketResource::isStaffPanel();
    $previousDate = null;
    $previousRole = null;
    $reply = $getLivewire()->getAction('reply', isMounting: false);
@endphp

<div class="simple-ticketing-chat">
    <style>
        .simple-ticketing-chat__messages {
            display: grid;
            gap: .75rem;
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .simple-ticketing-chat__date {
            justify-self: center;
            color: color-mix(in srgb, currentColor 82%, transparent);
            background: color-mix(in srgb, currentColor 6%, transparent);
            border-radius: 999px;
            padding: .3rem .8rem;
            font-size: .75rem;
        }

        .simple-ticketing-chat__message {
            display: grid;
            gap: .25rem;
            justify-self: start;
            min-inline-size: 0;
            max-inline-size: min(84%, 42rem);
        }

        .simple-ticketing-chat__message--sent {
            justify-self: end;
        }

        .simple-ticketing-chat__meta {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: .25rem .65rem;
            padding-inline: .5rem;
            font-size: .75rem;
            color: color-mix(in srgb, currentColor 82%, transparent);
        }

        .simple-ticketing-chat__message--sent .simple-ticketing-chat__meta {
            justify-content: flex-end;
        }

        .simple-ticketing-chat__sender {
            font-weight: 600;
        }

        .simple-ticketing-chat__bubble {
            border: 1px solid color-mix(in srgb, currentColor 14%, transparent);
            border-radius: 1rem;
            border-start-start-radius: .3rem;
            padding: .65rem .85rem;
            background: color-mix(in srgb, currentColor 5%, transparent);
            line-height: 1.65;
            overflow-wrap: anywhere;
        }

        .simple-ticketing-chat__message--sent .simple-ticketing-chat__bubble {
            border-color: color-mix(in srgb, var(--info-500, #0ea5e9) 35%, transparent);
            border-start-start-radius: 1rem;
            border-start-end-radius: .3rem;
            background: color-mix(in srgb, var(--info-500, #0ea5e9) 13%, transparent);
        }

        .simple-ticketing-chat__bubble .fi-btn {
            max-inline-size: 100%;
            white-space: normal;
        }

        .simple-ticketing-chat__reply {
            display: flex;
            justify-content: flex-end;
            margin-block-start: 1rem;
            padding-block-start: 1rem;
            border-block-start: 1px solid color-mix(in srgb, currentColor 14%, transparent);
        }
    </style>

    <ol class="simple-ticketing-chat__messages" role="list">
        @foreach ($getState() as $message)
            @php
                $staff = $message->role === \Yeknava\SimpleTicketing\SimpleTicketMessage::ROLE_STAFF;
                $sent = $staffPanel === $staff;
                $date = $message->created_at->toDateString();
                $showSender = $date !== $previousDate || $message->role !== $previousRole;
            @endphp

            @if ($date !== $previousDate)
                <li class="simple-ticketing-chat__date">
                    <time datetime="{{ $date }}">{{ $message->created_at->translatedFormat('j F Y') }}</time>
                </li>
            @endif

            <li @class([
                'simple-ticketing-chat__message',
                'simple-ticketing-chat__message--sent' => $sent,
                'simple-ticketing-chat__message--received' => ! $sent,
            ]) wire:key="ticket-message-{{ $message->id }}">
                <div class="simple-ticketing-chat__meta">
                    <span @class(['simple-ticketing-chat__sender', 'fi-sr-only' => ! $showSender])>
                        {{ __('simple-ticketing::tickets.roles.' . $message->role) }}
                    </span>
                    <time datetime="{{ $message->created_at->toAtomString() }}">{{ $message->created_at->format('H:i') }}</time>
                </div>
                <div class="simple-ticketing-chat__bubble">
                    @include('simple-ticketing::message', ['message' => $message])
                </div>
            </li>
            @php
                $previousDate = $date;
                $previousRole = $message->role;
            @endphp
        @endforeach
    </ol>

    @if ($reply?->isVisible())
        <div class="simple-ticketing-chat__reply">
            {{ $reply }}
        </div>
    @endif
</div>
