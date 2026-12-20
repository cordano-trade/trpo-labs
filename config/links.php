<?php

// Лимит для одного IP за 60 секунд. Для показа можно уменьшить в .env.
return ['requests_per_minute' => env('LINKS_PER_MINUTE', 60)];
