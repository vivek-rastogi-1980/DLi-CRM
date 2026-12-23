<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('original_filename');
            $table->string('stored_path')->nullable();
            $table->string('sheet_name')->nullable();
            $table->string('status', 20)->index();
            $table->json('column_mapping')->nullable();
            $table->json('options')->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->dateTime('undone_at')->nullable();
            $table->foreignId('undone_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name')->index();
            $table->string('company')->nullable()->index();
            $table->string('phone', 50)->nullable();
            // Not unique: a user may choose to save a duplicate after a warning.
            $table->string('phone_normalized', 20)->nullable()->index();
            $table->string('email')->nullable()->index();
            $table->string('city', 100)->nullable()->index();
            $table->text('address')->nullable();
            $table->string('source', 100)->nullable()->index();
            $table->string('status', 20)->default('Lead');
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('import_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes()->index();

            $table->index(['owner_id', 'status']);
            $table->index('created_at');
        });

        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->decimal('value', 15, 2)->default(0);
            $table->string('stage', 30);
            $table->integer('board_position')->default(0);
            $table->date('expected_close_date')->nullable()->index();
            $table->string('next_action')->nullable();
            $table->dateTime('next_action_at')->nullable()->index();
            $table->string('lost_reason', 500)->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
            $table->softDeletes()->index();

            $table->index(['stage', 'board_position']);
            $table->index(['owner_id', 'stage']);
            $table->index(['stage', 'closed_at']);
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->text('outcome')->nullable();
            $table->dateTime('activity_at');
            $table->timestamps();

            $table->index(['client_id', 'activity_at']);
            $table->index(['user_id', 'activity_at']);
        });

        Schema::create('deal_stage_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->restrictOnDelete();
            $table->string('from_stage', 30)->nullable();
            $table->string('to_stage', 30);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->dateTime('changed_at');

            $table->index(['deal_id', 'changed_at']);
        });

        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('row_number');
            $table->json('raw_data');
            $table->string('check_result', 20)->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('error_message', 500)->nullable();
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('previous_data')->nullable();
            $table->json('applied_data')->nullable();

            $table->unique(['import_id', 'row_number']);
            $table->index(['import_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['import_rows', 'deal_stage_history', 'activities', 'deals', 'clients', 'imports'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
