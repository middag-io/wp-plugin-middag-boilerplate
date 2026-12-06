<?php

declare(strict_types=1);

// A minimal stand-in for WordPress's wpdb class, for tests that boot the
// kernel without WordPress. Only the members the boot path reads.
if (!class_exists('wpdb', false)) {
    // phpcs:ignore
    class wpdb
    {
        public string $prefix = 'wp_';

        public string $charset = 'utf8mb4';
    }
}
