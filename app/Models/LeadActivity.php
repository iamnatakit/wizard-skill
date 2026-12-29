<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeadActivity extends Model
{
    public const TYPES = ['note' => 'บันทึก', 'call' => 'โทรศัพท์', 'email' => 'อีเมล', 'line' => 'LINE', 'meeting' => 'ประชุม', 'system' => 'ระบบ'];
    protected $guarded = ['id'];
    protected function casts(): array { return ['contacted_at' => 'datetime']; }
    public function user() { return $this->belongsTo(User::class); }
    public function lead() { return $this->belongsTo(Lead::class); }
}
