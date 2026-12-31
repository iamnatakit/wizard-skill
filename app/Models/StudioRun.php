<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudioRun extends Model
{
    protected $fillable = ['user_id','studio_version_id','purpose','intent','provider','model','mode','status','input_tokens','output_tokens','cost_microusd','latency_ms'];
}
