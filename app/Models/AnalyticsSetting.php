<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AnalyticsSetting extends Model {
 protected $guarded=['id'];
 protected function casts(): array {return ['enabled'=>'boolean'];}
 public static function current(): self {return static::unguarded(fn()=>static::firstOrCreate(['id'=>1],['enabled'=>true,'retention_days'=>180]));}
}
