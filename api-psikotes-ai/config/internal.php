<?php

// full-api (12-12-2026): server-to-server calls of the recruitment portal (routes api/internal/portal/*). The key is the portal's
// INTERNAL_API_KEY (the same secret on both sides); empty = the routes refuse every call.
return [
    'portal_key' => (string) env('INTERNAL_API_KEY', ''),
];
