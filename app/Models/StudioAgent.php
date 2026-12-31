<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudioAgent extends Model
{
    protected $fillable=['owner_id','studio_skill_id','name','provider','instructions','archived'];
    protected $hidden=['instructions'];
    protected function casts(): array { return ['instructions'=>'encrypted','archived'=>'boolean']; }
}
