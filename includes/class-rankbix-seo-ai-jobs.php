<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * AI post generation jobs: storage, locking, logging and the background queue runner.
 *
 * A job is split into small steps (plan, each section, each image, save). Every PHP request runs
 * exactly one step, so no request comes near a host's execution or proxy timeout.
 */
class RankBixSEO_AI_Jobs {

    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom jobs table: the name is $wpdb->prefix plus a constant, and every value goes through $wpdb->prepare()

    const DB_VERSION   = '3';
    const DB_OPTION    = 'rankbix_seo_ai_jobs_db';
    const CRON_HOOK    = 'rankbix_seo_ai_run_queue';
    const MAINT_HOOK   = 'rankbix_seo_ai_maintenance';
    const KEEP_DAYS    = 90;
    const ORPHAN_DAYS  = 7;
    const LOCK_SECONDS = 900;
    const CRON_BUDGET  = 20;
    const MAX_ATTEMPTS = 3;
    /** Normal retries never save more than this; only steps cut off mid-call (host time or memory limits) get here. */
    const MAX_INTERRUPTED = 6;
    const MAX_LOG      = 300;
    const FINAL        = [ 'done', 'failed', 'cancelled' ];

    public static function table(): string {
        global $wpdb;
        return $wpdb->prefix . 'rankbix_seo_ai_jobs';
    }

    public static function maybe_install(): void {
        if ( self::DB_VERSION === get_option( self::DB_OPTION ) ) return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        dbDelta( "CREATE TABLE $table (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'queued',
            source varchar(10) NOT NULL DEFAULT 'now',
            topic varchar(255) NOT NULL DEFAULT '',
            keyword varchar(191) NOT NULL DEFAULT '',
            post_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,
            step_index int(11) NOT NULL DEFAULT 0,
            steps text NULL,
            data longtext NULL,
            log longtext NULL,
            error text NULL,
            attempts tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
            locked_until int(11) UNSIGNED NOT NULL DEFAULT 0,
            scheduled_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            finished_at datetime NULL,
            started_at datetime NULL,
            skipped smallint(5) UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY status_sched (status, scheduled_at),
            KEY started (started_at)
        ) {$wpdb->get_charset_collate()};" );
        // Jobs from before skipped steps were counted: recover the count from their logs.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        foreach ( (array) $wpdb->get_results( "SELECT id, log FROM $table WHERE skipped = 0 AND log LIKE '%Skipped;%'", ARRAY_A ) as $row ) {
            $n = substr_count( (string) $row['log'], 'Skipped;' );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $n ) $wpdb->update( $table, [ 'skipped' => $n ], [ 'id' => (int) $row['id'] ] );
        }
        update_option( self::DB_OPTION, self::DB_VERSION, false );
    }

    public static function create( array $args ): int {
        global $wpdb;
        self::maybe_install();
        $now = current_time( 'mysql', true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert( self::table(), [
            'user_id'      => get_current_user_id(),
            'status'       => 'queued',
            'source'       => $args['source'] ?? 'now',
            'topic'        => mb_substr( (string) ( $args['topic'] ?? '' ), 0, 255 ),
            'keyword'      => mb_substr( (string) ( $args['keyword'] ?? '' ), 0, 191 ),
            'steps'        => wp_json_encode( $args['steps'] ?? [ 'plan' ] ),
            'data'         => wp_json_encode( array_merge( (array) ( $args['data'] ?? [] ), [ 's' => $args['settings'] ?? [] ] ) ),
            'log'          => wp_json_encode( [] ),
            'scheduled_at' => $args['scheduled_at'] ?? $now,
            'created_at'   => $now,
            'updated_at'   => $now,
        ] );
        $id = (int) $wpdb->insert_id;
        if ( $id ) {
            $job = self::get( $id );
            self::log( $job, 'info', 'queue' === $job['source'] ? 'Added to the queue.' : 'Generation started.' );
            self::save( $job );
        }
        return $id;
    }

    public static function get( int $id ): ?array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A );
        if ( ! $row ) return null;
        foreach ( [ 'steps', 'data', 'log' ] as $col ) {
            $row[ $col ] = json_decode( (string) $row[ $col ], true ) ?: [];
        }
        foreach ( [ 'id', 'user_id', 'post_id', 'step_index', 'attempts', 'locked_until' ] as $col ) {
            $row[ $col ] = (int) $row[ $col ];
        }
        return $row;
    }

    public static function save( array $job ): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update( self::table(), [
            'status'      => $job['status'],
            'topic'       => mb_substr( (string) $job['topic'], 0, 255 ),
            'post_id'     => (int) $job['post_id'],
            'step_index'  => (int) $job['step_index'],
            'steps'       => wp_json_encode( $job['steps'] ),
            'data'        => wp_json_encode( $job['data'] ),
            'log'         => wp_json_encode( array_slice( $job['log'], -self::MAX_LOG ) ),
            'error'       => (string) ( $job['error'] ?? '' ),
            'attempts'    => (int) $job['attempts'],
            'scheduled_at'=> (string) $job['scheduled_at'],
            'updated_at'  => current_time( 'mysql', true ),
            'finished_at' => $job['finished_at'] ?? null,
            'started_at'  => $job['started_at'] ?? null,
            'skipped'     => count( (array) ( $job['data']['skipped'] ?? [] ) ),
        ], [ 'id' => (int) $job['id'] ] );
    }

    public static function log( array &$job, string $level, string $message, array $ctx = [] ): void {
        $job['log'][] = array_filter( [
            't'     => time(),
            'level' => $level,
            'step'  => $ctx['step'] ?? ( $job['steps'][ $job['step_index'] ] ?? '' ),
            'msg'   => $message,
            'ms'    => $ctx['ms'] ?? null,
            'model' => $ctx['model'] ?? null,
        ], static fn( $v ) => null !== $v && '' !== $v );
    }

    /**
     * Atomic: only one runner (browser tab or cron) may work on a job at a time.
     * Returns a token (the lock's expiry) that only this runner holds, or 0 when the job is busy.
     */
    private static function lock( int $id ): int {
        global $wpdb;
        $now   = time();
        $token = $now + self::LOCK_SECONDS;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $got = 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET locked_until = %d WHERE id = %d AND locked_until < %d', $token, $id, $now ) );
        return $got ? $token : 0;
    }

    /** Still ours? A runner whose lock expired must not overwrite the work of the runner that took over. */
    private static function owns( int $id, int $token ): bool {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $token === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT locked_until FROM ' . self::table() . ' WHERE id = %d', $id ) );
    }

    private static function unlock( int $id, int $token ): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update( self::table(), [ 'locked_until' => 0 ], [ 'id' => $id, 'locked_until' => $token ] );
    }

    /**
     * Run the next step of a job. Safe to call from AJAX and cron.
     *
     * @return array Public state for the UI.
     */
    public static function run_step( int $id ): array {
        $job = self::get( $id );
        if ( ! $job ) return [ 'error' => 'not_found' ];
        if ( in_array( $job['status'], self::FINAL, true ) ) return self::state( $job );
        $token = self::lock( $id );
        if ( ! $token ) return self::state( $job ) + [ 'busy' => true ];

        if ( function_exists( 'set_time_limit' ) ) @set_time_limit( 600 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged, WordPress.PHP.NoSilencedErrors.Discouraged
        ignore_user_abort( true );

        try {
            $job   = self::get( $id );
            // Read again under the lock: another runner may have finished, failed or cancelled the job since the
            // first read, and running a step now would repeat a paid request (or bring a failed job back).
            if ( ! $job || in_array( $job['status'], self::FINAL, true ) ) {
                self::unlock( $id, $token );
                return $job ? self::state( $job ) : [ 'error' => 'not_found' ];
            }
            $step  = (string) ( $job['steps'][ $job['step_index'] ] ?? 'save' );
            $start = microtime( true );

            // The first step of a new post or of a post refresh counts towards the daily limit.
            if ( in_array( $step, [ 'plan', 'refresh_plan' ], true ) && empty( $job['started_at'] ) ) {
                $limit = self::daily_limit();
                if ( $limit && self::started_today() >= $limit ) {
                    // The daily cap protects the user's API bill; the post waits for tomorrow instead of failing.
                    $job['status']       = 'queued';
                    $job['scheduled_at'] = self::next_day_utc();
                    self::log( $job, 'info', sprintf(
                        /* translators: %d: daily limit */
                        _n( 'Daily limit of %d AI post reached. Moved to tomorrow.', 'Daily limit of %d AI posts reached. Moved to tomorrow.', $limit, 'rankbix-seo' ),
                        $limit
                    ) );
                    self::save( $job );
                    self::unlock( $id, $token );
                    return self::state( $job ) + [ 'deferred' => true ];
                }
                $job['started_at'] = current_time( 'mysql', true );
                // Written now, not after the AI request: a second runner checking the limit meanwhile must count it.
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update( self::table(), [ 'started_at' => $job['started_at'] ], [ 'id' => $id ] );
            }
            $job['status'] = 'running';

            // A step that keeps being cut off before it can record its result would otherwise repeat the
            // same paid AI request forever: stop the job instead.
            if ( (int) $job['attempts'] >= self::MAX_INTERRUPTED ) {
                $job['status']      = 'failed';
                $job['error']       = __( 'Stopped: this step was interrupted several times, usually by the server\'s time or memory limit. Try a shorter post or ask your host to raise the PHP time limit.', 'rankbix-seo' );
                $job['finished_at'] = current_time( 'mysql', true );
                self::log( $job, 'error', $job['error'], [ 'step' => $step ] );
                self::save( $job );
                self::unlock( $id, $token );
                return self::state( $job );
            }
            // Count the attempt before calling the provider, so a step that dies mid-call has used it up.
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->update( self::table(), [ 'attempts' => (int) $job['attempts'] + 1 ], [ 'id' => $id ] );

            $result = RankBixSEO_AI_Writer::run( $job, $step );
            $ms     = (int) round( ( microtime( true ) - $start ) * 1000 );

            if ( ! is_wp_error( $result ) ) {
                self::log( $job, 'success', is_string( $result ) ? $result : RankBixSEO_AI_Writer::label( $step, $job ), [ 'step' => $step, 'ms' => $ms, 'model' => $job['data']['last_model'] ?? null ] );
                unset( $job['data']['retry_after'] );
                $job['attempts'] = 0;
                $job['step_index']++;
            } else {
                $job['attempts']++;
                $edata    = (array) $result->get_error_data();
                $fatal    = in_array( $result->get_error_code(), [ 'rankbix_ai_no_key', 'rankbix_ai_unknown', 'rankbix_ai_fatal' ], true )
                    || in_array( (int) ( $edata['status'] ?? 0 ), [ 401, 403 ], true )
                    || ! empty( $edata['no_quota'] );
                $wait     = min( 120, max( 0, (int) ( $edata['retry_after'] ?? 0 ) ) );
                // Rate limits clear on their own, so they get more patient retries than real errors.
                $patient  = ! empty( $edata['rate_limited'] ) || ! empty( $edata['busy'] );
                $max      = $patient ? 6 : self::MAX_ATTEMPTS;
                if ( $patient && ! $wait ) $wait = min( 120, 30 * $job['attempts'] );
                $give_up  = $fatal || $job['attempts'] >= $max;
                $optional = RankBixSEO_AI_Writer::is_optional( $step );

                if ( ! $give_up ) {
                    // Background runs wait before retrying so rate limits can clear; the browser adds its own delay.
                    $job['scheduled_at']        = gmdate( 'Y-m-d H:i:s', time() + max( 60 * $job['attempts'], $wait ) );
                    $job['data']['retry_after'] = $wait;
                    self::log( $job, 'warning', sprintf( '%s %s', $result->get_error_message(), $wait
                        /* translators: 1: seconds, 2: attempt number, 3: max attempts */
                        ? sprintf( __( 'Waiting %1$ds, then retrying (attempt %2$d of %3$d).', 'rankbix-seo' ), $wait, $job['attempts'] + 1, $max )
                        /* translators: 1: attempt number, 2: max attempts */
                        : sprintf( __( 'Retrying (attempt %1$d of %2$d).', 'rankbix-seo' ), $job['attempts'] + 1, $max ) ), [ 'step' => $step, 'ms' => $ms ] );
                } elseif ( $optional ) {
                    self::log( $job, 'warning', $result->get_error_message() . ' Skipped; the post will be saved without this image.', [ 'step' => $step, 'ms' => $ms ] );
                    $job['data']['skipped'][ $step ] = $result->get_error_message();
                    $job['attempts'] = 0;
                    $job['step_index']++;
                } else {
                    self::log( $job, 'error', $result->get_error_message(), [ 'step' => $step, 'ms' => $ms ] );
                    $job['status']      = 'failed';
                    $job['error']       = $result->get_error_message();
                    $job['finished_at'] = current_time( 'mysql', true );
                }
            }

            if ( 'running' === $job['status'] && $job['step_index'] >= count( $job['steps'] ) ) {
                $job['status']      = 'done';
                $job['finished_at'] = current_time( 'mysql', true );
            }
        } catch ( \Throwable $e ) {
            $job['attempts']++;
            self::log( $job, 'error', 'Unexpected error: ' . $e->getMessage() );
            if ( $job['attempts'] >= self::MAX_ATTEMPTS ) {
                $job['status']      = 'failed';
                $job['error']       = $e->getMessage();
                $job['finished_at'] = current_time( 'mysql', true );
            } else {
                // Wait before the next try like other errors: the queue runner would otherwise pick it up again at once.
                $job['scheduled_at'] = gmdate( 'Y-m-d H:i:s', time() + 60 * $job['attempts'] );
            }
        }

        if ( ! self::owns( $id, $token ) ) {
            // Our lock ran out and another runner took over; its result stands.
            $current = self::get( $id );
            return $current ? self::state( $current ) : [ 'error' => 'not_found' ];
        }
        // Cancel does not wait for the lock, so check it was not pressed while this step ran.
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ( 'cancelled' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM ' . self::table() . ' WHERE id = %d', $id ) ) ) {
            $job['status']      = 'cancelled';
            $job['finished_at'] = $job['finished_at'] ?? current_time( 'mysql', true );
            self::log( $job, 'info', __( 'Cancelled while a step was running. That step finished, but nothing more will run.', 'rankbix-seo' ) );
        }
        self::save( $job );
        self::unlock( $id, $token );
        return self::state( $job );
    }

    public static function state( array $job ): array {
        $total = max( 1, count( $job['steps'] ) );
        $skipped = (array) ( $job['data']['skipped'] ?? [] );
        $durations = [];
        foreach ( (array) $job['log'] as $e ) {
            if ( 'success' === ( $e['level'] ?? '' ) && ! empty( $e['step'] ) && isset( $e['ms'] ) ) $durations[ $e['step'] ] = (int) $e['ms'];
        }
        if ( ! $skipped ) {
            foreach ( $job['log'] as $e ) {
                if ( ! empty( $e['step'] ) && false !== strpos( (string) ( $e['msg'] ?? '' ), 'Skipped;' ) ) {
                    $skipped[ $e['step'] ] = (string) preg_replace( '/\s*Skipped;.*$/s', '', (string) $e['msg'] );
                }
            }
        }
        $steps   = [];
        foreach ( $job['steps'] as $i => $step ) {
            if ( $i < $job['step_index'] ) {
                $st = isset( $skipped[ $step ] ) ? 'skipped' : 'done';
            } elseif ( $i === $job['step_index'] ) {
                $st = 'failed' === $job['status'] ? 'failed' : ( in_array( $job['status'], self::FINAL, true ) ? 'todo' : 'current' );
            } else {
                $st = 'todo';
            }
            $steps[] = [ 'label' => RankBixSEO_AI_Writer::label( $step, $job ), 'status' => $st, 'ms' => $durations[ $step ] ?? null ];
        }
        $skipped_list = [];
        foreach ( $skipped as $step => $reason ) {
            $skipped_list[] = [ 'label' => RankBixSEO_AI_Writer::label( $step, $job ), 'reason' => self::short( (string) $reason ) ];
        }
        return [
            'id'       => (int) $job['id'],
            'status'   => $job['status'],
            'topic'    => $job['topic'],
            'progress' => 'done' === $job['status'] ? 100 : (int) floor( min( $job['step_index'], $total ) / $total * 100 ),
            'steps'    => $steps,
            'planned'  => count( $job['steps'] ) > 1,
            'attempts' => (int) $job['attempts'],
            'wait'     => (int) ( $job['data']['retry_after'] ?? 0 ),
            'error'    => (string) ( $job['error'] ?? '' ),
            'post_id'  => (int) $job['post_id'],
            'edit_url' => $job['post_id'] ? (string) get_edit_post_link( $job['post_id'], 'raw' ) : '',
            'post_status' => $job['post_id'] ? (string) get_post_status( (int) $job['post_id'] ) : '',
            'score'    => isset( $job['data']['score'] ) ? (int) $job['data']['score'] : null,
            'skipped'  => $skipped_list,
            'log'      => self::format_log( $job['log'] ),
        ];
    }

    public static function format_log( array $log ): array {
        return array_map( static function ( $e ) {
            return [
                'time'  => wp_date( get_option( 'time_format' ), (int) ( $e['t'] ?? 0 ) ),
                'level' => (string) ( $e['level'] ?? 'info' ),
                'msg'   => self::short( (string) ( $e['msg'] ?? '' ) ),
                'ms'    => isset( $e['ms'] ) ? (int) $e['ms'] : null,
                'model' => (string) ( $e['model'] ?? '' ),
            ];
        }, $log );
    }

    /** Older entries may hold a provider's full error dump; show only its first sentence and the outcome. */
    private static function short( string $msg ): string {
        if ( mb_strlen( $msg ) <= 260 && false === strpos( $msg, "\n" ) ) return $msg;
        $tail = preg_match( '/((?:Waiting \d+s, then retrying|Retrying) \(attempt \d+ of \d+\)\.|Skipped;.*)$/is', $msg, $m ) ? ' ' . trim( $m[1] ) : '';
        $head = trim( strtok( $msg, "\n" ) );
        $head = preg_replace( '/\s*For more information.*$/i', '', $head );
        if ( mb_strlen( $head ) > 200 ) $head = mb_substr( $head, 0, 197 ) . '...';
        return $head . $tail;
    }

    public static function cancel( int $id ): bool {
        $job = self::get( $id );
        if ( ! $job || in_array( $job['status'], self::FINAL, true ) ) return false;
        $job['status']      = 'cancelled';
        $job['finished_at'] = current_time( 'mysql', true );
        self::log( $job, 'info', 'Cancelled.' );
        self::save( $job );
        return true;
    }

    /** Resume a failed job from the step that failed; completed steps are not repeated. */
    public static function retry( int $id ): bool {
        $job = self::get( $id );
        if ( ! $job || ! in_array( $job['status'], [ 'failed', 'cancelled' ], true ) ) return false;
        $job['status']       = 'queued';
        $job['scheduled_at'] = current_time( 'mysql', true );
        $job['attempts']     = 0;
        $job['error']       = '';
        $job['finished_at'] = null;
        // The user may have fixed the key or billing that made a provider rest; give every provider a fresh start.
        unset( $job['data']['cooldown'], $job['data']['retry_after'] );
        self::log( $job, 'info', 'Retry requested. Continuing from the step that stopped.' );
        self::save( $job );
        return true;
    }

    public static function daily_limit(): int {
        return max( 0, (int) ( RankBixSEO_AI_Content::get_settings()['daily_limit'] ?? 0 ) );
    }

    /** Posts started since midnight in the site's time zone. */
    public static function started_today(): int {
        global $wpdb;
        self::maybe_install();
        $midnight = get_gmt_from_date( wp_date( 'Y-m-d 00:00:00' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE started_at >= %s', $midnight ) );
    }

    private static function next_day_utc(): string {
        // wp_date() takes a real UTC timestamp and applies the site time zone once.
        return get_gmt_from_date( wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ) . ' 00:05:00' );
    }

    /** Queued posts that should have started more than 15 minutes ago, a sign WP-Cron is not running. */
    public static function overdue(): int {
        global $wpdb;
        self::maybe_install();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE status IN ('queued','running') AND scheduled_at < %s AND locked_until < %d", gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS ), time() ) );
    }

    /** Remove images a job created that never made it into a saved post. */
    public static function delete_orphans( int $job_id = 0, int $older_than_days = 0 ): int {
        $args = [
            'post_type'   => 'attachment',
            'post_status' => 'inherit',
            'post_parent' => 0,
            'numberposts' => 200,
            'fields'      => 'ids',
            'meta_query'  => [ $job_id ? [ 'key' => '_rankbix_seo_ai_job', 'value' => $job_id ] : [ 'key' => '_rankbix_seo_ai_job', 'compare' => 'EXISTS' ] ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- daily cleanup only
        ];
        if ( $older_than_days ) {
            $args['date_query'] = [ [ 'before' => $older_than_days . ' days ago', 'column' => 'post_date_gmt' ] ];
        }
        $ids = get_posts( $args );
        foreach ( $ids as $att ) wp_delete_attachment( (int) $att, true );
        return count( $ids );
    }

    /** Daily housekeeping: orphaned images after a week, finished job logs after 90 days. Posts are never touched. */
    public static function maintenance(): void {
        global $wpdb;
        self::maybe_install();
        self::delete_orphans( 0, self::ORPHAN_DAYS );
        // One at a time through delete() so cleanup hooks run (e.g. Pro removes unapplied refresh drafts).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $old = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::table() . " WHERE status IN ('done','failed','cancelled') AND finished_at IS NOT NULL AND finished_at < %s LIMIT 200", gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) );
        foreach ( $old as $old_id ) {
            $old_job = self::get( (int) $old_id );
            // Pro keeps jobs whose output still needs the user, such as an unapplied refresh draft.
            if ( $old_job && ! apply_filters( 'rankbix_seo_ai_job_keep', false, $old_job ) ) self::delete( (int) $old_id );
        }
    }

    public static function delete( int $id ): void {
        global $wpdb;
        $job = self::get( $id );
        if ( $job ) do_action( 'rankbix_seo_ai_job_deleting', $job );
        self::delete_orphans( $id );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete( self::table(), [ 'id' => $id ] );
    }

    public static function list( int $per_page, int $page, string $status = '' ): array {
        global $wpdb;
        self::maybe_install();
        $table  = self::table();
        $where  = $status ? $wpdb->prepare( 'WHERE status = %s', $status ) : '';
        $offset = max( 0, ( $page - 1 ) * $per_page );
        $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, status, source, topic, keyword, post_id, step_index, steps, error, skipped, scheduled_at, created_at, started_at, finished_at FROM $table $where ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ), ARRAY_A );
        $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table $where" );
        return [ 'rows' => $rows ?: [], 'total' => $total ];
    }

    /** @return array<string,int> Jobs per status, plus 'all'. */
    public static function status_counts(): array {
        global $wpdb;
        self::maybe_install();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( 'SELECT status, COUNT(*) AS n FROM ' . self::table() . ' GROUP BY status', ARRAY_A );
        $out  = [ 'all' => 0 ];
        foreach ( (array) $rows as $r ) {
            $out[ $r['status'] ] = (int) $r['n'];
            $out['all']         += (int) $r['n'];
        }
        return $out;
    }

    public static function count_active(): int {
        global $wpdb;
        self::maybe_install();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . self::table() . " WHERE status IN ('queued','running')" );
    }

    /** Make sure a single cron event is waiting while there is queued work. */
    public static function schedule_runner( int $delay = 0 ): void {
        $next = wp_next_scheduled( self::CRON_HOOK );
        $when = time() + max( 0, $delay );
        if ( $next && $next <= $when + 30 ) return;
        if ( $next ) wp_unschedule_event( $next, self::CRON_HOOK );
        wp_schedule_single_event( $when, self::CRON_HOOK );
    }

    /** Cron callback: work through due jobs one step at a time until the time budget is used. */
    public static function run_queue(): void {
        if ( ! rankbix_seo_module( 'ai_content', false ) ) return;
        global $wpdb;
        self::maybe_install();
        $table   = self::table();
        $started = time();

        while ( time() - $started < self::CRON_BUDGET ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE status IN ('queued','running') AND scheduled_at <= %s AND locked_until < %d ORDER BY scheduled_at ASC, id ASC LIMIT 1", current_time( 'mysql', true ), time() ) );
            if ( ! $id ) break;
            // Act as the person who created the job so post author, capabilities and content filters match the browser run.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            wp_set_current_user( (int) $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM $table WHERE id = %d", $id ) ) );
            $state = self::run_step( $id );
            if ( ! empty( $state['busy'] ) || 'not_found' === ( $state['error'] ?? '' ) ) break;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $next = $wpdb->get_var( "SELECT MIN(scheduled_at) FROM $table WHERE status IN ('queued','running')" );
        if ( $next ) {
            $due = strtotime( $next . ' UTC' );
            self::schedule_runner( max( 60, $due - time() ) );
        }
    }
}
