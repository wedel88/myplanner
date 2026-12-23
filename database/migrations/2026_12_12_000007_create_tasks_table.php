<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Erstellt die Aufgabenstruktur einschließlich Status,
     * Zeitplanung und Wiederholungsregeln.
     */
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();

            // Beziehungen
            $table->foreignId('container_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->unsignedBigInteger('original_container_id')
                ->nullable();

            $table->foreignId('assigned_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Aufgabeninformationen
            $table->string('title');
            $table->text('description')->nullable();

            // Aufgabenstatus und Position innerhalb der Kanban-Spalte
            $table->enum('status', [
                'open',
                'in_progress',
                'overdue',
                'completed',
                'closed_incomplete',
            ])->default('open');

            $table->boolean('is_ready')->default(false);
            $table->integer('position')->default(0);

            // Zeitplanung mit optionaler minutengenauer Uhrzeit
            $table->timestamp('planned_start_at')->nullable();
            $table->boolean('planned_start_has_time')->default(false);

            $table->timestamp('due_at')->nullable();
            $table->boolean('due_has_time')->default(false);

            // Wiederkehrende Aufgaben
            $table->string('recurrence')->default('none');

            $table->unsignedBigInteger('recurrence_parent_id')
                ->nullable();
            // Ursprünglicher Wiederholungstag einer erzeugten Instanz.
            $table->date('recurrence_occurrence_date')->nullable();

            // Verhindert doppelte Instanzen derselben Serie.
            $table->unique([
                'recurrence_parent_id',
                'recurrence_occurrence_date',
            ]);

            $table->integer('recurrence_day_of_week')->nullable();
            $table->integer('recurrence_day_of_month')->nullable();

            $table->timestamps();

            // Unterstützt die regelmäßige Statusprüfung,
            // ohne sämtliche Aufgaben durchsuchen zu müssen.
            $table->index(['status', 'planned_start_at']);
            $table->index(['status', 'due_at']);
            // Optionales Enddatum der Wiederholungsserie.
            $table->date('recurrence_ends_at')->nullable();
            // Wiederholung am tatsächlichen letzten Kalendertag.
            $table->boolean('recurrence_last_day_of_month')
                ->default(false);

            // Letzter vollständig verarbeiteter Wiederholungstag.
            $table->date('recurrence_processed_until')->nullable();
        });
    }

    /**
     * Entfernt die Aufgabenstruktur.
     */
    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
