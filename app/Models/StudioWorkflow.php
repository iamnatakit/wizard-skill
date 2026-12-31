<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudioWorkflow extends Model
{
    protected $fillable=['owner_id','name','graph','revision','archived','interval_minutes','schedule_input','next_run_at'];
    protected $hidden=['schedule_input'];
    protected function casts(): array { return ['graph'=>'array','archived'=>'boolean','schedule_input'=>'encrypted','next_run_at'=>'datetime','interval_minutes'=>'integer','revision'=>'integer']; }
    public function runs() { return $this->hasMany(StudioWorkflowRun::class); }
}
