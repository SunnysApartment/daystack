<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Kept apart from `posts` on purpose: nothing here changes who can read a diary entry.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('circles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->timestamps();
        });

        Schema::create('circle_user', function (Blueprint $table) {
            $table->id(); // join order: the first member looks after the circle
            $table->foreignId('circle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('joined_on');
            $table->timestamps();
            $table->unique(['circle_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('circle_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('circle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->date('day');
            $table->longText('body_md');
            $table->timestamps();
            $table->unique(['circle_id', 'day', 'author_id']);
            $table->index('author_id');
        });

        Schema::create('circle_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('circle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inviter_id')->constrained('users')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->timestamps();
        });

        Schema::create('letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->string('recipient_name', 80)->nullable(); // both null: a letter to yourself
            $table->string('recipient_email')->nullable();
            $table->string('title', 200);
            $table->longText('body_md');
            $table->date('opens_on');
            $table->dateTime('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['delivered_at', 'opens_on']);
        });

        Schema::create('storybooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('teller_name', 80);
            $table->string('teller_email')->nullable(); // emptied when the teller asks for no more emails
            $table->date('next_on');
            $table->dateTime('paused_at')->nullable();
            $table->timestamps();
            $table->index('next_on');
        });

        Schema::create('stories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('storybook_id')->constrained()->cascadeOnDelete();
            $table->string('question', 300);
            $table->longText('body_md')->nullable();
            $table->dateTime('asked_at')->nullable();
            $table->dateTime('emailed_at')->nullable();
            $table->dateTime('answered_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dateTime('ask_enabled_at')->nullable(); // agreed to send their entries to Claude when they ask a question
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('ask_enabled_at'));
        foreach (['stories', 'storybooks', 'letters', 'circle_invites', 'circle_pages', 'circle_user', 'circles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
