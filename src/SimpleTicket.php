<?php

namespace Yeknava\SimpleTicketing;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SimpleTicket extends Model
{
    use HasUlids;

    protected $fillable = ['title', 'category', 'priority', 'name', 'email', 'phone', 'metadata'];

    protected $attributes = ['status' => TicketStatus::Open->value];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'priority' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SimpleTicketMessage::class, 'ticket_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(TicketParticipant::class, 'ticket_id');
    }

    public function requester(): MorphTo
    {
        return $this->morphTo();
    }

    public function assignee(): MorphTo
    {
        return $this->morphTo();
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function tenant(): MorphTo
    {
        return $this->morphTo();
    }

    #[Scope]
    protected function forTenant(Builder $query, ?Model $tenant): void
    {
        $query->where([
            'tenant_type' => $tenant?->getMorphClass(),
            'tenant_id' => $tenant === null ? null : (string) $tenant->getKey(),
        ]);
    }

    #[Scope]
    protected function visibleTo(Builder $query, Model $user): void
    {
        $type = $user->getMorphClass();
        $id = (string) $user->getKey();

        $query->where(function (Builder $tickets) use ($type, $id): void {
            $tickets->where(['requester_type' => $type, 'requester_id' => $id])
                ->orWhereHas('participants', fn (Builder $participants) => $participants->where(['user_type' => $type, 'user_id' => $id]));
        });
    }
}
