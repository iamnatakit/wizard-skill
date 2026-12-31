<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudioChunk extends Model
{
    protected $fillable=['ordinal','content','embedding'];
    protected $hidden=['content','embedding'];
    protected function casts(): array{return ['content'=>'encrypted','embedding'=>'encrypted:array'];}
    public function document(){return $this->belongsTo(StudioDocument::class,'studio_document_id');}
}
