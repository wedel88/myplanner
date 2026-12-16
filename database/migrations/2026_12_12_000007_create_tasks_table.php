
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();

            // Relationships
            $table->foreignId('container_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->unsignedBigInteger('original_container_id')
                ->nullable();

            $table->foreignId('assigned_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Task information
            $table->string('title');
            $table->text('description')->nullable();

            // Workflow
            $table->enum('status', [
                'open',
                'in_progress',
                'completed',
                'closed_incomplete',
            ])->default('open');

            $table->boolean('is_ready')->default(false);
            $table->integer('position')->default(0);

            // Scheduling
            $table->timestamp('planned_start_at')->nullable();
            $table->timestamp('planned_end_at')->nullable();
            $table->timestamp('due_at')->nullable();

            // Recurring tasks
            $table->string('recurrence')->default('none');

            $table->unsignedBigInteger('recurrence_parent_id')
                ->nullable();

            $table->integer('recurrence_day_of_week')->nullable();
            $table->integer('recurrence_day_of_month')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
