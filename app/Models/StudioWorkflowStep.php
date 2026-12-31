<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudioWorkflowStep extends Model
{
    protected $fillable=['studio_version_id','node_key','provider','intent','status','input_tokens','output_tokens','cost_microusd','latency_ms'];
}
