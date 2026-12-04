<?php

namespace Yeknava\SimpleTicketing\Filament;

use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Models\Contracts\HasTenants;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Enum;
use Yeknava\SimpleTicketing\Filament\Pages\CreateTicket;
use Yeknava\SimpleTicketing\Filament\Pages\ListTickets;
use Yeknava\SimpleTicketing\Filament\Pages\ViewTicket;
use Yeknava\SimpleTicketing\SimpleTicket;
use Yeknava\SimpleTicketing\SimpleTicketMessage;
use Yeknava\SimpleTicketing\TicketCatalog;
use Yeknava\SimpleTicketing\TicketService;
use Yeknava\SimpleTicketing\TicketStatus;

/** @extends Resource<SimpleTicket> */
final class TicketResource extends Resource
{
    protected static ?string $model = SimpleTicket::class;

    protected static ?string $slug = 'support-tickets';

    protected static ?string $recordTitleAttribute = 'title';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static bool $isScopedToTenant = false;

    public static function getModelLabel(): string
    {
        return __('simple-ticketing::tickets.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('simple-ticketing::tickets.plural_model');
    }

    public static function getViewAnyAuthorizationResponse(): Response
    {
        $panel = Filament::getCurrentPanel();
        $plugin = SimpleTicketingPlugin::current();
        if ($panel === null || $plugin === null || !config('simple-ticketing.store_in_database')) {
            return Response::deny();
        }

        $user = Filament::auth()->user();
        if (!$user instanceof Model || ($user instanceof FilamentUser
            ? !$user->canAccessPanel($panel)
            : !app()->environment('local'))) {
            return Response::deny();
        }

        $tenant = static::currentTenant();
        if ($panel->hasTenancy() && ($tenant === null
            || !$tenant instanceof ($panel->getTenantModel())
            || !$user instanceof HasTenants
            || !$user->canAccessTenant($tenant))) {
            return Response::deny();
        }

        if ($plugin->staff && Gate::forUser($user)->denies('manage-simple-tickets', $tenant === null ? [] : [$tenant])) {
            return Response::deny();
        }

        return parent::getViewAnyAuthorizationResponse();
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        if (!static::canAccess() || static::isStaffPanel()) {
            return Response::deny();
        }

        return parent::getCreateAuthorizationResponse();
    }

    public static function getViewAuthorizationResponse(Model $record): Response
    {
        if (!$record instanceof SimpleTicket || !static::getEloquentQuery()->whereKey($record->getKey())->exists()) {
            return Response::deny();
        }

        return parent::getViewAuthorizationResponse($record);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        if (!static::canAccess()) {
            return $query->whereRaw('1 = 0');
        }

        if (static::isAcrossTenants()) {
            return $query->with('tenant');
        }

        $query->forTenant(static::currentTenant());

        return static::isStaffPanel() ? $query : $query->visibleTo(static::actor());
    }

    public static function currentTenant(): ?Model
    {
        return Filament::getCurrentPanel()?->hasTenancy() ? Filament::getTenant() : null;
    }

    public static function actor(): Model
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof Model, 403);

        return $user;
    }

    public static function isStaffPanel(): bool
    {
        return SimpleTicketingPlugin::current()?->staff ?? false;
    }

    private static function isAcrossTenants(): bool
    {
        return !Filament::getCurrentPanel()?->hasTenancy()
            && SimpleTicketingPlugin::current()?->allTenants === true;
    }

    public static function form(Schema $schema): Schema
    {
        $rules = app(TicketService::class)->submissionRules(guest: false);
        $messages = static::validationMessages();

        return $schema->components([
            TextInput::make('title')->label(__('simple-ticketing::tickets.fields.title'))
                ->rules($rules['title'])->validationMessages($messages)->markAsRequired()->columnSpanFull(),
            Select::make('category')->label(__('simple-ticketing::tickets.fields.category'))
                ->options(static::options('categories'))->rules($rules['category'])->validationMessages($messages),
            Select::make('priority')->label(__('simple-ticketing::tickets.fields.priority'))
                ->options(static::options('priorities'))->rules($rules['priority'])->validationMessages($messages),
            ...static::messageFields($rules),
            Section::make(__('simple-ticketing::tickets.sections.contact'))
                ->schema([
                    TextInput::make('name')->label(__('simple-ticketing::tickets.fields.name'))
                        ->default(fn () => static::actor()->getAttribute('name'))
                        ->rules($rules['name'])->validationMessages($messages)
                        ->markAsRequired(in_array('required', $rules['name'], true)),
                    TextInput::make('email')->label(__('simple-ticketing::tickets.fields.email'))
                        ->email()->default(fn () => static::actor()->getAttribute('email'))
                        ->rules($rules['email'])->validationMessages($messages)
                        ->markAsRequired(in_array('required', $rules['email'], true)),
                    TextInput::make('phone')->label(__('simple-ticketing::tickets.fields.phone'))
                        ->tel()->rules($rules['phone'])->validationMessages($messages)
                        ->markAsRequired(in_array('required', $rules['phone'], true)),
                ])->columns(2)->columnSpanFull(),
        ]);
    }

    public static function messageFields(array $rules): array
    {
        $messages = static::validationMessages();

        return [
            Select::make('type')->label(__('simple-ticketing::tickets.fields.type'))
                ->placeholder(__('simple-ticketing::tickets.message_types.text'))->options([
                    SimpleTicketMessage::TYPE_IMAGE => __('simple-ticketing::tickets.message_types.image'),
                    SimpleTicketMessage::TYPE_FILE => __('simple-ticketing::tickets.message_types.file'),
                ])->rules($rules['type'])->validationMessages($messages)->columnSpanFull(),
            Textarea::make('body')->label(__('simple-ticketing::tickets.fields.body'))
                ->rules($rules['body'])->validationMessages($messages)->markAsRequired()->rows(6)->columnSpanFull(),
        ];
    }

    public static function validationMessages(): array
    {
        $translations = Lang::get('simple-ticketing::validation', fallback: false);
        $messages = [];

        if (is_array($translations)) {
            foreach ($translations as $rule => $message) {
                if (!Lang::hasForLocale("validation.{$rule}")) {
                    $name = $rule === 'enum' ? Enum::class : Str::before($rule, '.');
                    $messages[$name] = $message;
                }
            }
        }

        return $messages;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label(__('simple-ticketing::tickets.fields.title'))->searchable()->wrap(),
                TextColumn::make('status')->label(__('simple-ticketing::tickets.fields.status'))->badge(),
                TextColumn::make('category')->label(__('simple-ticketing::tickets.fields.category'))
                    ->formatStateUsing(fn ($state) => static::options('categories')[$state] ?? $state),
                TextColumn::make('priority')->label(__('simple-ticketing::tickets.fields.priority'))
                    ->formatStateUsing(fn ($state) => static::options('priorities')[$state] ?? $state),
                TextColumn::make('tenant_label')->label(__('simple-ticketing::tickets.fields.tenant'))->state(static::tenantLabel(...))
                    ->visible(static::isAcrossTenants(...)),
                TextColumn::make('updated_at')->label(__('simple-ticketing::tickets.fields.updated_at'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('simple-ticketing::tickets.fields.status'))->options(TicketStatus::class),
                SelectFilter::make('category')->label(__('simple-ticketing::tickets.fields.category'))->options(static::options('categories')),
                SelectFilter::make('priority')->label(__('simple-ticketing::tickets.fields.priority'))->options(static::options('priorities')),
            ])
            ->defaultSort('updated_at', 'desc')
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('simple-ticketing::tickets.sections.details'))->columns(3)->columnSpanFull()->schema([
                TextEntry::make('status')->label(__('simple-ticketing::tickets.fields.status'))->badge(),
                TextEntry::make('category')->label(__('simple-ticketing::tickets.fields.category'))
                    ->formatStateUsing(fn ($state) => static::options('categories')[$state] ?? $state)->placeholder('—'),
                TextEntry::make('priority')->label(__('simple-ticketing::tickets.fields.priority'))
                    ->formatStateUsing(fn ($state) => static::options('priorities')[$state] ?? $state)->placeholder('—'),
                TextEntry::make('tenant_label')->label(__('simple-ticketing::tickets.fields.tenant'))->state(static::tenantLabel(...))
                    ->visible(static::isAcrossTenants(...)),
            ]),
            Section::make(__('simple-ticketing::tickets.sections.requester'))
                ->visible(static::isStaffPanel(...))->columns(3)->columnSpanFull()->schema([
                    TextEntry::make('name')->label(__('simple-ticketing::tickets.fields.name'))->placeholder('—'),
                    TextEntry::make('email')->label(__('simple-ticketing::tickets.fields.email'))->placeholder('—'),
                    TextEntry::make('phone')->label(__('simple-ticketing::tickets.fields.phone'))->placeholder('—'),
                ]),
            RepeatableEntry::make('messages')->label(__('simple-ticketing::tickets.sections.conversation'))->columnSpanFull()
                ->state(fn (SimpleTicket $record) => $record->messages()->orderBy('id')->get())
                ->columns(2)->schema([
                    TextEntry::make('role')->hiddenLabel()->badge()
                        ->color(fn (string $state): string => $state === SimpleTicketMessage::ROLE_STAFF ? 'info' : 'gray')
                        ->formatStateUsing(fn (string $state): string => $state === SimpleTicketMessage::ROLE_STAFF
                            ? __('simple-ticketing::tickets.roles.staff')
                            : __('simple-ticketing::tickets.roles.customer')),
                    TextEntry::make('created_at')->label(__('simple-ticketing::tickets.fields.created_at'))->dateTime()->hiddenLabel(),
                    TextEntry::make('body')->columnSpanFull()
                        ->label(fn (SimpleTicketMessage $record): string => match ($record->type) {
                            SimpleTicketMessage::TYPE_IMAGE => __('simple-ticketing::tickets.message_types.image'),
                            SimpleTicketMessage::TYPE_FILE => __('simple-ticketing::tickets.message_types.file'),
                            default => __('simple-ticketing::tickets.fields.body'),
                        })
                        ->hiddenLabel(fn (SimpleTicketMessage $record): bool => $record->type === null)
                        ->formatStateUsing(fn (string $state): HtmlString => new HtmlString(nl2br(e($state))))
                        ->url(
                            fn (SimpleTicketMessage $record): ?string => $record->type !== null && Str::isUrl($record->body, ['http', 'https'])
                                ? $record->body
                                : null,
                            shouldOpenInNewTab: true,
                        )
                        ->extraAttributes(['style' => 'overflow-wrap: anywhere']),
                ]),
        ]);
    }

    private static function options(string $catalog): array
    {
        return array_column(TicketCatalog::entries($catalog), 'label', 'value');
    }

    private static function tenantLabel(SimpleTicket $record): string|Htmlable
    {
        $tenant = $record->tenant;
        if ($tenant instanceof HasName || filled($tenant?->getAttributeValue('name'))) {
            return Filament::getTenantName($tenant);
        }

        return $record->tenant_id ?? __('simple-ticketing::tickets.no_tenant');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTickets::route('/'),
            'create' => CreateTicket::route('/create'),
            'view' => ViewTicket::route('/{record}'),
        ];
    }
}
