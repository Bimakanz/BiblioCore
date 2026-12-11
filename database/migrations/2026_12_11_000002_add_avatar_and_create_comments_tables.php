<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'avatar_data')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('avatar_data')->nullable();
            });
        }

        if (! Schema::hasTable('comments')) {
            Schema::create('comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('media_type', 16);
                $table->string('media_id', 120);
                $table->string('episode_key', 120)->nullable();
                $table->foreignId('parent_id')->nullable()->constrained('comments')->cascadeOnDelete();
                $table->text('body')->nullable();
                $table->longText('media_data')->nullable();
                $table->string('media_mime', 32)->nullable();
                $table->boolean('is_spoiler')->default(false);
                $table->unsignedInteger('likes_count')->default(0);
                $table->timestamps();

                $table->index(['media_type', 'media_id', 'episode_key', 'created_at'], 'comments_thread_idx');
                $table->index(['parent_id', 'created_at'], 'comments_parent_idx');
            });
        }

        if (! Schema::hasTable('comment_likes')) {
            Schema::create('comment_likes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('comment_id')->constrained('comments')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamp('created_at')->useCurrent();

                $table->unique(['comment_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('comment_likes');
        Schema::dropIfExists('comments');

        if (Schema::hasColumn('users', 'avatar_data')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('avatar_data');
            });
        }
    }
};
