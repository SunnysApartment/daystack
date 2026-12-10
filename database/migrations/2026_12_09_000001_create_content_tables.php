<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->string('visibility', 20)->default('private');
            $table->string('status', 20)->default('draft');
            $table->string('title', 200)->nullable(); // an untitled entry shows its date
            $table->string('mood', 40)->nullable();
            $table->string('music', 120)->nullable();
            $table->string('slug', 120);
            $table->longText('body_md')->nullable();
            $table->string('excerpt', 300)->default('');
            $table->unsignedInteger('reading_minutes')->default(1);
            // dateTime, not timestamp: MySQL TIMESTAMP stops at 2038, and a post can be scheduled further out.
            $table->dateTime('published_at')->nullable();
            $table->dateTime('edited_at')->nullable();
            $table->unsignedInteger('comment_count')->default(0);
            $table->timestamps();
            $table->unique(['author_id', 'slug']);
            $table->index(['author_id', 'published_at']);
            $table->index(['status', 'visibility', 'published_at']);
        });

        Schema::create('post_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('editor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200)->nullable();
            $table->longText('body_md');
            $table->timestamps();
            $table->index(['post_id', 'created_at']);
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('comments')->cascadeOnDelete();
            $table->text('body_md');
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index(['post_id', 'created_at']);
            $table->index('author_id');
            $table->index('parent_id');
        });

        Schema::create('follows', function (Blueprint $table) {
            $table->foreignId('follower_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('following_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['follower_id', 'following_id']);
            $table->index('following_id');
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('post_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path')->unique();
            $table->string('mime_type');
            $table->unsignedInteger('size_bytes');
            $table->timestamps();
            $table->index(['owner_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['attachments', 'follows', 'comments', 'post_revisions', 'posts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
