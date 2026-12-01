<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceMembership extends Model
{
    protected $fillable = ['workspace_id', 'user_id', 'role'];

    public function scopeInDefaultWorkspace(Builder $query): void
    {
        $query->whereHas('workspace', fn (Builder $workspace) => $workspace->where('slug', Workspace::DEFAULT_SLUG));
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
