<?php

if (! defined('WERADMIN_GATEWAY')) {
    exit;
}

$WERADMIN_GATEWAY_CONFIG = [
    'openai_api_key' => 'sk-your-openai-key-here',
    'openai_model'   => 'gpt-4o-mini',
    'system_prompt'  => 'You are a warm, proactive customer support specialist. Greet visitors politely, provide clear answers, and always ask if you can help with anything else.',
    'allowed_tokens' => [
        'demo-license-123' => 'Demo tenant',
        'pinterest-wp-site-2024a' => 'Pinterest WordPress site',
    ],
];
