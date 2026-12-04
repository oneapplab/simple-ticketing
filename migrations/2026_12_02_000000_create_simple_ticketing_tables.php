<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simple_tickets', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('title', 200);
            $table->string('status', 20)->default('open');
            $table->string('category', 100)->nullable();
            $table->unsignedSmallInteger('priority')->nullable();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('requester_type', 191)->nullable();
            $table->string('requester_id', 64)->nullable();
            $table->string('assignee_type', 191)->nullable();
            $table->string('assignee_id', 64)->nullable();
            $table->string('source_type', 191)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->string('tenant_type', 191)->nullable();
            $table->string('tenant_id', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['requester_type', 'requester_id'], 'simple_tickets_requester_index');
            $table->index(['assignee_type', 'assignee_id'], 'simple_tickets_assignee_index');
            $table->index(['source_type', 'source_id'], 'simple_tickets_source_index');
            $table->index(['tenant_type', 'tenant_id', 'updated_at', 'id'], 'simple_tickets_tenant_index');
            $table->index(['status', 'updated_at', 'id']);
            $table->index(['updated_at', 'id']);
        });

        Schema::create('simple_ticket_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('ticket_id')->constrained('simple_tickets')->cascadeOnDelete();
            $table->string('author_type', 191)->nullable();
            $table->string('author_id', 64)->nullable();
            $table->string('role', 20);
            $table->string('type', 20)->nullable();
            $table->text('body');
            $table->timestamps();

            $table->index(['ticket_id', 'id']);
        });

        Schema::create('simple_ticket_participants', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('ticket_id')->constrained('simple_tickets')->cascadeOnDelete();
            $table->string('user_type', 191);
            $table->string('user_id', 64);
            $table->timestamps();

            $table->unique(['ticket_id', 'user_type', 'user_id'], 'simple_ticket_participants_membership');
            $table->index(['user_type', 'user_id'], 'simple_ticket_participants_user_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simple_ticket_participants');
        Schema::dropIfExists('simple_ticket_messages');
        Schema::dropIfExists('simple_tickets');
    }
};
