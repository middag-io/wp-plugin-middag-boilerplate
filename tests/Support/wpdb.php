<?php

declare(strict_types=1);

// A minimal stand-in for WordPress's wpdb class, for tests that boot the
// kernel without WordPress. It records the inserts and queries it receives.
if (!class_exists('wpdb', false)) {
    // phpcs:ignore
    class wpdb
    {
        public string $prefix = 'wp_';

        public string $charset = 'utf8mb4';

        public string $last_error = '';

        public int $insert_id = 0;

        /** @var list<array{table: string, data: array<string, mixed>}> */
        public array $inserted = [];

        /** @var list<string> */
        public array $queries = [];

        /**
         * @param array<string, mixed> $data
         */
        public function insert(string $table, array $data): int
        {
            $this->inserted[] = ['table' => $table, 'data' => $data];
            $this->insert_id = \count($this->inserted);

            return 1;
        }

        public function query(string $sql): int
        {
            $this->queries[] = $sql;

            return 1;
        }
    }
}
