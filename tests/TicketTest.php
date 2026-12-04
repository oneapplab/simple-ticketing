<?php

namespace Tests;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use LogicException;
use RuntimeException;
use Yeknava\SimpleTicketing\Exceptions\TicketNotOpen;
use Yeknava\SimpleTicketing\SimpleTicket;
use Yeknava\SimpleTicketing\SimpleTicketMessage;
use Yeknava\SimpleTicketing\TicketNotification;
use Yeknava\SimpleTicketing\TicketService;
use Yeknava\SimpleTicketing\TicketStatus;

class TicketTest extends TicketingTestCase
{
    private const INPUT = ['title' => 'Invoice issue', 'body' => 'The total is wrong.'];

    public function test_a_ticket_has_one_initial_message_and_supports_sources_and_metadata(): void
    {
        $owner = UserModel::create();
        $source = SourceModel::create();
        $service = app(TicketService::class);
        $ticket = $service->submit(self::INPUT, $owner, $source, ['invoice' => 'INV-123'])->fresh();

        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertSame(self::INPUT['title'], $ticket->title);
        $this->assertSame(['invoice' => 'INV-123'], $ticket->metadata);
        $this->assertTrue($ticket->requester->is($owner));
        $this->assertTrue($ticket->source->is($source));
        $this->assertTrue(SimpleTicket::whereMorphedTo('source', $source)->sole()->is($ticket));
        $message = $ticket->messages()->sole();
        $this->assertSame(self::INPUT['body'], $message->body);
        $this->assertSame(SimpleTicketMessage::ROLE_CUSTOMER, $message->role);
        $this->assertTrue($message->author->is($owner));
    }

    public function test_staff_and_participant_replies_share_one_history_and_assignment_can_be_cleared(): void
    {
        $service = app(TicketService::class);
        $owner = UserModel::create();
        $staff = UserModel::create();
        $participant = UserModel::create();
        $ticket = $service->submit(self::INPUT, $owner);

        $this->assertTrue($service->assign($ticket, $staff)->fresh()->assignee->is($staff));
        $this->assertNull($service->assign($ticket, null)->fresh()->assignee);
        $first = $service->addParticipant($ticket, $participant);
        $this->assertTrue($service->addParticipant($ticket, $participant)->is($first));
        $this->assertSame(1, $ticket->participants()->count());

        $staffMessage = $service->staffReply($ticket, 'Can you share an example?', $staff);
        $reply = $service->reply($ticket, 'Here is an example.', $participant);
        $this->assertSame(SimpleTicketMessage::ROLE_STAFF, $staffMessage->role);
        $this->assertTrue($reply->author->is($participant));
        $this->assertSame([self::INPUT['body'], $staffMessage->body, $reply->body], $ticket->messages()->orderBy('id')->pluck('body')->all());

        $this->assertTrue($service->removeParticipant($ticket, $participant));
        $this->assertFalse($service->removeParticipant($ticket, $participant));
        $this->expectException(AuthorizationException::class);
        $service->reply($ticket, 'No longer allowed.', $participant);
    }

    public function test_a_different_model_type_cannot_claim_a_matching_requester_id(): void
    {
        $service = app(TicketService::class);
        $owner = UserModel::create();
        $other = OtherUserModel::findOrFail($owner->id);
        $ticket = $service->submit(self::INPUT, $owner);

        $this->expectException(AuthorizationException::class);
        $service->reply($ticket, 'Other identity', $other);
    }

    public function test_resolved_tickets_are_read_only_until_reopened(): void
    {
        $service = app(TicketService::class);
        $owner = UserModel::create();
        $ticket = $service->submit(self::INPUT, $owner);
        $service->changeStatus($ticket, TicketStatus::Resolved);

        try {
            $service->reply($ticket, 'Still here', $owner);
            $this->fail('A resolved ticket should reject replies.');
        } catch (TicketNotOpen) {
            $this->assertSame(1, $ticket->messages()->count());
        }

        $service->changeStatus($ticket, TicketStatus::Open);
        $service->reply($ticket, 'Continuing', $owner);
        $this->assertSame(2, $ticket->messages()->count());
    }

    public function test_a_failed_message_write_rolls_back_the_ticket(): void
    {
        Notification::fake();
        config(['simple-ticketing.admin_email' => 'staff@example.com']);
        SimpleTicketMessage::creating(fn () => throw new RuntimeException('Message could not be saved'));

        try {
            app(TicketService::class)->submit(self::INPUT, UserModel::create());
            $this->fail('The failed message write should be reported.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Message could not be saved', $exception->getMessage());
        }

        $this->assertDatabaseCount('simple_tickets', 0);
        $this->assertDatabaseCount('simple_ticket_messages', 0);
        Notification::assertNothingSent();
    }

    public function test_notifications_wait_for_the_outer_commit(): void
    {
        Notification::fake();
        config(['simple-ticketing.admin_email' => 'staff@example.com']);
        $connection = (new SimpleTicket())->getConnection();
        $owner = UserModel::create();
        $connection->beginTransaction();

        app(TicketService::class)->submit(self::INPUT, $owner);
        Notification::assertNothingSent();
        $connection->commit();

        Notification::assertSentOnDemand(TicketNotification::class, function (TicketNotification $notification, array $channels, AnonymousNotifiable $recipient) {
            return $recipient->routeNotificationFor('mail') === 'staff@example.com' && $notification->body === self::INPUT['body'];
        });
    }

    public function test_a_mail_failure_does_not_fail_a_stored_submission(): void
    {
        config(['simple-ticketing.admin_email' => 'staff@example.com']);
        $failure = new RuntimeException('Mail transport failed');
        $this->mock(ExceptionHandler::class)->shouldReceive('report')->once()->with($failure);
        Notification::shouldReceive('send')->once()->andThrow($failure);

        $ticket = app(TicketService::class)->submit(self::INPUT, UserModel::create());

        $this->assertTrue($ticket->exists);
        $this->assertSame(1, $ticket->messages()->count());
    }

    public function test_staff_mail_renders_through_laravels_mail_channel(): void
    {
        $service = app(TicketService::class);
        $ticket = $service->submit(self::INPUT + ['email' => 'customer@example.com'], UserModel::create());
        $service->staffReply($ticket, 'We corrected the invoice.', UserModel::create());

        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('customer@example.com', $message->getTo()[0]->getAddress());
        $this->assertStringContainsString('Invoice issue', $message->getSubject());
        $this->assertStringContainsString('We corrected the invoice.', $message->getTextBody());
    }

    public function test_email_only_mode_requires_a_delivery_address(): void
    {
        config(['simple-ticketing.store_in_database' => false]);
        $this->expectException(LogicException::class);

        app(TicketService::class)->submit(self::INPUT, UserModel::create());
    }

    public function test_deleting_a_ticket_cascades_to_messages_and_participants(): void
    {
        $service = app(TicketService::class);
        $ticket = $service->submit(self::INPUT, UserModel::create());
        $service->addParticipant($ticket, UserModel::create());

        $ticket->delete();

        $this->assertDatabaseCount('simple_ticket_messages', 0);
        $this->assertDatabaseCount('simple_ticket_participants', 0);
    }
}

class OtherUserModel extends UserModel
{
}
