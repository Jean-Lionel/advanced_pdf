<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflows', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('workflow_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('workflow_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('tool', 60);
            $table->json('options')->nullable();
            $table->timestamps();

            $table->unique(['workflow_id', 'position']);
        });

        Schema::create('pdf_processing_tasks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('workflow_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tool', 60);
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('progress')->default(0);
            $table->json('options')->nullable();
            $table->json('input_document_ids')->nullable();
            $table->json('output_document_ids')->nullable();
            $table->string('error_code', 60)->nullable();
            // Safe, user-facing message. Technical details go to processing_logs.
            $table->string('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'created_at']);
        });

        Schema::create('processing_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('task_id')->constrained('pdf_processing_tasks')->cascadeOnDelete();
            $table->string('level', 10)->default('info');
            $table->text('message');
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('signatures', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('type', 20); // typed | drawn | uploaded
            $table->string('font', 80)->nullable();
            $table->string('storage_path');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signatures');
        Schema::dropIfExists('processing_logs');
        Schema::dropIfExists('pdf_processing_tasks');
        Schema::dropIfExists('workflow_steps');
        Schema::dropIfExists('workflows');
    }
};
