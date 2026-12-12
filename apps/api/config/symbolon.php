<?php

return [
    'profile_photos_disk' => env('SYMBOLON_PROFILE_PHOTOS_DISK', 'local'),
    'evidence_disk' => env('SYMBOLON_EVIDENCE_DISK', 'local'),
    'max_profile_photos' => 3,
    'max_photo_bytes' => 10 * 1024 * 1024,
    'min_age_years' => 18,
    'max_interests' => 8,
    'photo_url_ttl_minutes' => 30,
    'evidence_url_ttl_minutes' => 15,
    'max_active_open_discoveries_per_issuer' => (int) env('SYMBOLON_MAX_ACTIVE_DISCOVERIES', 1),
    'max_active_searches_per_seeker' => (int) env('SYMBOLON_MAX_ACTIVE_SEARCHES_PER_SEEKER', 3),
    'max_active_journeys_per_user' => (int) env('SYMBOLON_MAX_ACTIVE_JOURNEYS_PER_USER', 3),
    'default_max_seekers' => (int) env('SYMBOLON_DEFAULT_MAX_SEEKERS', 5),
    'discovery_expiry_days' => (int) env('SYMBOLON_DISCOVERY_EXPIRY_DAYS', 7),
    'capture_session_ttl_minutes' => 10,
    'release_delay_seconds' => (int) env('SYMBOLON_RELEASE_DELAY_SECONDS', 0),
    'gps_tolerance_meters' => (int) env('SYMBOLON_GPS_TOLERANCE_METERS', 75),
    'max_gps_accuracy_meters' => (int) env('SYMBOLON_MAX_GPS_ACCURACY_METERS', 150),

    // Proof-of-Discovery (PoD) verification settings (SYM-004)
    'pod_driver' => env('SYMBOLON_POD_DRIVER', 'algorithmic_php'),
    'pod_approve_threshold' => (float) env('SYMBOLON_POD_APPROVE_THRESHOLD', 72.0),
    'pod_retry_threshold' => (float) env('SYMBOLON_POD_RETRY_THRESHOLD', 50.0),
    'pod_reject_exact_replay' => (bool) env('SYMBOLON_POD_REJECT_EXACT_REPLAY', true),
    'pod_max_claim_retries' => (int) env('SYMBOLON_POD_MAX_CLAIM_RETRIES', 3),
    'pod_min_image_dimension' => 240,
    'pod_min_blur_variance' => 18.0,
];
