<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_folders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('parent_id')->nullable()->constrained('document_folders')->cascadeOnDelete();
            $table->string('name', 120);
            $table->timestamps();

            $table->unique(['user_id', 'parent_id', 'name']);
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('folder_id')->nullable()->constrained('document_folders')->nullOnDelete();
            // Task that produced this document (Phase 2+). No FK: tasks may be pruned independently.
            $table->ulid('source_task_id')->nullable()->index();
            $table->string('name');
            $table->string('original_filename');
            $table->string('stored_filename');
            $table->string('storage_disk', 32)->default('local');
            $table->string('storage_path');
            $table->string('mime_type', 150);
            $table->string('extension', 16);
            $table->string('kind', 20);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('page_count')->nullable();
            $table->char('checksum_sha256', 64);
            $table->string('status', 20)->default('uploaded');
            $table->string('thumbnail_path')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('last_opened_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'deleted_at', 'updated_at']);
            $table->index(['user_id', 'kind']);
            $table->index(['user_id', 'name']);
        });

        Schema::create('document_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->string('color', 20)->default('slate');
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });

        Schema::create('document_tag_relations', function (Blueprint $table) {
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_tag_id')->constrained()->cascadeOnDelete();

            $table->primary(['document_id', 'document_tag_id']);
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('storage_path');
            $table->unsignedBigInteger('size_bytes');
            $table->char('checksum_sha256', 64);
            $table->ulid('created_by_task_id')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['document_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('document_tag_relations');
        Schema::dropIfExists('document_tags');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('document_folders');
    }
};
