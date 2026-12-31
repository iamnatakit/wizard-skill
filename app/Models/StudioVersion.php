<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudioVersion extends Model
{
    protected $fillable = ['created_by','version','instructions','restored_from'];
    protected $hidden = ['instructions'];
    protected function casts(): array { return ['instructions'=>'encrypted']; }
}
