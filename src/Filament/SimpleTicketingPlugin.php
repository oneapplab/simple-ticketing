<?php

namespace Yeknava\SimpleTicketing\Filament;

use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Panel;

final class SimpleTicketingPlugin implements Plugin
{
    private const ID = 'simple-ticketing';

    private function __construct(
        public readonly bool $staff,
        public readonly bool $allTenants = false,
    ) {
    }

    public static function forUsers(): self
    {
        return new self(staff: false);
    }

    public static function forAdmins(bool $acrossTenants = false): self
    {
        return new self(staff: true, allTenants: $acrossTenants);
    }

    public static function current(): ?self
    {
        $panel = Filament::getCurrentPanel();

        return $panel?->hasPlugin(self::ID) ? $panel->getPlugin(self::ID) : null;
    }

    public function getId(): string
    {
        return self::ID;
    }

    public function register(Panel $panel): void
    {
        $panel->resources([TicketResource::class]);
    }

    public function boot(Panel $panel): void
    {
    }
}
