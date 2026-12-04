<?php

namespace Tests;

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Yeknava\SimpleTicketing\TicketNotification;
use Yeknava\SimpleTicketing\TicketService;

class TicketHttpTest extends TicketingTestCase
{
    private const INPUT = ['title' => 'Invoice issue', 'body' => 'The total is wrong.'];

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('simple-ticketing.use_routes', true);
    }

    public function test_catalog_translates_labels_and_preserves_configured_values(): void
    {
        $categories = config('simple-ticketing.categories');
        $categories[] = ['label' => 'Custom category', 'value' => 'custom'];
        config(['simple-ticketing.categories' => $categories]);

        app()->setLocale('fa');
        $this->getJson('/tickets/catalog')->assertOk()
            ->assertJsonPath('categories.0', ['label' => 'گزارش خطا', 'value' => 'bug'])
            ->assertJsonFragment(['label' => 'Custom category', 'value' => 'custom'])
            ->assertJsonPath('priorities.2', ['label' => 'زیاد', 'value' => 3]);

        app()->setLocale('en');
        $this->getJson('/tickets/catalog')->assertOk()
            ->assertJsonPath('categories.0', ['label' => 'Bug report', 'value' => 'bug'])
            ->assertJsonPath('priorities.2', ['label' => 'High', 'value' => 3]);
    }

    public function test_create_requires_authentication_and_validates_the_catalog_values(): void
    {
        $this->postJson('/tickets', self::INPUT)->assertUnauthorized();
        $this->actingAs(UserModel::create());
        $this->postJson('/tickets', ['category' => 'not configured', 'priority' => 999])
            ->assertUnprocessable()->assertJsonValidationErrors(['title', 'body', 'category', 'priority']);
        $this->assertDatabaseCount('simple_tickets', 0);

        $id = $this->postJson('/tickets', self::INPUT + ['category' => 'bug', 'priority' => 3, 'status' => 'closed', 'metadata' => ['private' => 'value']])
            ->assertCreated()->json('ticket_id');

        $this->getJson("/tickets/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'open')->assertJsonPath('data.priority', 3)
            ->assertJsonMissingPath('data.metadata');
        $this->getJson("/tickets/{$id}/messages")->assertOk()
            ->assertJsonPath('data.0.body', self::INPUT['body'])->assertJsonPath('data.0.type', null);
    }

    public function test_message_types_and_file_addresses_are_preserved_in_the_conversation(): void
    {
        $customer = UserModel::create();
        $staff = UserModel::create();
        Gate::define('manage-simple-tickets', fn (UserModel $user) => $user->is($staff));

        $this->actingAs($customer);
        $this->postJson('/tickets', self::INPUT + ['type' => 'video'])
            ->assertUnprocessable()->assertJsonValidationErrors(['type']);

        $image = ['type' => 'image', 'body' => 'https://example.com/screenshot.png?token=attachment'];
        $id = $this->postJson('/tickets', $image + self::INPUT)->assertCreated()->json('ticket_id');
        $this->postJson("/tickets/{$id}/messages", ['type' => ['image'], 'body' => 'screenshot.png'])
            ->assertUnprocessable()->assertJsonValidationErrors(['type']);

        $file = ['type' => 'file', 'body' => 'invoices/INV-123.pdf'];
        $this->actingAs($staff)->postJson("/tickets/staff/{$id}/messages", $file)
            ->assertCreated()->assertJsonPath('data.type', $file['type'])->assertJsonPath('data.body', $file['body']);

        $this->actingAs($customer)->postJson("/tickets/{$id}/messages", ['type' => null, 'body' => 'Thanks'])
            ->assertCreated()->assertJsonPath('data.type', null);
        $this->getJson("/tickets/{$id}/messages")->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.type', $image['type'])->assertJsonPath('data.0.body', $image['body'])
            ->assertJsonPath('data.1.type', $file['type'])->assertJsonPath('data.1.body', $file['body']);
    }

    public function test_only_owners_and_participants_can_read_or_write_the_conversation(): void
    {
        $owner = UserModel::create();
        $participant = UserModel::create();
        $outsider = UserModel::create();
        $service = app(TicketService::class);
        $ticket = $service->submit(self::INPUT + ['email' => 'customer@example.com'], $owner);
        $other = $service->submit(['title' => 'Another ticket'] + self::INPUT, $outsider);
        $service->addParticipant($ticket, $participant);
        $url = "/tickets/{$ticket->id}";

        $this->actingAs($outsider)->getJson($url)->assertNotFound();
        $this->getJson($url . '/messages')->assertNotFound();
        $this->postJson($url . '/messages', ['body' => 'Unwanted'])->assertNotFound();
        $this->getJson('/tickets')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other->id);

        $this->actingAs($participant)->getJson($url)->assertOk()->assertJsonMissingPath('data.contact');
        $this->postJson($url . '/messages', ['body' => 'Following up', 'role' => 'staff'])
            ->assertCreated()->assertJsonPath('data.role', 'customer');
        $this->getJson('/tickets')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ticket->id);
        $this->actingAs($owner)->getJson($url . '/messages')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.body', 'Following up')->assertJsonMissingPath('data.1.author_id');
    }

    public function test_staff_gate_controls_ticket_listing_replies_and_status(): void
    {
        Notification::fake();
        $service = app(TicketService::class);
        $owner = UserModel::create();
        $staff = UserModel::create();
        $ticket = $service->submit(self::INPUT + ['email' => 'customer@example.com'], $owner);
        $url = "/tickets/staff/{$ticket->id}";

        $this->actingAs($staff)->getJson('/tickets/staff')->assertForbidden();
        Gate::define('manage-simple-tickets', fn (UserModel $user) => $user->is($staff));
        $this->actingAs($owner)->getJson($url)->assertForbidden();
        $this->postJson($url . '/messages', ['body' => 'Unwanted'])->assertForbidden();
        $this->patchJson($url . '/status', ['status' => 'closed'])->assertForbidden();

        $this->actingAs($staff)->getJson($url)->assertOk()->assertJsonPath('data.contact.email', 'customer@example.com');
        $this->getJson('/tickets/staff?status=unknown')->assertUnprocessable();
        $this->getJson('/tickets/staff?status=open')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson($url . '/messages', ['body' => 'Can you share an example?'])
            ->assertCreated()->assertJsonPath('data.role', 'staff');
        Notification::assertSentOnDemand(TicketNotification::class, function (TicketNotification $notification, array $channels, AnonymousNotifiable $recipient) {
            return $recipient->routeNotificationFor('mail') === 'customer@example.com'
                && $notification->toMail($recipient)->introLines === ['Can you share an example?'];
        });

        $this->patchJson($url . '/status', ['status' => 'closed'])->assertOk()->assertJsonPath('data.status', 'closed');
        $this->getJson('/tickets/staff?status=open')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson($url . '/messages', ['body' => 'Closed'])->assertConflict();
        $this->patchJson($url . '/status', ['status' => 'open'])->assertOk()->assertJsonPath('data.status', 'open');
        $this->actingAs($owner)->postJson("/tickets/{$ticket->id}/messages", ['body' => 'Open again'])->assertCreated();
    }

    public function test_standalone_routes_cannot_access_tenant_conversations(): void
    {
        $owner = UserModel::create();
        $tenant = SourceModel::create();
        $ticket = app(TicketService::class)->submit(self::INPUT, $owner, tenant: $tenant);

        Gate::define('manage-simple-tickets', fn () => true);
        $this->actingAs($owner)->getJson('/tickets')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/tickets/{$ticket->id}")->assertNotFound();
        $this->postJson("/tickets/{$ticket->id}/messages", ['body' => 'Reply'])->assertNotFound();
        $this->getJson('/tickets/staff')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/tickets/staff/{$ticket->id}/messages")->assertNotFound();
        $this->patchJson("/tickets/staff/{$ticket->id}/status", ['status' => 'closed'])->assertNotFound();
    }
}
