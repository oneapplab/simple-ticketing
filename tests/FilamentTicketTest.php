<?php

namespace Tests;

use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Yeknava\SimpleTicketing\Filament\Pages\CreateTicket;
use Yeknava\SimpleTicketing\Filament\Pages\ListTickets;
use Yeknava\SimpleTicketing\Filament\Pages\ViewTicket;
use Yeknava\SimpleTicketing\Filament\SimpleTicketingPlugin;
use Yeknava\SimpleTicketing\SimpleTicket;
use Yeknava\SimpleTicketing\TicketNotification;
use Yeknava\SimpleTicketing\TicketService;
use Yeknava\SimpleTicketing\TicketStatus;

class FilamentTicketTest extends TicketingTestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            ...parent::getPackageProviders($app),
            \BladeUI\Icons\BladeIconsServiceProvider::class,
            \BladeUI\Heroicons\BladeHeroiconsServiceProvider::class,
            \RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider::class,
            \Livewire\LivewireServiceProvider::class,
            \Filament\Support\SupportServiceProvider::class,
            \Filament\Actions\ActionsServiceProvider::class,
            \Filament\FilamentServiceProvider::class,
            \Filament\Forms\FormsServiceProvider::class,
            \Filament\Infolists\InfolistsServiceProvider::class,
            \Filament\Notifications\NotificationsServiceProvider::class,
            \Filament\Schemas\SchemasServiceProvider::class,
            \Filament\Tables\TablesServiceProvider::class,
            TicketTestPanels::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('auth.providers.users.model', TicketPanelUser::class);
        $app['config']->set('auth.guards.support', ['driver' => 'session', 'provider' => 'users']);
    }

    public function test_ticket_pages_follow_the_filament_locale(): void
    {
        $customer = TicketPanelUser::create();
        $ticket = app(TicketService::class)->submit([
            'title' => 'Invoice issue',
            'body' => 'https://example.com/invoice.pdf',
            'type' => 'file',
            'category' => 'bug',
            'priority' => 3,
        ], $customer);
        $url = '/account/support-tickets';

        app()->setLocale('fa');

        $this->actingAs($customer)->get($url)->assertOk()->assertSee('dir="rtl"', false)
            ->assertSeeText(['تیکت‌ها', 'تیکت جدید', 'آخرین فعالیت', 'گزارش خطا', 'زیاد', 'Invoice issue']);
        $this->get("$url/create")->assertOk()
            ->assertSeeText(['ارسال تیکت', 'نوع پیام', 'اطلاعات تماس', 'تصویر']);
        Livewire::test(CreateTicket::class)->call('create')
            ->assertHasFormErrors(['title' => 'required', 'body' => 'required'])
            ->assertSee('وارد کردن عنوان الزامی است.');
        $this->get("$url/{$ticket->id}")->assertOk()
            ->assertSeeText(['جزئیات تیکت', 'گفت‌وگو', 'مشتری', 'فایل', 'پاسخ']);

        $conversation = Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->mountAction('reply')
            ->assertActionMounted('reply');
        $this->assertSame('ارسال پاسخ', $conversation->instance()->getMountedAction()->getModalSubmitActionLabel());
        $conversation->callMountedAction()->assertHasActionErrors(['body' => 'required']);
        $this->assertContains('وارد کردن پیام الزامی است.', $conversation->instance()->getErrorBag()->all());

        $staff = TicketPanelUser::create();
        $staff->staff = true;
        Gate::define('manage-simple-tickets', fn (TicketPanelUser $user) => $user->staff);
        $this->actingAs($staff, 'support')->get("/standalone-admin/support-tickets/{$ticket->id}")->assertOk()
            ->assertSeeText(['اطلاعات تماس درخواست‌دهنده', 'تغییر وضعیت']);
        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->callAction('changeStatus', data: ['status' => 'closed'])
            ->assertHasNoActionErrors()
            ->assertNotified('وضعیت به‌روزرسانی شد');

        app()->setLocale('en');
        $this->actingAs($customer)->get($url)->assertOk()
            ->assertSeeText(['Tickets', 'New ticket', 'Bug report', 'High', 'Closed']);
    }

    public function test_customer_opens_a_ticket_and_exchanges_replies_with_support(): void
    {
        Notification::fake();
        $tenant = TicketPanelTenant::create();
        $customer = TicketPanelUser::create();
        $customer->tenantIds = [$tenant->id];
        $staff = TicketPanelUser::create();
        $staff->staff = true;
        $staff->tenantIds = [$tenant->id];
        Gate::define('manage-simple-tickets', fn (TicketPanelUser $user, ?TicketPanelTenant $current = null) =>
            $user->staff && $current?->is($tenant));

        $this->actingAs($customer);
        $this->get("/portal/{$tenant->id}/support-tickets/create")->assertOk()->assertSee('Submit ticket');

        Livewire::test(CreateTicket::class)
            ->call('create')
            ->assertHasFormErrors(['title' => 'required', 'body' => 'required'])
            ->fillForm([
                'title' => 'Invoice issue',
                'body' => 'The total is <b>wrong</b>.',
                'category' => 'bug',
                'priority' => 3,
                'email' => 'customer@example.com',
            ])
            ->set('data.tenant_id', TicketPanelTenant::create()->id)
            ->set('data.requester_id', $staff->id)
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $ticket = SimpleTicket::sole();
        $this->assertTrue($ticket->tenant->is($tenant));
        $this->assertTrue($ticket->requester->is($customer));
        $url = "/{$tenant->id}/support-tickets/{$ticket->id}";
        $this->get('/portal' . $url)->assertOk()
            ->assertSee('The total is &lt;b&gt;wrong&lt;/b&gt;.', false)
            ->assertDontSee('Requester contact');

        $this->actingAs($staff, 'support');
        $this->get('/tenant-admin' . $url)->assertOk()->assertSee('customer@example.com');
        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->assertActionVisible('reply')
            ->callAction('reply', data: ['body' => 'Please send the invoice number.'])
            ->assertHasNoActionErrors()
            ->assertSee('Please send the invoice number.');

        $message = $ticket->messages()->latest('id')->firstOrFail();
        $this->assertSame('staff', $message->role);
        $this->assertTrue($message->author->is($staff));
        Notification::assertSentOnDemand(
            TicketNotification::class,
            fn (TicketNotification $notification, array $channels, AnonymousNotifiable $recipient) =>
                $recipient->routeNotificationFor('mail') === 'customer@example.com'
                && $notification->body === 'Please send the invoice number.',
        );

        $this->actingAs($customer)->get('/portal' . $url)->assertOk()->assertSee('Please send the invoice number.');
        $fileUrl = 'https://example.com/invoices/INV-123.pdf';
        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->assertActionHidden('changeStatus')
            ->callAction('reply', data: ['type' => 'file', 'body' => $fileUrl])
            ->assertHasNoActionErrors();
        $message = $ticket->messages()->latest('id')->firstOrFail();
        $this->assertSame('customer', $message->role);
        $this->assertSame('file', $message->type);

        $this->actingAs($staff, 'support')->get('/tenant-admin' . $url)->assertOk()
            ->assertSee('href="' . $fileUrl . '"', false);
        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->callAction('changeStatus', data: ['status' => 'closed'])
            ->assertHasNoActionErrors()
            ->assertActionHidden('reply');
        $this->assertSame(TicketStatus::Closed, $ticket->fresh()->status);
    }

    public function test_customer_and_staff_queries_are_scoped_before_opening_a_conversation(): void
    {
        $tenant = TicketPanelTenant::create();
        $otherTenant = TicketPanelTenant::create();
        $customer = TicketPanelUser::create();
        $customer->tenantIds = [$tenant->id, $otherTenant->id];
        $otherCustomer = TicketPanelUser::create();
        $otherCustomer->tenantIds = [$tenant->id];

        $tickets = app(TicketService::class);
        $own = $tickets->submit(['title' => 'Owned ticket', 'body' => 'Hello'], $customer, tenant: $tenant);
        $shared = $tickets->submit(['title' => 'Shared ticket', 'body' => 'Hello'], $otherCustomer, tenant: $tenant);
        $unrelated = $tickets->submit(['title' => 'Unrelated ticket', 'body' => 'Hello'], $otherCustomer, tenant: $tenant);
        $other = $tickets->submit(['title' => 'Other tenant ticket', 'body' => 'Hello'], $customer, tenant: $otherTenant);
        $sameKey = $tickets->submit(['title' => 'Other tenant type', 'body' => 'Hello'], $customer, tenant: SourceModel::findOrFail($tenant->id));
        $unscoped = $tickets->submit(['title' => 'Ticket without tenant', 'body' => 'Hello'], $customer);
        $tickets->addParticipant($shared, $customer);

        $this->actingAs($customer);
        $portal = "/portal/{$tenant->id}/support-tickets";
        $this->get($portal)->assertOk()->assertSee('New ticket');
        Livewire::test(ListTickets::class)
            ->assertCanSeeTableRecords([$own, $shared])
            ->assertCanNotSeeTableRecords([$unrelated, $other, $sameKey, $unscoped]);
        $this->get("$portal/{$shared->id}")->assertOk();
        $this->get("$portal/{$unrelated->id}")->assertNotFound();
        $this->get("$portal/{$other->id}")->assertNotFound();
        $this->get("/portal/{$otherTenant->id}/support-tickets/{$other->id}")->assertOk();
        $this->get("/account/support-tickets/{$unscoped->id}")->assertOk();
        $this->get("/account/support-tickets/{$own->id}")->assertNotFound();

        $admin = "/tenant-admin/{$tenant->id}/support-tickets";
        $this->actingAs($customer, 'support')->get($admin)->assertForbidden();

        $staff = TicketPanelUser::create();
        $staff->staff = true;
        $staff->tenantIds = [$tenant->id];
        Gate::define('manage-simple-tickets', fn (TicketPanelUser $user) => $user->staff);
        $this->actingAs($staff, 'support')->get($admin)->assertOk()->assertDontSee('New ticket');
        Livewire::test(ListTickets::class)
            ->assertCanSeeTableRecords([$own, $shared, $unrelated])
            ->assertCanNotSeeTableRecords([$other, $sameKey, $unscoped]);
        $this->get("$admin/{$other->id}")->assertNotFound();
        $this->get("$admin/create")->assertForbidden();
        $this->get("/tenant-admin/{$otherTenant->id}/support-tickets")->assertNotFound();
        $this->get("/admin/support-tickets/{$other->id}")->assertOk()->assertSee($otherTenant->getFilamentName());
        $this->get("/standalone-admin/support-tickets/{$other->id}")->assertNotFound();
        $this->get("/standalone-admin/support-tickets/{$unscoped->id}")->assertOk();

        Filament::setCurrentPanel(Filament::getPanel('portal'));
        Filament::setTenant(null, isQuiet: true);
        $this->actingAs($customer);
        Livewire::test(CreateTicket::class)->assertForbidden();
    }

    public function test_livewire_updates_recheck_tenant_membership_before_sending_a_reply(): void
    {
        $tenant = TicketPanelTenant::create();
        $customer = TicketPanelUser::create();
        $customer->tenantIds = [$tenant->id];
        $ticket = app(TicketService::class)->submit(['title' => 'Help', 'body' => 'Question'], $customer, tenant: $tenant);
        $page = $this->actingAs($customer)->get("/portal/{$tenant->id}/support-tickets/{$ticket->id}")->assertOk();

        preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
        $snapshot = collect($matches[1])
            ->map(fn (string $encoded): string => html_entity_decode($encoded, ENT_QUOTES, 'UTF-8'))
            ->first(fn (string $value): bool => isset(json_decode($value, true)['data']['record']));
        $this->assertIsString($snapshot);

        Filament::setTenant(null, isQuiet: true);
        $updateUri = Livewire::getUpdateUri();
        $headers = ['X-Livewire' => 'true'];
        $mounted = $this->postJson($updateUri, ['components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'mountAction', 'params' => ['reply']]],
        ]]], $headers)->assertOk()->json('components.0.snapshot');
        $this->assertIsString($mounted);

        $customer->tenantIds = [];
        $this->postJson($updateUri, ['components' => [[
            'snapshot' => $mounted,
            'updates' => ['mountedActions.0.data.body' => 'Follow-up'],
            'calls' => [['path' => '', 'method' => 'callMountedAction', 'params' => []]],
        ]]], $headers)->assertNotFound();

        $this->assertSame(1, $ticket->messages()->count());
    }
}

class TicketPanelUser extends UserModel implements FilamentUser, HasName, HasTenants
{
    public bool $staff = false;

    public array $tenantIds = [];

    public function getFilamentName(): string
    {
        return 'User ' . $this->getKey();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return in_array($tenant->getKey(), $this->tenantIds, true);
    }

    public function getTenants(Panel $panel): Collection
    {
        return TicketPanelTenant::whereKey($this->tenantIds)->get();
    }
}

class TicketPanelTenant extends SourceModel implements HasName
{
    public function getFilamentName(): string
    {
        return 'Workspace ' . $this->getKey();
    }
}

class TicketTestPanels extends ServiceProvider
{
    public function register(): void
    {
        foreach ([
            'portal' => [SimpleTicketingPlugin::forUsers(), true, 'web'],
            'account' => [SimpleTicketingPlugin::forUsers(), false, 'web'],
            'tenant-admin' => [SimpleTicketingPlugin::forAdmins(), true, 'support'],
            'admin' => [SimpleTicketingPlugin::forAdmins(acrossTenants: true), false, 'support'],
            'standalone-admin' => [SimpleTicketingPlugin::forAdmins(), false, 'support'],
        ] as $id => [$plugin, $tenancy, $guard]) {
            Filament::registerPanel(function () use ($id, $plugin, $tenancy, $guard): Panel {
                $panel = Panel::make()->id($id)->path($id)
                    ->default($id === 'portal')->middleware(['web'])->authGuard($guard)
                    ->authMiddleware([Authenticate::class])->plugin($plugin);

                return $tenancy ? $panel->tenant(TicketPanelTenant::class) : $panel;
            });
        }
    }
}
