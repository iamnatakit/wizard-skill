<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
class FollowUp extends Model
{
    protected $guarded = ['id'];
    protected function casts(): array { return ['due_at' => 'datetime', 'completed_at' => 'datetime']; }
    public function lead() { return $this->belongsTo(Lead::class); }
    public function owner() { return $this->belongsTo(User::class, 'owner_id'); }
    public function scopeVisibleTo(Builder $query, User $user): Builder { return $user->isAdmin() ? $query : $query->where('owner_id', $user->id)->whereHas('lead', fn ($q) => $q->visibleTo($user)); }
}
