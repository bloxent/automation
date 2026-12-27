<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Only adds. The name ends like the first migration on purpose: whoever removes the extension takes this one out as well. Going back to 1.1 and
// removing it there leaves the new tables behind, so each is only made when it is not there.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('automation_rules', 'paused_until')) {
            Schema::table('automation_rules', function (Blueprint $table): void {
                // A paused rule is switched off and comes back at this time.
                $table->dateTime('paused_until')->nullable()->index();
                // The ready rule of the owner it was made from, in which version, and whether somebody changed it since.
                $table->unsignedBigInteger('ready_id')->nullable()->index();
                $table->unsignedInteger('ready_version')->default(0);
                $table->boolean('ready_own')->default(false);
                // Given by itself: it acts for whoever owns the server.
                $table->boolean('given')->default(false);
            });
        }
        if (! Schema::hasColumn('automation_servers', 'newer_at')) {
            Schema::table('automation_servers', function (Blueprint $table): void {
                // When it was last looked whether the game has an update, and what was seen.
                $table->dateTime('newer_at')->nullable();
                $table->json('newer')->nullable();
            });
        }
        // Rules the owner of the panel publishes. Empty lists of eggs and nodes are no lists: null is "all".
        if (! Schema::hasTable('automation_ready')) {
            Schema::create('automation_ready', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 80);
                $table->string('about', 300);
                $table->json('starts');
                $table->json('only');
                $table->mediumText('steps');
                $table->json('eggs')->nullable();
                $table->json('nodes')->nullable();
                $table->boolean('on');
                $table->boolean('fresh');
                $table->unsignedInteger('version');
                $table->timestamps();
            });
        }
        // Rules of the owner that stop servers nobody uses.
        if (! Schema::hasTable('automation_rests')) {
            Schema::create('automation_rests', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 80);
                $table->string('mode', 10);
                $table->json('eggs')->nullable();
                $table->json('nodes')->nullable();
                $table->unsignedSmallInteger('minutes');
                $table->unsignedSmallInteger('cpu');
                $table->unsignedInteger('net');
                $table->unsignedSmallInteger('warn');
                $table->string('say', 300)->nullable();
                $table->boolean('mail');
                $table->unsignedSmallInteger('stay');
                $table->timestamps();
            });
        }
        // What was measured of a server under such a rule the last time.
        if (! Schema::hasTable('automation_quiet')) {
            Schema::create('automation_quiet', function (Blueprint $table): void {
                $table->unsignedInteger('server_id')->primary();
                $table->unsignedBigInteger('rest_id')->nullable()->index();
                $table->unsignedBigInteger('seen')->default(0);
                $table->unsignedBigInteger('bytes')->default(0);
                $table->unsignedInteger('cpu')->default(0);
                $table->unsignedBigInteger('net')->nullable();
                $table->unsignedBigInteger('since')->nullable();
                $table->unsignedBigInteger('loud')->nullable();
                $table->unsignedBigInteger('warned')->nullable();
                $table->unsignedBigInteger('stay')->nullable();
                $table->string('stay_by')->nullable();
                $table->string('note', 20)->nullable();
                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            });
        }
        // Each time such a rule stopped a server, or would have.
        if (! Schema::hasTable('automation_sleeps')) {
            Schema::create('automation_sleeps', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('server_id');
                $table->unsignedBigInteger('rest_id')->index();
                $table->boolean('real');
                // Bytes: four of them would end at 4 GB.
                $table->unsignedBigInteger('memory');
                $table->unsignedBigInteger('began')->index();
                $table->unsignedBigInteger('ended')->nullable();
                $table->index(['server_id', 'ended']);
                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['sleeps', 'quiet', 'rests', 'ready'] as $table) {
            Schema::dropIfExists("automation_$table");
        }
        Schema::table('automation_servers', fn (Blueprint $table) => $table->dropColumn(['newer_at', 'newer']));
        Schema::table('automation_rules', fn (Blueprint $table) => $table->dropColumn(['paused_until', 'ready_id', 'ready_version', 'ready_own', 'given']));
    }
};
