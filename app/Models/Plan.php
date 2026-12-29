<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Plan extends Model
{
    public $timestamps = false;
    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn ($p) => Cache::forget("plan:{$p->id}"));
        static::deleted(fn ($p) => Cache::forget("plan:{$p->id}"));
    }

    public static function cached(int $id): array
    {
        return Cache::remember("plan:$id", 600, fn () => static::findOrFail($id)->toArray());
    }
}
