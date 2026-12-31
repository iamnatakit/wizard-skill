<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiSetting extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['openai_key'];

    protected function casts(): array
    {
        return ['chat_enabled'=>'boolean', 'openai_key'=>'encrypted', 'indexed_at'=>'datetime'];
    }

    public static function current(): self
    {
        return static::unguarded(fn () => static::firstOrCreate(['id'=>1]))->refresh();
    }
}
