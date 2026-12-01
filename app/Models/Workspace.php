<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Workspace extends Model
{
    public const DEFAULT_SLUG = 'famewoven';

    protected $fillable = ['slug', 'name'];

    public static function defaultId(): int
    {
        return static::query()->where('slug', self::DEFAULT_SLUG)->firstOrFail(['id'])->id;
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceMembership::class);
    }
}
