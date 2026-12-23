<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Comment extends Model
{
    use HasFactory;

    public const TYPE_MESSAGE = 'message';

    public const TYPE_TASK_CANCELLED = 'task_cancelled';

    // Der Kommentartyp darf nicht über Mass Assignment
    // durch normale Benutzeranfragen gesetzt werden.
    protected $fillable = [
        'content',
        'user_id',
        'commentable_type',
        'commentable_id',
    ];

    protected $attributes = [
        'type' => self::TYPE_MESSAGE,
    ];

    /**
     * Erkennt geschützte Einträge der Aufgabenhistorie.
     */
    public function isProtected(): bool
    {
        return $this->type !== self::TYPE_MESSAGE;
    }

    public function commentable()
    {
        return $this->morphTo();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function attachments()
    {
        return $this->hasMany(Attachment::class, 'comment_id');
    }
}
