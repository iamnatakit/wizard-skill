<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PageVisit extends Model {
 public $timestamps=false;
 protected $guarded=['id'];
 protected function casts(): array {return ['visited_at'=>'datetime'];}
}
