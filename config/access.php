<?php

return [
    'campus_ui' => env('CAMPUS_UI', false),
    // Pertahankan data penugasan lama selama akses dibatasi pada Superadmin.
    'superadmin_only' => env('CAMPUS_SUPERADMIN_ONLY', true),
];
