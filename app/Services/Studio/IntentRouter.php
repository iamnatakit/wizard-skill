<?php

namespace App\Services\Studio;

class IntentRouter
{
    public function route(string $input, string $requested, string $purpose): array
    {
        $intent = match (true) {
            (bool) preg_match('/private|confidential|ภายใน|ลับ/iu', $input) => 'private',
            $purpose === 'build' => 'skill_builder',
            (bool) preg_match('/analy[sz]|compare|reason|วิเคราะห์|เปรียบเทียบ/iu', $input) => 'analysis',
            (bool) preg_match('/write|draft|create|เขียน|สร้าง/iu', $input) => 'generation',
            default => 'general',
        };
        // Private intent never routes to a remote provider, even if explicitly selected.
        $provider = $intent === 'private' ? 'ollama' : ($requested !== 'auto' ? $requested : match ($intent) {
            'analysis' => 'claude', 'generation', 'skill_builder' => 'openai', default => 'gemini',
        });
        return ['intent'=>$intent,'provider'=>$provider];
    }
}
