<?php

return [
    'profile_photos_disk' => env('SYMBOLON_PROFILE_PHOTOS_DISK', 'local'),
    'max_profile_photos' => 3,
    'max_photo_bytes' => 5 * 1024 * 1024,
    'min_age_years' => 18,
    'max_interests' => 8,
    'photo_url_ttl_minutes' => 30,
];
