<?php

namespace Tests;

use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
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
            ->assertSeeText(['ارسال تیکت', 'نوع پیام', 'تصویر'])->assertDontSeeText('اطلاعات تماس');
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
        Storage::fake('local');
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
            ])
            ->assertFormFieldDoesNotExist('priority')
            ->assertFormFieldDoesNotExist('email')
            ->set('data.priority', 3)
            ->set('data.email', 'submitted-value@example.com')
            ->set('data.tenant_id', TicketPanelTenant::create()->id)
            ->set('data.requester_id', $staff->id)
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $ticket = SimpleTicket::sole();
        $this->assertTrue($ticket->tenant->is($tenant));
        $this->assertTrue($ticket->requester->is($customer));
        $this->assertSame(2, $ticket->priority);
        $this->assertSame('customer@example.com', $ticket->email);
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

        $customerBubble = 'class="simple-ticketing-chat__message simple-ticketing-chat__message--customer"';
        $staffBubble = 'class="simple-ticketing-chat__message simple-ticketing-chat__message--staff"';
        $replyFooter = 'class="simple-ticketing-chat__reply"';
        $this->get('/tenant-admin' . $url)->assertOk()->assertSeeInOrder([
            $customerBubble, 'The total is &lt;b&gt;wrong&lt;/b&gt;.', $staffBubble, 'Please send the invoice number.', $replyFooter,
        ], false);
        $this->actingAs($customer)->get('/portal' . $url)->assertOk()->assertSeeInOrder([
            $customerBubble, 'The total is &lt;b&gt;wrong&lt;/b&gt;.', $staffBubble, 'Please send the invoice number.', $replyFooter,
        ], false);

        $file = UploadedFile::fake()->createWithContent('invoice.pdf', "%PDF-1.4\n");
        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->assertActionHidden('changeStatus')
            ->callAction('reply', data: ['type' => 'file', 'attachment' => $file])
            ->assertHasNoActionErrors();
        $message = $ticket->messages()->latest('id')->firstOrFail();
        $this->assertSame('customer', $message->role);
        $this->assertSame('file', $message->type);
        Storage::disk('local')->assertExists($message->attachment_path);
        $attachmentPath = $url . '/attachments/' . $message->id;
        $this->get('/portal' . $attachmentPath)->assertDownload('invoice.pdf');
        $this->get('/account/support-tickets/' . $ticket->id . '/attachments/' . $message->id)->assertNotFound();

        $this->actingAs($staff, 'support')->get('/tenant-admin' . $url)->assertOk()
            ->assertSee('href="' . url('/tenant-admin' . $attachmentPath) . '"', false);
        $this->get('/tenant-admin' . $attachmentPath)->assertDownload('invoice.pdf');
        $this->get('/admin/support-tickets/' . $ticket->id . '/attachments/' . $message->id)->assertNotFound();
        $this->get('/tenant-admin' . $url)->assertOk();

        Livewire::test(ViewTicket::class, ['record' => $ticket->id])
            ->callAction('changeStatus', data: ['status' => 'closed'])
            ->assertHasNoActionErrors()
            ->assertActionHidden('reply')
            ->assertDontSee($replyFooter, false);
        $this->assertSame(TicketStatus::Closed, $ticket->fresh()->status);
    }

    public function test_initial_image_and_category_help_are_available_through_the_panel(): void
    {
        Storage::fake('local');
        config(['simple-ticketing.filament.category_help.payment' => [
            'title' => 'Payment instructions',
            'description' => 'Include the transfer reference.',
        ]]);
        $tenant = TicketPanelTenant::create();
        $customer = TicketPanelUser::create();
        $customer->tenantIds = [$tenant->id];
        $portal = "/portal/{$tenant->id}/support-tickets";
        $this->actingAs($customer)->get("$portal/create?category=payment")
            ->assertOk()->assertSeeText('Include the transfer reference.');

        Livewire::withQueryParams(['category' => 'payment'])->test(CreateTicket::class)
            ->assertFormSet(['category' => 'payment', 'type' => 'text'])
            ->assertFormFieldIsHidden('ticket-attachment-text')
            ->fillForm(['title' => 'Payment', 'type' => 'image'])
            ->assertFormFieldIsVisible('ticket-attachment-image')
            ->call('create')->assertHasFormErrors(['attachment' => 'required'])
            ->fillForm(['attachment' => UploadedFile::fake()->image('receipt.png')])
            ->call('create')->assertHasNoFormErrors()->assertRedirect();

        $ticket = SimpleTicket::sole();
        $message = $ticket->messages()->sole();
        $path = "$portal/{$ticket->id}/attachments/{$message->id}";
        $this->get("$portal/{$ticket->id}")->assertOk()->assertSee('src="' . url($path) . '"', false);
        $this->get($path)->assertOk()->assertHeader('Content-Type', 'image/png');

        $other = TicketPanelUser::create();
        $other->tenantIds = [$tenant->id];
        $this->actingAs($other)->get($path)->assertNotFound();

        $staff = TicketPanelUser::create();
        $staff->staff = true;
        Gate::define('manage-simple-tickets', fn (TicketPanelUser $user): bool => $user->staff);
        $this->actingAs($staff, 'support')->get("/admin/support-tickets/{$ticket->id}/attachments/{$message->id}")
            ->assertOk()->assertHeader('Content-Type', 'image/png');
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

    public function getEmailAttribute(): string
    {
        return 'customer@example.com';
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
