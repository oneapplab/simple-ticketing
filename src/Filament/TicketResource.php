<?php

namespace Yeknava\SimpleTicketing\Filament;

use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Models\Contracts\HasTenants;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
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
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Enum;
use Yeknava\SimpleTicketing\Filament\Pages\CreateTicket;
use Yeknava\SimpleTicketing\Filament\Pages\ListTickets;
use Yeknava\SimpleTicketing\Filament\Pages\ViewTicket;
use Yeknava\SimpleTicketing\SimpleTicket;
use Yeknava\SimpleTicketing\SimpleTicketMessage;
use Yeknava\SimpleTicketing\TicketAttachments;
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
        $categoryHelp = fn (Get $get): array => config('simple-ticketing.filament.category_help', [])[$get('category')] ?? [];

        return $schema->components([
            Section::make(fn (Get $get): string => __($categoryHelp($get)['title'] ?? ''))
                ->icon(Heroicon::OutlinedInformationCircle)
                ->schema([Text::make(fn (Get $get): string => __($categoryHelp($get)['description'] ?? ''))])
                ->visible(fn (Get $get): bool => filled($categoryHelp($get)))
                ->columnSpanFull(),
            Section::make()->columns(3)->columnSpanFull()->schema([
                TextInput::make('title')->label(__('simple-ticketing::tickets.fields.title'))
                    ->rules($rules['title'])->validationMessages($messages)->required()->columnSpan(['md' => 2]),
                Select::make('category')->label(__('simple-ticketing::tickets.fields.category'))
                    ->options(static::options('categories'))->rules($rules['category'])->validationMessages($messages)
                    ->default(function (): ?string {
                        $category = request()->query('category');

                        return is_string($category) && array_key_exists($category, static::options('categories')) ? $category : null;
                    })->live(),
                ...static::messageFields(),
            ]),
        ]);
    }

    public static function messageFields(): array
    {
        return [
            ToggleButtons::make('type')->label(__('simple-ticketing::tickets.fields.type'))
                ->options([
                    'text' => __('simple-ticketing::tickets.message_types.text'),
                    SimpleTicketMessage::TYPE_IMAGE => __('simple-ticketing::tickets.message_types.image'),
                    SimpleTicketMessage::TYPE_FILE => __('simple-ticketing::tickets.message_types.file'),
                ])->icons([
                    'text' => Heroicon::OutlinedPencilSquare,
                    SimpleTicketMessage::TYPE_IMAGE => Heroicon::OutlinedPhoto,
                    SimpleTicketMessage::TYPE_FILE => Heroicon::OutlinedPaperClip,
                ])->grouped()->default('text')->required()->in(['text', SimpleTicketMessage::TYPE_IMAGE, SimpleTicketMessage::TYPE_FILE])
                ->live()->afterStateUpdated(fn (Set $set) => $set('attachment', null))->columnSpanFull(),
            FileUpload::make('attachment')
                ->key(fn (Get $get): string => 'ticket-attachment-' . $get('type'))
                ->label(fn (Get $get): string => __('simple-ticketing::tickets.' . ($get('type') === SimpleTicketMessage::TYPE_IMAGE ? 'upload_image' : 'upload_file')))
                ->helperText(fn (Get $get): string => __('simple-ticketing::tickets.' . ($get('type') === SimpleTicketMessage::TYPE_IMAGE ? 'image_help' : 'file_help'), [
                    'size' => Number::format(TicketAttachments::maxKilobytes() / 1024, maxPrecision: 1, locale: app()->getLocale()),
                ]))
                ->acceptedFileTypes(fn (Get $get): array => $get('type') === SimpleTicketMessage::TYPE_IMAGE
                    ? TicketAttachments::IMAGE_TYPES : TicketAttachments::FILE_TYPES)
                ->required()->maxFiles(1)->maxSize(TicketAttachments::maxKilobytes(...))->disk(TicketAttachments::disk())->visibility('private')
                ->storeFiles(false)->preventFilePathTampering()->getUploadedFileUsing(null)->imagePreviewHeight('160')
                ->previewable(fn (Get $get): bool => $get('type') === SimpleTicketMessage::TYPE_IMAGE)
                ->visible(fn (Get $get): bool => in_array($get('type'), [SimpleTicketMessage::TYPE_IMAGE, SimpleTicketMessage::TYPE_FILE], true))
                ->columnSpanFull(),
            Textarea::make('body')->label(__('simple-ticketing::tickets.fields.body'))
                ->string()->maxLength(10000)->required(fn (Get $get): bool => $get('type') === 'text')
                ->validationMessages(static::validationMessages())->rows(5)->columnSpanFull(),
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
                TextColumn::make('title')->label(__('simple-ticketing::tickets.fields.title'))->weight('medium')->searchable()->wrap(),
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
                    ViewEntry::make('body')->hiddenLabel()->columnSpanFull()->view('simple-ticketing::message'),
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
        if (filled($tenant?->getAttribute('title'))) {
            return $tenant->getAttribute('title');
        }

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
