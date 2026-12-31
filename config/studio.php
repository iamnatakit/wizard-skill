<?php

return [
    // Never enable implicitly; each provider requires a configured model and (remote) key.
    'live' => env('STUDIO_LIVE_ENABLED', false),
    'daily_limit' => (int) env('STUDIO_DAILY_LIMIT', 25),
    'max_output' => 600,
    'providers' => [
        'openai' => ['model'=>env('STUDIO_OPENAI_MODEL'), 'key'=>env('STUDIO_OPENAI_KEY'), 'input_rate'=>env('STUDIO_OPENAI_INPUT_USD_PER_MILLION'), 'output_rate'=>env('STUDIO_OPENAI_OUTPUT_USD_PER_MILLION')],
        'gemini' => ['model'=>env('STUDIO_GEMINI_MODEL'), 'key'=>env('STUDIO_GEMINI_KEY'), 'input_rate'=>env('STUDIO_GEMINI_INPUT_USD_PER_MILLION'), 'output_rate'=>env('STUDIO_GEMINI_OUTPUT_USD_PER_MILLION')],
        'claude' => ['model'=>env('STUDIO_CLAUDE_MODEL'), 'key'=>env('STUDIO_CLAUDE_KEY'), 'input_rate'=>env('STUDIO_CLAUDE_INPUT_USD_PER_MILLION'), 'output_rate'=>env('STUDIO_CLAUDE_OUTPUT_USD_PER_MILLION')],
        'ollama' => ['model'=>env('STUDIO_OLLAMA_MODEL'), 'enabled'=>env('STUDIO_OLLAMA_ENABLED', false), 'input_rate'=>null, 'output_rate'=>null],
    ],
];
