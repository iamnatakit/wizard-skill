<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudioWorkflowRun extends Model
{
    protected $fillable=['studio_workflow_id','owner_id','actor_id','revision','graph_snapshot','trigger','status','mode','input_tokens','output_tokens','cost_microusd','error_code','finished_at'];
    protected function casts(): array { return ['graph_snapshot'=>'array','finished_at'=>'datetime']; }
    public function steps() { return $this->hasMany(StudioWorkflowStep::class); }
}
