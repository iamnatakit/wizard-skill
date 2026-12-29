<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Builder;

class Lead extends Model
{
    use SoftDeletes;
    public const STAGES = ['new' => 'Lead ใหม่', 'contacted' => 'ติดต่อแล้ว', 'qualified' => 'มีโอกาสซื้อ', 'proposal' => 'เสนอราคา', 'won' => 'ปิดการขายสำเร็จ', 'lost' => 'ไม่สำเร็จ'];
    public const PRIORITIES = ['low' => 'ต่ำ', 'normal' => 'ปกติ', 'high' => 'สูง'];
    protected $guarded = ['id'];
    protected function casts(): array { return ['value' => 'decimal:2', 'consented_at' => 'datetime']; }
    public function owner() { return $this->belongsTo(User::class, 'owner_id'); }
    public function user() { return $this->belongsTo(User::class); }
    public function activities() { return $this->hasMany(LeadActivity::class); }
    public function followUps() { return $this->hasMany(FollowUp::class); }
    public function scopeVisibleTo(Builder $query, User $user): Builder { return $user->isAdmin() ? $query : $query->where('owner_id', $user->id); }
}
