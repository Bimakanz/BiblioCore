<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserLibraryState extends Model
{
    protected $fillable = [
        'user_id',
        'anime_history',
        'manga_history',
        'anime_favorites',
        'manga_favorites',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'anime_history' => 'array',
            'manga_history' => 'array',
            'anime_favorites' => 'array',
            'manga_favorites' => 'array',
            'synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
