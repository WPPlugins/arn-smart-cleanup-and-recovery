<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * dispatch() intentionally does not hardcode a switch over job types calling
 * into concrete Runner/Manager classes - that couples this class to every
 * consumer's implementation. Instead: a small static handler registry. Each
 * feature that needs background/async execution registers its own callable
 * for its job type via register_handler(). Dispatching to an unregistered
 * job type fails loudly with a WP_Error - same "no silent skip" rule as
 * everywhere else in this codebase - rather than silently no-op'ing or
 * calling a class that doesn't exist.
 */
class ARNSMTCLARC_Async_Queue_Runner {
    const HOOK = 'arnsmtclarc_async_queue_runner';

    /** Jobs one runner request works on. */
    const RUN_LIMIT = 3;

    /** @var array<string,callable> job_type => handler(payload, job_id) */
    private static $handlers = array();

    public static function register_handler($job_type, callable $handler) {
        self::$handlers[sanitize_key($job_type)] = $handler;
    }

    public static function register_hooks() {
        add_action(self::HOOK, array(__CLASS__, 'run_due_jobs'));
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + 60, 'hourly', self::HOOK);
        }
    }

    public static function enqueue($job_type, array $payload = array(), $reference_type = '', $reference_id = '') {
        $payload['queued_async'] = true;
        $job_id = ARNSMTCLARC_Queue_Repository::insert($job_type, $payload, $reference_type ?: $job_type, $reference_id ?: ($payload['reference_id'] ?? ''));
        if (!$job_id) {
            return new WP_Error('arnsmtclarc_async_queue_failed', __('Background job could not be queued.', 'arn-smart-cleanup-and-recovery'));
        }
        // The hourly event is always scheduled, so a job queued now gets its own run in a few
        // seconds unless the next run is already that close. WordPress drops a single event
        // when one of the same hook and arguments is due within ten minutes, so this run
        // carries its job limit as an argument to stay apart from the hourly event.
        $next = wp_next_scheduled(self::HOOK);
        if (!$next || $next > time() + 60) {
            wp_schedule_single_event(time() + 5, self::HOOK, array(self::RUN_LIMIT));
        }
        return $job_id;
    }

    public static function run_due_jobs($limit = self::RUN_LIMIT) {
        if (ARNSMTCLARC_Queue_Lock_Manager::wait_for_restore(self::HOOK)) {
            return array();
        }
        $jobs = ARNSMTCLARC_Queue_Repository::pending(max(1, min(10, absint($limit))));
        $processed = array();
        foreach ($jobs as $job) {
            $processed[] = self::run_job($job);
        }
        return $processed;
    }

    public static function run_job(array $job) {
        $job_id = sanitize_text_field($job['job_id'] ?? '');
        $job_type = sanitize_key($job['job_type'] ?? '');
        if ($job_id === '') { return array('status' => 'skipped'); }

        // Checked BEFORE the lock and before mark_running(): a locked product
        // must not touch the job at all. It stays 'pending' and simply runs
        $lock = ARNSMTCLARC_Queue_Lock_Manager::acquire('async_' . $job_type, $job_id, 900);
        if (is_wp_error($lock)) {
            ARNSMTCLARC_Queue_Repository::update_progress($job_id, (int) ($job['progress'] ?? 0), array('lock_wait' => current_time('mysql')));
            return array('job_id' => $job_id, 'status' => 'locked');
        }

        ARNSMTCLARC_Queue_Repository::mark_running($job_id);
        try {
            $payload = isset($job['payload']) && is_array($job['payload']) ? $job['payload'] : array();
            $result = self::dispatch($job_type, $payload, $job_id);
            if (is_wp_error($result)) {
                ARNSMTCLARC_Queue_Repository::mark_failed($job_id, $result->get_error_message());
                ARNSMTCLARC_Queue_Lock_Manager::release($lock['lock_id']);
                return array('job_id' => $job_id, 'status' => 'failed', 'error' => $result->get_error_message());
            }
            ARNSMTCLARC_Queue_Repository::mark_completed($job_id, array('result' => $result));
            ARNSMTCLARC_Queue_Lock_Manager::release($lock['lock_id']);
            return array('job_id' => $job_id, 'status' => 'completed', 'result' => $result);
        } catch (Throwable $e) {
            ARNSMTCLARC_Queue_Repository::mark_failed($job_id, $e->getMessage());
            ARNSMTCLARC_Queue_Lock_Manager::release($lock['lock_id']);
            return array('job_id' => $job_id, 'status' => 'failed', 'error' => $e->getMessage());
        }
    }

    private static function dispatch($job_type, array $payload, $job_id) {
        if (!isset(self::$handlers[$job_type])) {
            return new WP_Error(
                'arnsmtclarc_unknown_async_job',
                sprintf(
                    /* translators: %s: job type */
                    __('No background handler is registered for job type "%s" yet.', 'arn-smart-cleanup-and-recovery'),
                    $job_type
                )
            );
        }

        return call_user_func(self::$handlers[$job_type], $payload, $job_id);
    }
}
