<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Aufgabenmodell mit Zeitplanung und Wiederholungsverwaltung.
 *
 * @property Carbon|null $planned_start_at
 * @property Carbon|null $due_at
 * @property Carbon|null $recurrence_ends_at
 * @property Carbon|null $recurrence_occurrence_date
 * @property Carbon|null $recurrence_processed_until
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Task extends Model
{
    use HasFactory;

    // Zentrale Statuswerte für Controller und Lifecycle-Service.
    public const STATUS_OPEN = 'open';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_OVERDUE = 'overdue';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'closed_incomplete';

    // Nur diese Statuswerte dürfen Benutzer direkt auswählen.
    public const MANUAL_STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'container_id',
        'original_container_id',
        'title',
        'description',
        'status',
        'is_ready',
        'assigned_user_id',
        'planned_start_at',
        'planned_start_has_time',
        'due_at',
        'due_has_time',
        'position',
        'recurrence',
        'recurrence_parent_id',
        'recurrence_day_of_week',
        'recurrence_day_of_month',
        'recurrence_ends_at',
        'recurrence_occurrence_date',
        'recurrence_last_day_of_month',
        'recurrence_processed_until',
    ];

    // Standardwerte auch vor dem erstmaligen Speichern bereitstellen.
    protected $attributes = [
        'status' => self::STATUS_OPEN,
        'is_ready' => false,
        'planned_start_has_time' => false,
        'due_has_time' => false,
        'recurrence' => 'none',
        'recurrence_last_day_of_month' => false,
    ];

    protected $casts = [
        'planned_start_at' => 'datetime',
        'planned_start_has_time' => 'boolean',
        'due_at' => 'datetime',
        'due_has_time' => 'boolean',
        'recurrence_ends_at' => 'date',
        'recurrence_occurrence_date' => 'date',
        'recurrence_last_day_of_month' => 'boolean',
        'recurrence_processed_until' => 'date',
    ];

    /**
     * Speichert die ursprüngliche Kanban-Spalte für
     * die Generierung wiederkehrender Aufgaben.
     */
    protected static function booted()
    {
        static::creating(function ($task) {
            if (empty($task->original_container_id)) {
                $task->original_container_id = $task->container_id;
            }
        });
    }

    // Aktuelle Kanban-Spalte
    public function container()
    {
        return $this->belongsTo(Container::class);
    }

    // Ursprüngliche Kanban-Spalte
    public function originalContainer()
    {
        return $this->belongsTo(
            Container::class,
            'original_container_id'
        );
    }

    public function subtasks()
    {
        return $this->hasMany(Subtask::class);
    }

    public function comments()
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function assignedUser()
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function attachments()
    {
        return $this->hasMany(Attachment::class);
    }

    /**
     * Beschränkt Aufgaben auf den berechtigten Projektbereich.
     */
    public function scopeAccessibleBy(
        Builder $query,
        User $user
    ): Builder {
        return $query->whereHas(
            'container.project',
            function (Builder $query) use ($user) {
                $query->accessibleBy($user);
            }
        );
    }

    /**
     * Beschränkt automatische Aufgabenänderungen auf aktive,
     * nicht abgeschlossene Projekte außerhalb von Vorlagen.
     */
    public function scopeInActiveProjects(
        Builder $query
    ): Builder {
        return $query->whereHas(
            'container.project',
            function (Builder $query) {
                $query->where('is_archived', false)
                    ->where('is_template', false)
                    ->whereNull('completed_at');
            }
        );
    }
}
