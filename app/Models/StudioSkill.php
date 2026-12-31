<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudioSkill extends Model
{
    protected $fillable = ['owner_id','title','description','archived'];
    protected function casts(): array { return ['archived'=>'boolean']; }
    public function versions() { return $this->hasMany(StudioVersion::class); }
    public function latestVersion() { return $this->hasOne(StudioVersion::class)->ofMany('version', 'max'); }
}
