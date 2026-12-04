<?php

namespace Yeknava\SimpleTicketing\Http;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Yeknava\SimpleTicketing\Exceptions\TicketNotOpen;
use Yeknava\SimpleTicketing\Http\Resources\TicketMessageResource;
use Yeknava\SimpleTicketing\Http\Resources\TicketResource;
use Yeknava\SimpleTicketing\SimpleTicket;
use Yeknava\SimpleTicketing\TicketCatalog;
use Yeknava\SimpleTicketing\TicketService;
use Yeknava\SimpleTicketing\TicketStatus;

class TicketController
{
    public function __construct(private readonly TicketService $tickets)
    {
    }

    public function catalog(): JsonResponse
    {
        return response()->json([
            'categories' => TicketCatalog::entries('categories'),
            'priorities' => TicketCatalog::entries('priorities'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $ticket = $this->tickets->submit(
            $request->only(['title', 'body', 'type', 'category', 'priority', 'name', 'email', 'phone']),
            $this->submissionRequester($request),
        );

        return response()->json(['ticket_id' => $ticket?->getKey()], $ticket ? 201 : 200);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $this->visibleTickets($request);
        $filters = $request->validate([
            'status' => ['sometimes', Rule::enum(TicketStatus::class)],
            'category' => ['sometimes', 'string', 'max:100'],
            'priority' => ['sometimes', 'integer', 'between:0,32767'],
        ]);

        return TicketResource::collection(
            $query->where($filters)->orderByDesc('updated_at')->orderByDesc('id')->paginate(25)->withQueryString(),
        );
    }

    public function show(Request $request, string $ticket): TicketResource
    {
        return new TicketResource($this->visibleTickets($request)->findOrFail($ticket));
    }

    public function messages(Request $request, string $ticket): AnonymousResourceCollection
    {
        $ticket = $this->visibleTickets($request)->findOrFail($ticket);

        return TicketMessageResource::collection($ticket->messages()->orderBy('id')->paginate(50));
    }

    public function reply(Request $request, string $ticket): JsonResponse
    {
        $ticket = $this->visibleTickets($request)->findOrFail($ticket);
        $author = $this->authenticatedModel($request);
        $data = $request->validate($this->tickets->messageRules());
        $type = $data['type'] ?? null;

        try {
            $message = $request->routeIs('simple-tickets.staff.*')
                ? $this->tickets->staffReply($ticket, $data['body'], $author, $type)
                : $this->tickets->reply($ticket, $data['body'], $author, $type);
        } catch (TicketNotOpen $exception) {
            abort(409, $exception->getMessage());
        }

        return (new TicketMessageResource($message))->response()->setStatusCode(201);
    }

    public function updateStatus(Request $request, string $ticket): TicketResource
    {
        $ticket = $this->visibleTickets($request)->findOrFail($ticket);
        $data = $request->validate(['status' => ['required', Rule::enum(TicketStatus::class)]]);

        return new TicketResource($this->tickets->changeStatus($ticket, TicketStatus::from($data['status'])));
    }

    private function visibleTickets(Request $request): Builder
    {
        $query = SimpleTicket::query()->forTenant(null);

        if ($request->routeIs('simple-tickets.staff.*')) {
            Gate::authorize('manage-simple-tickets');

            return $query;
        }

        return $query->visibleTo($this->authenticatedModel($request));
    }

    private function authenticatedModel(Request $request): Model
    {
        $user = $request->user();
        abort_unless($user instanceof Model, 403);

        return $user;
    }

    private function submissionRequester(Request $request): ?Model
    {
        if (!config('simple-ticketing.allow_guest_submissions')) {
            return $this->authenticatedModel($request);
        }

        foreach (config('simple-ticketing.guest_submission_guards') ?: [null] as $guard) {
            $user = $request->user($guard);
            if ($user !== null) {
                abort_unless($user instanceof Model, 403);

                return $user;
            }
        }

        return null;
    }
}
