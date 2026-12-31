<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudioKnowledgeBase extends Model
{
    protected $fillable=['owner_id','name','archived'];
    protected function casts(): array {return ['archived'=>'boolean'];}
    public function documents(){return $this->hasMany(StudioDocument::class);}
}
