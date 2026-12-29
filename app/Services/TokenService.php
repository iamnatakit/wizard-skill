<?php
namespace App\Services;
use App\Models\AccessToken;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
class TokenService
{
    public function issue(User $user, array $options = []): array
    {
        if ($user->status !== 'active') throw ValidationException::withMessages(['token' => 'กรุณาอนุมัติบัญชีให้ Active ก่อนออก Token']);
        return DB::transaction(function () use ($user, $options) {
            $plain = 'CF-'.Str::upper(Str::random(40));
            $token = $user->tokens()->create(['issued_by' => auth()->id(), 'name' => $options['name'] ?? 'Skills membership', 'token_hash' => hash('sha256', $plain), 'token_ciphertext' => $plain, 'prefix' => substr($plain, 0, 11), 'expires_at' => $options['expires_at'] ?? null, 'max_uses' => $options['max_uses'] ?? null]);
            AuditLog::record('token.issued', $token, ['user_id' => $user->id]);
            return [$token, $plain];
        });
    }

    public function redeem(User $user, string $plain): AccessToken
    {
        return DB::transaction(function () use ($user, $plain) {
            $token = AccessToken::where('token_hash', hash('sha256', trim($plain)))->lockForUpdate()->first();
            if (!$token || $token->user_id !== $user->id || !$token->redeemable()) throw ValidationException::withMessages(['token' => 'Token ไม่ถูกต้อง หมดอายุ ถูกเพิกถอน หรือไม่ใช่ของบัญชีนี้']);
            $token->increment('use_count');
            $token->update(['last_used_at' => now()]);
            AuditLog::record('token.redeemed', $token);
            return $token;
        });
    }
}
