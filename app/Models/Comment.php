<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Comment extends Model
{
    protected $fillable = [
        'user_id',
        'media_type',
        'media_id',
        'episode_key',
        'parent_id',
        'body',
        'media_data',
        'media_mime',
        'is_spoiler',
        'likes_count',
    ];

    protected function casts(): array
    {
        return [
            'likes_count' => 'integer',
        ];
    }

    /**
     * Store boolean as '1'/'0' string so PostgreSQL accepts it safely when
     * PDO::ATTR_EMULATE_PREPARES is enabled (Neon PgBouncer).
     */
    protected function isSpoiler(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): bool => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            set: fn (mixed $value): string => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('created_at', 'asc');
    }
}
