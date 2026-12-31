<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudioKnowledgeQuery extends Model
{
    protected $fillable=['owner_id','actor_id','studio_knowledge_base_id','studio_agent_id','mode','hits','latency_ms'];
}
