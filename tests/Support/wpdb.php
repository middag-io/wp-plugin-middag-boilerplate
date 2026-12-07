<?php

declare(strict_types=1);

// A minimal stand-in for WordPress's wpdb class, for tests that boot the
// kernel without WordPress. It records the inserts and queries it receives.
// The result-format constant WordPress defines beside wpdb.
if (!\defined('ARRAY_A')) {
    \define('ARRAY_A', 'ARRAY_A');
}

if (!class_exists('wpdb', false)) {
    // phpcs:ignore
    // WordPress's wpdb allows dynamic properties; the adapter keeps its
    // transaction state on it.
    #[AllowDynamicProperties]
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

        /** @var list<array<string, mixed>> what get_results() answers */
        public array $results = [];

        public function get_charset_collate(): string
        {
            return 'DEFAULT CHARACTER SET utf8mb4';
        }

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

        /**
         * @return list<array<string, mixed>>
         */
        public function get_results(string $sql, string $output = 'OBJECT'): array
        {
            $this->queries[] = $sql;

            return $this->results;
        }

        public function _real_escape(string $value): string
        {
            return addslashes($value);
        }

        public function remove_placeholder_escape(string $sql): string
        {
            return $sql;
        }
    }
}
