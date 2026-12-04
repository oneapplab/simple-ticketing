<?php

namespace Tests;

use Illuminate\Http\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use Yeknava\SimpleTicketing\TicketNotification;

class TicketRoutesTest extends TicketingTestCase
{
    public function test_routes_are_disabled_by_default(): void
    {
        $this->getJson('/tickets/catalog')->assertNotFound();
        $this->postJson('/tickets', ['title' => 'Help', 'body' => 'Question'])->assertNotFound();
    }

    #[DefineEnvironment('enableGuestSubmission')]
    public function test_a_guest_can_submit_with_an_email_but_cannot_read_the_ticket(): void
    {
        $input = ['title' => 'Help', 'body' => 'Question'];
        $this->postJson('/support/requests', $input)->assertUnprocessable()->assertJsonValidationErrors('email');
        $id = $this->postJson('/support/requests', $input + ['email' => 'customer@example.com'])
            ->assertCreated()->json('ticket_id');

        $this->getJson('/tickets/catalog')->assertNotFound();
        $this->getJson('/support/requests/catalog')->assertOk()->assertJsonStructure(['categories', 'priorities']);
        $this->getJson("/support/requests/{$id}")->assertUnauthorized();
        $this->actingAs(UserModel::create())->getJson("/support/requests/{$id}")->assertNotFound();
        $this->getJson('/support/requests/123')->assertNotFound();
    }

    #[DefineEnvironment('enableGuestSubmissionWithApiGuard')]
    public function test_guest_enabled_intake_keeps_the_requester_when_a_named_guard_authenticates(): void
    {
        $user = UserModel::create();
        Auth::viaRequest('ticket-token', fn (Request $request) => $request->bearerToken() === 'test-token' ? $user : null);
        $input = ['title' => 'Help', 'body' => 'Question'];
        $this->postJson('/support/requests', $input)->assertUnprocessable()->assertJsonValidationErrors('email');

        $headers = ['Authorization' => 'Bearer test-token'];
        $id = $this->postJson('/support/requests', $input, $headers)->assertCreated()->json('ticket_id');

        $this->getJson("/support/requests/{$id}", $headers)->assertOk()->assertJsonPath('data.id', $id);
        $this->assertDatabaseHas('simple_tickets', ['id' => $id, 'requester_type' => UserModel::class, 'requester_id' => $user->id]);
    }

    #[DefineEnvironment('enableEmailOnlyMode')]
    public function test_email_only_mode_exposes_only_intake_and_catalog(): void
    {
        Notification::fake();
        config(['simple-ticketing.admin_email' => 'staff@example.com']);
        $this->postJson('/support/requests', [
            'title' => 'Help',
            'body' => 'Question',
            'email' => 'customer@example.com',
            'phone' => '+12025550123',
        ])->assertOk()->assertExactJson(['ticket_id' => null]);

        $this->getJson('/support/requests/catalog')->assertOk();
        $this->getJson('/support/requests/staff')->assertNotFound();
        $this->assertDatabaseCount('simple_tickets', 0);
        $this->assertDatabaseCount('simple_ticket_messages', 0);
        Notification::assertSentOnDemand(TicketNotification::class, function (TicketNotification $notification, array $channels, AnonymousNotifiable $recipient) {
            return $recipient->routeNotificationFor('mail') === 'staff@example.com'
                && $notification->toMail($recipient)->introLines === ['Question', 'Email: customer@example.com', 'Phone: +12025550123'];
        });
    }

    protected function enableGuestSubmission($app): void
    {
        $app['config']->set('simple-ticketing.use_routes', true);
        $app['config']->set('simple-ticketing.allow_guest_submissions', true);
        $app['config']->set('simple-ticketing.route_base_path', 'support/requests');
    }

    protected function enableEmailOnlyMode($app): void
    {
        $this->enableGuestSubmission($app);
        $app['config']->set('simple-ticketing.store_in_database', false);
    }

    protected function enableGuestSubmissionWithApiGuard($app): void
    {
        $this->enableGuestSubmission($app);
        $app['config']->set('auth.guards.ticket-api', ['driver' => 'ticket-token']);
        $app['config']->set('simple-ticketing.auth_middleware', ['auth:ticket-api']);
        $app['config']->set('simple-ticketing.guest_submission_guards', ['ticket-api']);
    }
}
