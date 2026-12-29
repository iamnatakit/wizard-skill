<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AccessToken extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['token_hash', 'token_ciphertext'];
    protected function casts(): array { return ['token_ciphertext' => 'encrypted', 'expires_at' => 'datetime', 'revoked_at' => 'datetime', 'last_used_at' => 'datetime']; }
    public function user() { return $this->belongsTo(User::class); }
    public function issuer() { return $this->belongsTo(User::class, 'issued_by'); }
    public function usable(): bool { return !$this->revoked_at && (!$this->expires_at || $this->expires_at->isFuture()) && $this->user?->status === 'active'; }
    public function redeemable(): bool { return $this->usable() && (!$this->max_uses || $this->use_count < $this->max_uses); }
    public function getStateAttribute(): string { return $this->revoked_at ? 'เพิกถอนแล้ว' : (!$this->expires_at || $this->expires_at->isFuture() ? ($this->user?->status === 'active' ? 'ใช้งานได้' : 'บัญชีไม่พร้อมใช้งาน') : 'หมดอายุ'); }
}
