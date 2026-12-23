<?php

return [
    /*
    | Proxies allowed to tell us the visitor's IP (X-Forwarded-For), comma separated. Needed for
    | per-IP limits: the API always sits behind Vite or Nginx.
    */
    'proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1'))))),
];
