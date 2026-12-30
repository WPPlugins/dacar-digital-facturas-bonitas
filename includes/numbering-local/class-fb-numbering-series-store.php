<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Store transaccional de contadores y asignaciones locales.
 *
 * El lock serializa cada contador. La transaccion hace atomicos el avance del
 * contador y la asignacion durable al documento.
 */
class FB_Numbering_Series_Store
{
    private const SERIES_TABLE_SUFFIX = 'dacar_fb_numbering_series';
    private const ASSIGNMENTS_TABLE_SUFFIX = 'dacar_fb_numbering_assignments';
    private const LEGACY_SERIES_TABLE_SUFFIX = 'fb_numbering_series';
    private const LEGACY_ASSIGNMENTS_TABLE_SUFFIX = 'fb_numbering_assignments';
    private const DORMANT_SERIES_TABLE_SUFFIX = 'dacar_fb_numbering_series_dormant_legacy_v3';
    private const DORMANT_ASSIGNMENTS_TABLE_SUFFIX = 'dacar_fb_numbering_assignments_dormant_legacy_v3';
    private const SCHEMA_OPTION = 'dacar_fb_numbering_series_schema_version';
    private const LEGACY_SCHEMA_OPTION = 'fb_numbering_series_schema_version';
    private const SCHEMA_VERSION = '3';
    private const LOCK_TIMEOUT = 10;
    private const OPTION_MISSING = '__dacar_fb_numbering_option_missing__';

    public static function ensure_schema(): bool
    {
        global $wpdb;

        if (!isset($wpdb)) {
            return false;
        }

        try {
            return self::validate_or_migrate_schema();
        } catch (\UnexpectedValueException $error) {
            $step = $error->getMessage();
            FB_Logger::log('ERROR', 'numbering_schema_read_failed', [
                'error_code' => preg_match('/^schema_[a-z_]{1,48}$/D', $step) ? $step : 'schema_read_invalid',
            ]);

            return false;
        }
    }

    private static function validate_or_migrate_schema(): bool
    {
        $series_table = self::series_table_name();
        $assignments_table = self::assignments_table_name();
        $legacy_series_table = self::legacy_series_table_name();
        $legacy_assignments_table = self::legacy_assignments_table_name();
        $current = (string) get_option(self::SCHEMA_OPTION, '');
        if (
            $current === self::SCHEMA_VERSION
            && !self::table_exists($legacy_series_table)
            && !self::table_exists($legacy_assignments_table)
            && !self::option_exists(self::LEGACY_SCHEMA_OPTION)
            && self::table_exists($series_table)
            && self::table_exists($assignments_table)
            && self::is_transactional($series_table)
            && self::is_transactional($assignments_table)
        ) {
            return true;
        }

        $migration_lock = self::migration_lock_name();
        if (!self::acquire_mysql_lock($migration_lock)) {
            return false;
        }

        try {
            $old_series = self::table_exists($legacy_series_table);
            $old_assignments = self::table_exists($legacy_assignments_table);
            $new_series = self::table_exists($series_table);
            $new_assignments = self::table_exists($assignments_table);

            if ($old_series !== $old_assignments || $new_series !== $new_assignments) {
                return false;
            }

            if (!$old_series && !$new_series) {
                if (!self::create_schema($series_table, $assignments_table)) {
                    return false;
                }
            } elseif ($old_series && !$new_series) {
                if (
                    !self::valid_table_pair($legacy_series_table, $legacy_assignments_table)
                    || !self::rename_pair_atomically(
                        $legacy_series_table,
                        $legacy_assignments_table,
                        $series_table,
                        $assignments_table
                    )
                ) {
                    return false;
                }
            } elseif (!$old_series) {
                if (!self::valid_table_pair($series_table, $assignments_table)) {
                    return false;
                }
            } elseif (!self::resolve_coexisting_pairs(
                $legacy_series_table,
                $legacy_assignments_table,
                $series_table,
                $assignments_table
            )) {
                return false;
            }

            // Each branch validates the pair that will be active before a rename.
            return self::migrate_schema_option()
                && (string) get_option(self::SCHEMA_OPTION, '') === self::SCHEMA_VERSION;
        } finally {
            self::release_mysql_lock($migration_lock);
        }
    }

    private static function create_schema(string $series_table, string $assignments_table): bool
    {
        global $wpdb;

        if (self::table_exists($series_table) || self::table_exists($assignments_table)) {
            return false;
        }

        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $charset_collate = $wpdb->get_charset_collate();

        $series_sql = "CREATE TABLE {$series_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            plan_scope varchar(32) NOT NULL,
            document_type varchar(64) NOT NULL,
            series varchar(32) NOT NULL,
            exercise_year int(4) unsigned NOT NULL,
            padding tinyint(3) unsigned NOT NULL DEFAULT 4,
            last_counter bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY scope_document_series_year (plan_scope,document_type,series,exercise_year)
        ) ENGINE=InnoDB {$charset_collate};";

        $assignments_sql = "CREATE TABLE {$assignments_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            plan_scope varchar(32) NOT NULL,
            document_type varchar(64) NOT NULL,
            document_key char(64) NOT NULL,
            series varchar(32) NOT NULL,
            exercise_year int(4) unsigned NOT NULL,
            sequence_value bigint(20) unsigned NOT NULL,
            padding tinyint(3) unsigned NOT NULL DEFAULT 4,
            formatted_number varchar(191) NOT NULL,
            formatted_key char(64) NOT NULL,
            assigned_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY assignment_identity (plan_scope,document_type,document_key),
            UNIQUE KEY assignment_number (plan_scope,document_type,series,exercise_year,sequence_value),
            UNIQUE KEY assignment_formatted (plan_scope,formatted_key),
            KEY assignment_series_year (plan_scope,document_type,series,exercise_year)
        ) ENGINE=InnoDB {$charset_collate};";

        dbDelta($series_sql);
        dbDelta($assignments_sql);

        return self::valid_table_pair($series_table, $assignments_table);
    }

    public static function series_table_name(): string
    {
        global $wpdb;

        return $wpdb->prefix . self::SERIES_TABLE_SUFFIX;
    }

    public static function assignments_table_name(): string
    {
        global $wpdb;

        return $wpdb->prefix . self::ASSIGNMENTS_TABLE_SUFFIX;
    }

    private static function legacy_series_table_name(): string
    {
        global $wpdb;

        return $wpdb->prefix . self::LEGACY_SERIES_TABLE_SUFFIX;
    }

    private static function legacy_assignments_table_name(): string
    {
        global $wpdb;

        return $wpdb->prefix . self::LEGACY_ASSIGNMENTS_TABLE_SUFFIX;
    }

    private static function dormant_series_table_name(): string
    {
        global $wpdb;

        return $wpdb->prefix . self::DORMANT_SERIES_TABLE_SUFFIX;
    }

    private static function dormant_assignments_table_name(): string
    {
        global $wpdb;

        return $wpdb->prefix . self::DORMANT_ASSIGNMENTS_TABLE_SUFFIX;
    }

    /**
     * Assign the next sequence to an opaque document identity.
     *
     * @return array<string,mixed>
     */
    public static function assign_next(
        string $plan_scope,
        string $document_type,
        string $series,
        int $year,
        int $padding,
        string $document_identity,
        callable $formatter,
        int $max_sequence = 0
    ): array {
        global $wpdb;

        $plan_scope = self::sanitize_scope($plan_scope);
        $document_type = self::sanitize_scope($document_type);
        $series = self::sanitize_series($series);
        $year = absint($year);
        $padding = max(1, min(25, absint($padding)));
        $max_sequence = absint($max_sequence);
        $document_key = self::document_key($document_identity);

        if (
            $plan_scope === ''
            || $document_type === ''
            || $series === ''
            || $year <= 0
            || $document_key === ''
        ) {
            return self::error_result('invalid_assignment_input');
        }

        if (!self::ensure_schema()) {
            return self::error_result('series_schema_unavailable');
        }

        $lock_name = self::lock_name($plan_scope, $document_type, $series);
        if (!self::acquire_mysql_lock($lock_name)) {
            return self::error_result('series_lock_unavailable');
        }

        $transaction_started = false;

        try {
            if ($wpdb->query('START TRANSACTION') === false) {
                throw new \RuntimeException('transaction_start_failed');
            }
            $transaction_started = true;

            $existing = self::find_assignment_for_update($plan_scope, $document_type, $document_key);
            if (!empty($existing)) {
                if ($wpdb->query('COMMIT') === false) {
                    throw new \RuntimeException('transaction_commit_failed');
                }
                $transaction_started = false;
                $existing['status'] = 'already_assigned';

                return $existing;
            }

            if ($plan_scope === 'free' && self::has_transfer_intent()) {
                throw new \RuntimeException('local_numbering_transferred_to_cerebro');
            }
            $state = self::find_state_for_update($plan_scope, $document_type, $series, $year);
            if (empty($state)) {
                $now = self::now();
                $inserted = $wpdb->insert(
                    self::series_table_name(),
                    [
                        'plan_scope' => $plan_scope,
                        'document_type' => $document_type,
                        'series' => $series,
                        'exercise_year' => $year,
                        'padding' => $padding,
                        'last_counter' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    ['%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s']
                );
                if ($inserted === false) {
                    throw new \RuntimeException('series_insert_failed');
                }

                $state = self::find_state_for_update($plan_scope, $document_type, $series, $year);
            }

            if (empty($state)) {
                throw new \RuntimeException('series_state_unavailable');
            }

            // The caller owns the format contract for new assignments. Existing
            // assignments keep their stored padding and formatted number.
            $effective_padding = $padding;
            $sequence_value = absint($state['last_counter'] ?? 0) + 1;
            if ($max_sequence > 0 && $sequence_value > $max_sequence) {
                throw new \RuntimeException('series_sequence_limit_reached');
            }
            $now = self::now();
            $formatted_number = trim((string) $formatter($sequence_value, $year, $effective_padding, $series));
            if ($formatted_number === '') {
                throw new \RuntimeException('formatted_number_empty');
            }
            $formatted_key = hash('sha256', $formatted_number);

            $updated = $wpdb->update(
                self::series_table_name(),
                [
                    'padding' => $effective_padding,
                    'last_counter' => $sequence_value,
                    'updated_at' => $now,
                ],
                [
                    'plan_scope' => $plan_scope,
                    'document_type' => $document_type,
                    'series' => $series,
                    'exercise_year' => $year,
                ],
                ['%d', '%d', '%s'],
                ['%s', '%s', '%s', '%d']
            );
            if ($updated === false) {
                throw new \RuntimeException('series_update_failed');
            }

            $inserted = $wpdb->insert(
                self::assignments_table_name(),
                [
                    'plan_scope' => $plan_scope,
                    'document_type' => $document_type,
                    'document_key' => $document_key,
                    'series' => $series,
                    'exercise_year' => $year,
                    'sequence_value' => $sequence_value,
                    'padding' => $effective_padding,
                    'formatted_number' => $formatted_number,
                    'formatted_key' => $formatted_key,
                    'assigned_at' => $now,
                ],
                ['%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s']
            );
            if ($inserted === false) {
                throw new \RuntimeException('assignment_insert_failed');
            }

            if ($wpdb->query('COMMIT') === false) {
                throw new \RuntimeException('transaction_commit_failed');
            }
            $transaction_started = false;

            return [
                'plan_scope' => $plan_scope,
                'document_type' => $document_type,
                'document_key' => $document_key,
                'series' => $series,
                'sequence_year' => $year,
                'sequence_value' => $sequence_value,
                'padding' => $effective_padding,
                'formatted_number' => $formatted_number,
                'assigned_at' => $now,
                'status' => 'assigned',
                'error_code' => '',
            ];
        } catch (\Throwable $error) {
            if ($transaction_started) {
                $wpdb->query('ROLLBACK');
            }

            return self::error_result(self::normalize_error_code($error->getMessage()));
        } finally {
            self::release_mysql_lock($lock_name);
        }
    }

    /**
     * @return array<string,mixed>
     */
    public static function get_assignment(string $plan_scope, string $document_type, string $document_identity): array
    {
        global $wpdb;

        $plan_scope = self::sanitize_scope($plan_scope);
        $document_type = self::sanitize_scope($document_type);
        $document_key = self::document_key($document_identity);
        if ($plan_scope === '' || $document_type === '' || $document_key === '' || !self::ensure_schema()) {
            return [];
        }

        $assignments_table = esc_sql(self::assignments_table_name());
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM `{$assignments_table}` WHERE plan_scope = %s AND document_type = %s AND document_key = %s LIMIT 1",
                $plan_scope,
                $document_type,
                $document_key
            ),
            ARRAY_A
        );

        return is_array($row) ? self::normalize_assignment_row($row) : [];
    }

    /**
     * @return array<string,mixed>
     */
    public static function get_state(string $plan_scope, string $document_type, string $series, int $year): array
    {
        global $wpdb;

        $plan_scope = self::sanitize_scope($plan_scope);
        $document_type = self::sanitize_scope($document_type);
        $series = self::sanitize_series($series);
        $year = absint($year);
        if ($plan_scope === '' || $document_type === '' || $series === '' || $year <= 0 || !self::ensure_schema()) {
            return [];
        }

        $series_table = esc_sql(self::series_table_name());
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM `{$series_table}` WHERE plan_scope = %s AND document_type = %s AND series = %s AND exercise_year = %d LIMIT 1",
                $plan_scope,
                $document_type,
                $series,
                $year
            ),
            ARRAY_A
        );

        return is_array($row) ? self::normalize_state_row($row) : [];
    }

    /**
     * @return array<string,mixed>
     */
    private static function find_assignment_for_update(string $plan_scope, string $document_type, string $document_key): array
    {
        global $wpdb;

        $assignments_table = esc_sql(self::assignments_table_name());
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM `{$assignments_table}` WHERE plan_scope = %s AND document_type = %s AND document_key = %s LIMIT 1 FOR UPDATE",
                $plan_scope,
                $document_type,
                $document_key
            ),
            ARRAY_A
        );

        return is_array($row) ? self::normalize_assignment_row($row) : [];
    }

    /**
     * @return array<string,mixed>
     */
    private static function find_state_for_update(string $plan_scope, string $document_type, string $series, int $year): array
    {
        global $wpdb;

        $series_table = esc_sql(self::series_table_name());
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM `{$series_table}` WHERE plan_scope = %s AND document_type = %s AND series = %s AND exercise_year = %d LIMIT 1 FOR UPDATE",
                $plan_scope,
                $document_type,
                $series,
                $year
            ),
            ARRAY_A
        );

        return is_array($row) ? self::normalize_state_row($row) : [];
    }

    private static function resolve_coexisting_pairs(
        string $legacy_series,
        string $legacy_assignments,
        string $series,
        string $assignments
    ): bool {
        if (
            !self::valid_table_pair($legacy_series, $legacy_assignments)
            || !self::valid_table_pair($series, $assignments)
            || !self::pairs_have_equivalent_schema(
                $legacy_series,
                $legacy_assignments,
                $series,
                $assignments
            )
        ) {
            return false;
        }

        $legacy_rows = self::table_row_count($legacy_series) + self::table_row_count($legacy_assignments);
        $new_rows = self::table_row_count($series) + self::table_row_count($assignments);
        $dormant_series = self::dormant_series_table_name();
        $dormant_assignments = self::dormant_assignments_table_name();

        if (self::table_exists($dormant_series) || self::table_exists($dormant_assignments)) {
            return false;
        }

        if ($legacy_rows > 0 && $new_rows === 0) {
            return self::rename_tables_atomically([
                $series => $dormant_series,
                $assignments => $dormant_assignments,
                $legacy_series => $series,
                $legacy_assignments => $assignments,
            ]);
        }

        if (
            $legacy_rows > 0
            && $new_rows > 0
            && !self::pairs_have_equivalent_data(
                $legacy_series,
                $legacy_assignments,
                $series,
                $assignments
            )
        ) {
            return false;
        }

        return self::rename_tables_atomically([
            $legacy_series => $dormant_series,
            $legacy_assignments => $dormant_assignments,
        ]);
    }

    private static function rename_pair_atomically(
        string $legacy_series,
        string $legacy_assignments,
        string $series,
        string $assignments
    ): bool {
        return self::rename_tables_atomically([
            $legacy_series => $series,
            $legacy_assignments => $assignments,
        ]);
    }

    /**
     * @param array<string,string> $renames
     */
    private static function rename_tables_atomically(array $renames): bool
    {
        global $wpdb;

        if (!self::atomic_rename_supported()) {
            return false;
        }

        $clauses = [];
        $identifiers = [];
        foreach ($renames as $source => $target) {
            $source_identifier = self::quote_identifier($source);
            $target_identifier = self::quote_identifier($target);
            if (
                $source_identifier === ''
                || $target_identifier === ''
                || !self::table_exists($source)
                || (self::table_exists($target) && !array_key_exists($target, $renames))
                || !self::is_transactional($source)
            ) {
                return false;
            }
            $clauses[] = $source_identifier . ' TO ' . $target_identifier;
            $identifiers[] = $source;
            $identifiers[] = $target;
        }

        if ($clauses === []) {
            return false;
        }

        $supports_identifiers = $wpdb->has_cap('identifier_placeholders');
        if ($supports_identifiers && count($renames) === 2) {
            $query = $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- The capability check limits %i to supporting WordPress versions.
                'RENAME TABLE %i TO %i, %i TO %i',
                $identifiers[0], $identifiers[1], $identifiers[2], $identifiers[3]
            );
        } elseif ($supports_identifiers && count($renames) === 4) {
            $query = $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- The capability check limits %i to supporting WordPress versions.
                'RENAME TABLE %i TO %i, %i TO %i, %i TO %i, %i TO %i',
                $identifiers[0], $identifiers[1], $identifiers[2], $identifiers[3],
                $identifiers[4], $identifiers[5], $identifiers[6], $identifiers[7]
            );
        } else {
            $query = 'RENAME TABLE ' . implode(', ', $clauses);
        }

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- Legacy clauses contain only identifiers validated by quote_identifier() above.
        return $wpdb->query($query) !== false;
    }

    private static function atomic_rename_supported(): bool
    {
        global $wpdb;

        $raw_version = $wpdb->get_var('SELECT VERSION()');
        self::require_schema_result(is_string($raw_version) && $raw_version !== '', 'schema_server_version');
        $raw_version = strtolower($raw_version);
        if (!preg_match('/([0-9]+\.[0-9]+\.[0-9]+)/', $raw_version, $match)) {
            return false;
        }

        $version = $match[1];
        if (strpos($raw_version, 'mariadb') !== false) {
            return version_compare($version, '10.6.1', '>=');
        }

        return version_compare($version, '8.0.0', '>=');
    }

    private static function valid_table_pair(string $series_table, string $assignments_table): bool
    {
        return self::table_contract_is_valid($series_table, 'series')
            && self::table_contract_is_valid($assignments_table, 'assignments');
    }

    private static function table_contract_is_valid(string $table, string $kind): bool
    {
        global $wpdb;

        if (!self::table_exists($table) || !self::is_transactional($table)) {
            return false;
        }

        $quoted = self::quote_identifier($table);
        if ($quoted === '') {
            return false;
        }

        $columns = $wpdb->get_results("SHOW FULL COLUMNS FROM {$quoted}", ARRAY_A);
        self::require_schema_result(is_array($columns), 'schema_table_columns');
        $column_names = [];
        foreach ((array) $columns as $column) {
            $column_names[] = (string) ($column['Field'] ?? '');
        }

        $expected_columns = $kind === 'series'
            ? ['id', 'plan_scope', 'document_type', 'series', 'exercise_year', 'padding', 'last_counter', 'created_at', 'updated_at']
            : ['id', 'plan_scope', 'document_type', 'document_key', 'series', 'exercise_year', 'sequence_value', 'padding', 'formatted_number', 'formatted_key', 'assigned_at'];

        if ($column_names !== $expected_columns) {
            return false;
        }

        $rows = $wpdb->get_results("SHOW INDEX FROM {$quoted}", ARRAY_A);
        self::require_schema_result(is_array($rows), 'schema_table_indexes');
        $indexes = [];
        foreach ((array) $rows as $row) {
            $name = (string) ($row['Key_name'] ?? '');
            $indexes[$name]['unique'] = (int) ($row['Non_unique'] ?? 1) === 0;
            $indexes[$name]['columns'][(int) ($row['Seq_in_index'] ?? 0)] = (string) ($row['Column_name'] ?? '');
        }
        foreach ($indexes as &$index) {
            ksort($index['columns']);
            $index['columns'] = array_values($index['columns']);
        }
        unset($index);
        ksort($indexes);

        $expected_indexes = $kind === 'series'
            ? [
                'PRIMARY' => ['unique' => true, 'columns' => ['id']],
                'scope_document_series_year' => ['unique' => true, 'columns' => ['plan_scope', 'document_type', 'series', 'exercise_year']],
            ]
            : [
                'PRIMARY' => ['unique' => true, 'columns' => ['id']],
                'assignment_formatted' => ['unique' => true, 'columns' => ['plan_scope', 'formatted_key']],
                'assignment_identity' => ['unique' => true, 'columns' => ['plan_scope', 'document_type', 'document_key']],
                'assignment_number' => ['unique' => true, 'columns' => ['plan_scope', 'document_type', 'series', 'exercise_year', 'sequence_value']],
                'assignment_series_year' => ['unique' => false, 'columns' => ['plan_scope', 'document_type', 'series', 'exercise_year']],
            ];
        ksort($expected_indexes);

        return $indexes === $expected_indexes;
    }

    private static function pairs_have_equivalent_schema(
        string $legacy_series,
        string $legacy_assignments,
        string $series,
        string $assignments
    ): bool {
        return self::table_schema_fingerprint($legacy_series) === self::table_schema_fingerprint($series)
            && self::table_schema_fingerprint($legacy_assignments) === self::table_schema_fingerprint($assignments)
            && self::table_triggers_fingerprint($legacy_series) === self::table_triggers_fingerprint($series)
            && self::table_triggers_fingerprint($legacy_assignments) === self::table_triggers_fingerprint($assignments)
            && self::auto_increment_is_equivalent($legacy_series, $series)
            && self::auto_increment_is_equivalent($legacy_assignments, $assignments);
    }

    private static function pairs_have_equivalent_data(
        string $legacy_series,
        string $legacy_assignments,
        string $series,
        string $assignments
    ): bool {
        return self::table_data_fingerprint($legacy_series) === self::table_data_fingerprint($series)
            && self::table_data_fingerprint($legacy_assignments) === self::table_data_fingerprint($assignments);
    }

    private static function table_schema_fingerprint(string $table): string
    {
        global $wpdb;

        $quoted = self::schema_identifier($table);
        $row = $wpdb->get_row("SHOW CREATE TABLE {$quoted}", ARRAY_A);
        $create = $row['Create Table'] ?? null;
        self::require_schema_result(is_string($create) && $create !== '', 'schema_table_definition');
        $create = preg_replace('/^CREATE TABLE (?:`[^`]+`|[A-Za-z0-9_]+)(?=\s*\()/i', 'CREATE TABLE `__table__`', $create, 1, $normalized);
        $create = preg_replace('/\sAUTO_INCREMENT=[0-9]+/', '', (string) $create);

        self::require_schema_result($normalized === 1 && is_string($create) && $create !== '', 'schema_table_definition');

        return hash('sha256', $create);
    }

    private static function table_triggers_fingerprint(string $table): string
    {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare('SHOW TRIGGERS WHERE `Table` = %s', $table),
            ARRAY_A
        );
        self::require_schema_result(is_array($rows), 'schema_table_triggers');
        $normalized = [];
        foreach ($rows as $row) {
            unset($row['Trigger'], $row['Table'], $row['Created']);
            ksort($row);
            $normalized[] = $row;
        }

        return self::schema_digest($normalized, 'schema_table_triggers');
    }

    private static function table_data_fingerprint(string $table): string
    {
        global $wpdb;

        $quoted = self::schema_identifier($table);
        $rows = $wpdb->get_results("SELECT * FROM {$quoted} ORDER BY id ASC", ARRAY_A);
        self::require_schema_result(is_array($rows), 'schema_table_data');

        return self::schema_digest($rows, 'schema_table_data');
    }

    private static function auto_increment_is_equivalent(string $left, string $right): bool
    {
        $left_state = self::auto_increment_state($left);
        $right_state = self::auto_increment_state($right);
        if ($left_state['next'] === $right_state['next']) {
            return true;
        }

        return $left_state['next'] > $left_state['max_id']
            && $right_state['next'] > $right_state['max_id'];
    }

    /**
     * @return array{next:int,max_id:int}
     */
    private static function auto_increment_state(string $table): array
    {
        global $wpdb;

        $quoted = self::schema_identifier($table);
        $status = $wpdb->get_row(
            $wpdb->prepare('SHOW TABLE STATUS LIKE %s', self::escape_like($table)),
            ARRAY_A
        );
        $next = self::schema_integer($status['Auto_increment'] ?? null, 1, 'schema_auto_increment');
        $max_id = self::schema_integer(
            $wpdb->get_var("SELECT COALESCE(MAX(id), 0) FROM {$quoted}"),
            0,
            'schema_table_max_id'
        );

        return ['next' => $next, 'max_id' => $max_id];
    }

    private static function table_row_count(string $table): int
    {
        global $wpdb;

        $quoted = self::schema_identifier($table);

        return self::schema_integer($wpdb->get_var("SELECT COUNT(*) FROM {$quoted}"), 0, 'schema_table_count');
    }

    private static function schema_identifier(string $table): string
    {
        $quoted = self::quote_identifier($table);
        if ($quoted === '') {
            throw new \UnexpectedValueException('schema_table_identifier');
        }

        return $quoted;
    }

    private static function schema_digest(array $rows, string $step): string
    {
        $json = wp_json_encode($rows);
        self::require_schema_result(is_string($json), $step);

        return hash('sha256', $json);
    }

    private static function schema_integer($raw, int $minimum, string $step): int
    {
        $value = is_string($raw) || is_int($raw)
            ? filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]])
            : false;
        self::require_schema_result($value !== false, $step);

        return $value;
    }

    private static function require_schema_result(bool $valid, string $step): void
    {
        global $wpdb;

        // Check before another query can replace wpdb's error state.
        if (!$valid || $wpdb->last_error !== '') {
            throw new \UnexpectedValueException(esc_html($step));
        }
    }

    private static function migrate_schema_option(): bool
    {
        $legacy = get_option(self::LEGACY_SCHEMA_OPTION, self::OPTION_MISSING);
        $current = get_option(self::SCHEMA_OPTION, self::OPTION_MISSING);

        if (
            $legacy !== self::OPTION_MISSING
            && $current !== self::OPTION_MISSING
            && (string) $legacy !== (string) $current
        ) {
            return false;
        }

        $effective = $current !== self::OPTION_MISSING ? (string) $current : (string) $legacy;
        if ($effective === self::OPTION_MISSING || $effective === '') {
            $effective = self::SCHEMA_VERSION;
        }
        if ($effective !== self::SCHEMA_VERSION) {
            return false;
        }

        if ($current === self::OPTION_MISSING) {
            if (!update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false)) {
                return false;
            }
            if ((string) get_option(self::SCHEMA_OPTION, '') !== self::SCHEMA_VERSION) {
                return false;
            }
        }

        if ($legacy !== self::OPTION_MISSING) {
            delete_option(self::LEGACY_SCHEMA_OPTION);
            if (self::option_exists(self::LEGACY_SCHEMA_OPTION)) {
                return false;
            }
        }

        return true;
    }

    private static function option_exists(string $name): bool
    {
        return get_option($name, self::OPTION_MISSING) !== self::OPTION_MISSING;
    }

    private static function table_exists(string $table): bool
    {
        global $wpdb;

        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', self::escape_like($table)));
        self::require_schema_result($found === null || is_string($found), 'schema_table_exists');

        return $found === $table;
    }

    private static function is_transactional(string $table): bool
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare('SHOW TABLE STATUS LIKE %s', self::escape_like($table)),
            ARRAY_A
        );
        self::require_schema_result(is_array($row), 'schema_table_engine');
        $engine = is_array($row) ? strtolower((string) ($row['Engine'] ?? '')) : '';

        return $engine === 'innodb';
    }

    private static function escape_like(string $value): string
    {
        global $wpdb;

        return method_exists($wpdb, 'esc_like')
            ? $wpdb->esc_like($value)
            : addcslashes($value, '_%\\');
    }

    private static function quote_identifier(string $value): string
    {
        if ($value === '' || !preg_match('/^[A-Za-z0-9_]+$/', $value)) {
            return '';
        }

        return '`' . $value . '`';
    }

    private static function acquire_mysql_lock(string $lock_name): bool
    {
        global $wpdb;

        $result = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock_name, self::LOCK_TIMEOUT));

        return (string) $result === '1';
    }

    private static function release_mysql_lock(string $lock_name): void
    {
        global $wpdb;

        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
    }

    private static function lock_name(string $plan_scope, string $document_type, string $series): string
    {
        global $wpdb;
        $scope = $plan_scope === 'free' ? 'free' : $plan_scope . '|' . $document_type . '|' . $series;
        return 'dacar_fb_numbering_' . md5($wpdb->prefix . '|' . $scope);
    }

    public static function has_transfer_intent(): bool
    {
        return self::transfer_intent('simplificada') !== null || self::transfer_intent('free_cortesia') !== null;
    }

    public static function transfer_intent(string $line): ?array
    {
        global $wpdb;
        if (!in_array($line, ['simplificada', 'free_cortesia'], true)) {
            return null;
        }
        $raw = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            self::transfer_option($line)
        ));
        if ($wpdb->last_error !== '') {
            throw new \RuntimeException('fb_numbering_transfer_state_unavailable');
        }
        if ($raw === null) {
            return null;
        }
        $intent = maybe_unserialize($raw);
        if (!is_array($intent) || !isset($intent['transfer'], $intent['installation_id'], $intent['site_id'])) {
            throw new \RuntimeException('fb_numbering_transfer_state_invalid');
        }
        return $intent;
    }

    /**
     * Persist the freeze before handing the snapshot to the signed connector.
     * This lock is the same one used by every local allocation of this series.
     */
    public static function freeze_free_series(string $line, string $series, callable $build): array
    {
        global $wpdb;
        if (!in_array([$line, $series], [['simplificada', 'fsfr'], ['free_cortesia', 'dcfr']], true)
            || !self::ensure_schema()) {
            throw new \RuntimeException('fb_numbering_transfer_state_unavailable');
        }
        $key = self::lock_name('free', $line, $series);
        if (!self::acquire_mysql_lock($key)) {
            throw new \RuntimeException('fb_numbering_transfer_busy');
        }
        try {
            $existing = self::transfer_intent($line);
            if ($existing !== null) {
                return $existing;
            }
            $series_table = self::series_table_name();
            $assignments_table = self::assignments_table_name();
            $series_identifier = self::quote_identifier($series_table);
            $assignments_identifier = self::quote_identifier($assignments_table);
            if ($series_identifier === '' || $assignments_identifier === '') {
                throw new \RuntimeException('fb_numbering_transfer_state_unavailable');
            }

            $supports_identifiers = $wpdb->has_cap('identifier_placeholders');
            if ($supports_identifiers) {
                $counters_query = $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- The capability check limits %i to supporting WordPress versions.
                    'SELECT exercise_year, last_counter FROM %i WHERE plan_scope = %s AND document_type = %s AND series = %s ORDER BY exercise_year',
                    $series_table, 'free', $line, $series
                );
            } else {
                $counters_query = $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- WordPress before 6.2 requires the validated identifier here.
                    'SELECT exercise_year, last_counter FROM ' . $series_identifier
                    . ' WHERE plan_scope = %s AND document_type = %s AND series = %s ORDER BY exercise_year',
                    'free', $line, $series
                );
            }
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- Both branches prepare the values and either bind or validate the table identifier.
            $counters = $wpdb->get_results($counters_query, ARRAY_A);
            if (!is_array($counters) || $wpdb->last_error !== '') {
                throw new \RuntimeException('fb_numbering_transfer_state_unavailable');
            }

            if ($supports_identifiers) {
                $assignments_query = $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedIdentifierPlaceholder -- The capability check limits %i to supporting WordPress versions.
                    'SELECT document_key, exercise_year, sequence_value, padding, formatted_number FROM %i WHERE plan_scope = %s AND document_type = %s AND series = %s',
                    $assignments_table, 'free', $line, $series
                );
            } else {
                $assignments_query = $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- WordPress before 6.2 requires the validated identifier here.
                    'SELECT document_key, exercise_year, sequence_value, padding, formatted_number FROM ' . $assignments_identifier
                    . ' WHERE plan_scope = %s AND document_type = %s AND series = %s',
                    'free', $line, $series
                );
            }
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- Both branches prepare the values and either bind or validate the table identifier.
            $assignments = $wpdb->get_results($assignments_query, ARRAY_A);
            if (!is_array($assignments) || $wpdb->last_error !== '') {
                throw new \RuntimeException('fb_numbering_transfer_state_unavailable');
            }
            $intent = $build($counters, $assignments);
            $option = self::transfer_option($line);
            $inserted = $wpdb->query($wpdb->prepare(
                "INSERT INTO {$wpdb->options} (option_name, option_value, autoload)
                SELECT %s, %s, 'off' WHERE IS_USED_LOCK(%s) = CONNECTION_ID()",
                $option, maybe_serialize($intent), $key
            ));
            if ($inserted !== 1) {
                throw new \RuntimeException('fb_numbering_transfer_state_unavailable');
            }
            wp_cache_delete($option, 'options');
            wp_cache_delete('notoptions', 'options');
            return $intent;
        } finally {
            self::release_mysql_lock($key);
        }
    }

    public static function confirm_free_transfer(string $line, array $intent, string $hash): bool
    {
        $stored = self::transfer_intent($line);
        if ($stored === null || $stored['transfer'] !== $intent['transfer']
            || $stored['site_id'] !== $intent['site_id'] || $stored['installation_id'] !== $intent['installation_id']) {
            return false;
        }
        if (isset($stored['receipt'])) {
            return hash_equals($stored['receipt'], $hash);
        }
        $stored['receipt'] = $hash;
        update_option(self::transfer_option($line), $stored, false);
        return (self::transfer_intent($line)['receipt'] ?? '') === $hash;
    }

    private static function transfer_option(string $line): string
    {
        return 'dacar_fb_numbering_transfer_v1_' . $line;
    }

    private static function migration_lock_name(): string
    {
        global $wpdb;

        return 'dacar_fb_numbering_schema_' . md5((string) $wpdb->prefix);
    }

    private static function document_key(string $document_identity): string
    {
        $document_identity = trim($document_identity);

        return $document_identity === '' ? '' : hash('sha256', $document_identity);
    }

    private static function sanitize_scope(string $value): string
    {
        return sanitize_key($value);
    }

    private static function sanitize_series(string $value): string
    {
        $value = strtoupper(trim($value));
        $value = preg_replace('/[^A-Z0-9_-]/', '', $value);

        return substr((string) $value, 0, 32);
    }

    private static function now(): string
    {
        return function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s');
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private static function normalize_state_row(array $row): array
    {
        return [
            'id' => absint($row['id'] ?? 0),
            'plan_scope' => self::sanitize_scope((string) ($row['plan_scope'] ?? '')),
            'document_type' => self::sanitize_scope((string) ($row['document_type'] ?? '')),
            'series' => self::sanitize_series((string) ($row['series'] ?? '')),
            'exercise_year' => absint($row['exercise_year'] ?? 0),
            'padding' => absint($row['padding'] ?? 0),
            'last_counter' => absint($row['last_counter'] ?? 0),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private static function normalize_assignment_row(array $row): array
    {
        return [
            'plan_scope' => self::sanitize_scope((string) ($row['plan_scope'] ?? '')),
            'document_type' => self::sanitize_scope((string) ($row['document_type'] ?? '')),
            'document_key' => (string) ($row['document_key'] ?? ''),
            'series' => self::sanitize_series((string) ($row['series'] ?? '')),
            'sequence_year' => absint($row['exercise_year'] ?? 0),
            'sequence_value' => absint($row['sequence_value'] ?? 0),
            'padding' => absint($row['padding'] ?? 0),
            'formatted_number' => (string) ($row['formatted_number'] ?? ''),
            'assigned_at' => (string) ($row['assigned_at'] ?? ''),
            'status' => 'assigned',
            'error_code' => '',
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function error_result(string $error_code): array
    {
        return [
            'status' => 'error',
            'error_code' => self::normalize_error_code($error_code),
            'sequence_value' => 0,
        ];
    }

    private static function normalize_error_code(string $value): string
    {
        $value = sanitize_key($value);

        return $value !== '' ? $value : 'numbering_store_failed';
    }
}
