<?php

namespace App\Services\Studio;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class Gateway
{
    public function selection(string $provider): array
    {
        $cfg = config("studio.providers.$provider", []);
        $model = $cfg['model'] ?? null;
        $live = config('studio.live') && is_string($model) && preg_match('/^[a-zA-Z0-9_.:\/-]{1,120}$/D', $model)
            && ($provider === 'ollama' ? ($cfg['enabled'] ?? false) : !empty($cfg['key']));
        // Gemini model becomes a URL segment, never permit slash or traversal there.
        if ($provider === 'gemini' && $live && !preg_match('/^[a-zA-Z0-9_-]+$/D', $model)) $live = false;
        return ['model'=>$live ? $model : 'mock-'.$provider, 'mode'=>$live ? 'live' : 'mock'];
    }

    public function execute(string $provider, array $selected, string $instructions, string $input, string $purpose): array
    {
        if ($selected['mode'] === 'mock') {
            $answer = $purpose === 'build'
                ? "Role: Business assistant\nGoal: Complete the user task.\nSteps: Clarify requirements, propose steps, verify results.\nOutput: Summary and actionable checklist.\nSafety: Do not invent facts or reveal secrets.\nTask context: ".mb_substr($input, 0, 300)
                : '[MOCK / '.$provider.'] Test response for: '.mb_substr($input, 0, 300);
            return ['answer'=>$answer,'input_tokens'=>(int) ceil(mb_strlen($instructions.$input)/4),'output_tokens'=>(int) ceil(mb_strlen($answer)/4),'cost_microusd'=>0];
        }
        $cfg = config("studio.providers.$provider");
        $model = $selected['model'];
        $max = config('studio.max_output');
        // Fixed endpoints; no user-controlled URLs, no redirects, no tool execution.
        $http = Http::acceptJson()->asJson()->connectTimeout(5)->timeout(25)->withOptions(['allow_redirects'=>false]);
        $r = match ($provider) {
            'openai' => $http->withToken($cfg['key'])->post('https://api.openai.com/v1/chat/completions', ['model'=>$model,'messages'=>[['role'=>'system','content'=>$instructions],['role'=>'user','content'=>$input]],'max_completion_tokens'=>$max,'store'=>false]),
            'gemini' => $http->withHeaders(['x-goog-api-key'=>$cfg['key']])->post('https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent', ['system_instruction'=>['parts'=>[['text'=>$instructions]]],'contents'=>[['role'=>'user','parts'=>[['text'=>$input]]]],'generationConfig'=>['maxOutputTokens'=>$max]]),
            'claude' => $http->withHeaders(['x-api-key'=>$cfg['key'],'anthropic-version'=>'2023-06-01'])->post('https://api.anthropic.com/v1/messages', ['model'=>$model,'system'=>$instructions,'messages'=>[['role'=>'user','content'=>$input]],'max_tokens'=>$max]),
            'ollama' => $http->post('http://127.0.0.1:11434/api/chat', ['model'=>$model,'stream'=>false,'messages'=>[['role'=>'system','content'=>$instructions],['role'=>'user','content'=>$input]],'options'=>['num_predict'=>$max]]),
            default => throw new RuntimeException('Unknown provider'),
        };
        if (!$r->successful()) throw new RuntimeException('Provider request failed');
        $j = $r->json();
        $answer = match ($provider) {
            'openai' => data_get($j,'choices.0.message.content'),
            'gemini' => data_get($j,'candidates.0.content.parts.0.text'),
            'claude' => collect(data_get($j,'content', []))->where('type','text')->pluck('text')->implode("\n"),
            'ollama' => data_get($j,'message.content'),
        };
        $in = match ($provider) {'openai'=>data_get($j,'usage.prompt_tokens'),'gemini'=>data_get($j,'usageMetadata.promptTokenCount'),'claude'=>data_get($j,'usage.input_tokens'),'ollama'=>data_get($j,'prompt_eval_count')};
        $out = match ($provider) {'openai'=>data_get($j,'usage.completion_tokens'),'gemini'=>data_get($j,'usageMetadata.candidatesTokenCount'),'claude'=>data_get($j,'usage.output_tokens'),'ollama'=>data_get($j,'eval_count')};
        if (!is_string($answer) || trim($answer)==='') throw new RuntimeException('Provider returned no text');
        $in = is_int($in) && $in >= 0 && $in <= 100000000 ? $in : null;
        $out = is_int($out) && $out >= 0 && $out <= 100000000 ? $out : null;
        $a = $cfg['input_rate'] ?? null; $b = $cfg['output_rate'] ?? null;
        $cost = $in !== null && $out !== null && is_numeric($a) && is_numeric($b) && $a >= 0 && $b >= 0 && $a <= 10000 && $b <= 10000
            ? (int) round($in*(float)$a+$out*(float)$b) : null;
        return ['answer'=>mb_substr($answer,0,12000),'input_tokens'=>$in,'output_tokens'=>$out,'cost_microusd'=>$cost];
    }
}
