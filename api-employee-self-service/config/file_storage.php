<?php

// Upload folders (App\Support\FileStorage). Set them in .env; empty root = storage/ of this app.
return [
    // this API's uploads: leave / permit / medical attachments and IDP / Talent Development photos sent from the mobile app
    'root' => env('FILE_STORAGE_PATH'),
    // hris-backend's upload folder (its FILE_STORAGE_PATH), read only: Business Trip booking / ticket files uploaded in HRIS,
    // Medical claims entered in HRIS
    'other_root' => env('HRIS_STORAGE_PATH'),
];
