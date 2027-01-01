<?php

return [

    'limits' => [
        'per_ip_per_minute' => (int) env('FOCUS_LIMIT_PER_IP', 600),
        'api_per_minute' => (int) env('FOCUS_LIMIT_API', 180),
        'writes_per_minute' => (int) env('FOCUS_LIMIT_WRITES', 60),
        'login_per_minute' => (int) env('FOCUS_LIMIT_LOGIN', 10),
        'register_per_minute' => (int) env('FOCUS_LIMIT_REGISTER', 5),
        'register_per_day' => (int) env('FOCUS_LIMIT_REGISTER_DAY', 30),
    ],

    'failed_logins' => [
        'per_email_and_ip' => ['attempts' => 5, 'seconds' => 60],
        'per_ip' => ['attempts' => (int) env('FOCUS_FAILED_LOGINS_PER_IP', 20), 'seconds' => 900],
        'per_account' => ['attempts' => 20, 'seconds' => 3600],
    ],

    'block_scripted_clients' => (bool) env('FOCUS_BLOCK_SCRIPTED_CLIENTS', true),

    'scripted_agents' => [
        'curl', 'wget', 'httpie', 'python-requests', 'python-urllib', 'python-httpx', 'aiohttp', 'scrapy',
        'go-http-client', 'java/', 'okhttp', 'apache-httpclient', 'libwww-perl', 'lwp::', 'ruby', 'php/',
        'guzzlehttp', 'node-fetch', 'undici', 'axios/', 'headlesschrome', 'phantomjs', 'selenium',
        'puppeteer', 'playwright', 'masscan', 'zgrab', 'nikto', 'sqlmap', 'nmap', 'hydra',
    ],

    'bind_session_to_ip' => (bool) env('FOCUS_BIND_SESSION_TO_IP', true),

    'block_log_minutes' => 10,

];
