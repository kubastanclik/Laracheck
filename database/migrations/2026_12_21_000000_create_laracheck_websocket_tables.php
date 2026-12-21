<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "WebSockets" (beta): events the app broadcast (Reverb, Pusher, Ably...) and the WebSocket connections
 * its pages opened in the browser. Only metadata: never the content of a payload or a message.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('laracheck.connection');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->create('laracheck_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->string('trace_id', 36)->index();
            $table->string('event');
            $table->string('connection', 64)->nullable();
            $table->text('channels')->nullable(); // comma separated
            $table->unsignedSmallInteger('channels_count')->default(0);
            $table->unsignedInteger('payload_bytes')->nullable();
            $table->double('duration_ms')->default(0);
            $table->boolean('failed')->default(false);
            $table->text('error')->nullable();
            $table->string('environment', 64)->nullable();
            $table->dateTime('occurred_at', 3)->index();

            $table->index(['event', 'occurred_at']);
        });

        $schema->create('laracheck_websocket_connections', function (Blueprint $table) {
            $table->id();
            $table->string('session_id', 36);
            $table->string('client_id', 36); // the SDK's id for this connection
            $table->string('host');
            $table->string('url', 1024); // without the query string: it may carry keys
            $table->dateTime('opened_at', 3)->nullable();
            $table->dateTime('closed_at', 3)->nullable();
            $table->double('duration_ms')->nullable();
            $table->unsignedSmallInteger('close_code')->nullable();
            $table->boolean('clean')->nullable();
            $table->boolean('failed')->default(false); // error event, or closed before it ever opened
            $table->unsignedInteger('messages_in')->default(0);
            $table->unsignedInteger('messages_out')->default(0);
            $table->unsignedBigInteger('bytes_in')->default(0);
            $table->unsignedBigInteger('bytes_out')->default(0);
            $table->dateTime('occurred_at', 3)->index(); // when the page created it

            $table->unique(['session_id', 'client_id']);
            $table->index(['host', 'occurred_at']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->dropIfExists('laracheck_websocket_connections');
        $schema->dropIfExists('laracheck_broadcasts');
    }
};
