<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use HasFactory;

    protected $fillable = [
        'container_id',
        'original_container_id', // <-- Hinzugefügt
        'title',
        'description',
        'status',
        'is_ready',
        'assigned_user_id',
        'planned_start_at',
        'planned_end_at',
        'due_at',
        'position',
        'recurrence',
        'recurrence_parent_id',
        'recurrence_day_of_week',
        'recurrence_day_of_month',
    ];

    protected $casts = [
        'due_at' => 'datetime',
        'planned_start_at' => 'datetime',
        'planned_end_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($task) {
            // Wenn keine original_container_id übergeben wurde, nimm die aktuelle container_id als festen Ursprung
            if (empty($task->original_container_id)) {
                $task->original_container_id = $task->container_id;
            }
        });
    }

    // Beziehungen
    public function container()
    {
        return $this->belongsTo(Container::class);
    }

    // Ursprünglicher Container, falls benötigt
    public function originalContainer()
    {
        return $this->belongsTo(Container::class, 'original_container_id');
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

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        return $query->whereHas(
            'container.project',
            function (Builder $query) use ($user) {
                $query->accessibleBy($user);
            }
        );
    }
}
