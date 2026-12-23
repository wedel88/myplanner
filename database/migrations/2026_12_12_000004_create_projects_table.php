<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignId('group_id')
                ->nullable()
                ->constrained('groups')
                ->nullOnDelete();

            $table->string('name');
            $table->text('description')->nullable();

            $table->dateTime('due_at')->nullable();

            $table->integer('sort_order')->default(0);
            $table->boolean('is_archived')->default(false);
            $table->boolean('is_template')->default(false);

            $table->timestamps();
            // Zeitpunkt des bewussten Projektabschlusses.
            // NULL bedeutet, dass das Projekt nicht abgeschlossen ist.
            $table->timestamp('completed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
