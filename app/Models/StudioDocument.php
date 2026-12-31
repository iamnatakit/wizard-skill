<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudioDocument extends Model
{
    protected $fillable=['name','format','sha256','characters','retrievable','archived'];
    protected function casts(): array{return ['retrievable'=>'boolean','archived'=>'boolean'];}
    public function chunks(){return $this->hasMany(StudioChunk::class);}
    public function base(){return $this->belongsTo(StudioKnowledgeBase::class,'studio_knowledge_base_id');}
}
