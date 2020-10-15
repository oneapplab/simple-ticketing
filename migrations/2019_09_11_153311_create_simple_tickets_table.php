<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateSimpleTicketsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('simple_tickets', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('title', 200)->nullable();
            $table->text('body');
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('status')->nullable();
            $table->bigInteger('user_id')->unsigned()->nullable();
            $table->string('assigned_to_email')->nullable();
            $table->bigInteger('assigned_to_user_id')->unsigned()->nullable();
            $table->bigInteger('respond_by_user_id')->unsigned()->nullable();
            $table->string('respond_via')->nullable();
            $table->text('respond_message')->nullable();
            $table->string('category')->nullable();
            $table->tinyInteger('priority')->unsigned()->nullable();
            $table->text('file')->nullable();
            $table->bigInteger('refer_ticket_id')->unsigned()->nullable();
            $table->foreign('refer_ticket_id')->references('id')->on('simple_tickets');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('simple_tickets');
    }
}
