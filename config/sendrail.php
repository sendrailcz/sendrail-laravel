<?php

declare(strict_types=1);

return [

    /*
    | API key from the dashboard at https://sendrail.cz/app. A key starting with
    | sr_test_ sends nothing and charges nothing; use it in development and tests.
    */
    'api_key' => env('SENDRAIL_API_KEY'),

    /*
    | Signing secret of the key's webhook ("Podpisový klíč webhooku" in the dashboard).
    | Needed by the sendrail.webhook middleware.
    */
    'webhook_secret' => env('SENDRAIL_WEBHOOK_SECRET'),

    /*
    | Seconds the signed timestamp of a webhook may differ from the clock of this server.
    | Older requests are refused, so a recorded request cannot be replayed later. 0 = not checked.
    */
    'webhook_tolerance' => (int) env('SENDRAIL_WEBHOOK_TOLERANCE', 300),

    /*
    | Accept correctly signed webhooks that carry no timestamp at all (the format Sendrail
    | sent before timestamps were added). Leave off: such a request can be replayed forever.
    */
    'webhook_allow_missing_timestamp' => (bool) env('SENDRAIL_WEBHOOK_ALLOW_MISSING_TIMESTAMP', false),

    /*
    | Change only if Sendrail support tells you to.
    */
    'base_url' => env('SENDRAIL_BASE_URL', 'https://api.sendrail.cz'),

    /*
    | Seconds to wait for an answer of the API. Sendrail recommends at least 20.
    */
    'timeout' => (int) env('SENDRAIL_TIMEOUT', 20),

    /*
    | How many times a call that is safe to repeat (reads, sends with an idempotency key)
    | is tried again after a network error, 429 rate_limited or HTTP 502-504. 0 = never.
    | A send without an idempotency key is never repeated.
    */
    'max_retries' => (int) env('SENDRAIL_MAX_RETRIES', 2),

];
