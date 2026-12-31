<?php

return [

    /*
    | How long a mobile app login lasts, in hours (2026-12-31). After that the app gets 401 and
    | the employee logs in again; POST /auth/refresh swaps a token that still works for a new one.
    | Only app logins carry this; other tokens are not touched.
    */
    'token_hours' => (int) env('MOBILE_TOKEN_HOURS', 24),

];
