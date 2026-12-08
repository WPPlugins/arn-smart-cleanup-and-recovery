<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Time budget of one cron request of a resumable scheduled run
 * (Backup_Scheduler, Auto_Mode_Manager). The run takes steps while time is
 * left, then stores its state and continues in the next cron request, so a
 * large site no longer keeps one PHP request busy for minutes.
 *
 * The budget is MAX_SECONDS, or half of PHP's max_execution_time when that
 * is lower, so the step that crosses the budget still has room to finish.
 * A single step (one module scan, one table page, the file archive, one
 * pipeline stage) is never split; the budget is checked between steps.
 */
class ARNSMTCLARC_Scheduled_Run_Budget {
    const MAX_SECONDS = 20;

    /** Lock lifetime of one cron request; a request that died frees the run after this. */
    const LOCK_TTL = 900;

    private $started;
    private $seconds;

    public function __construct() {
        $this->started = microtime(true);
        $limit = (int) ini_get('max_execution_time');
        $this->seconds = $limit > 0 ? min(self::MAX_SECONDS, $limit / 2) : self::MAX_SECONDS;
    }

    public function has_time() {
        return microtime(true) - $this->started < $this->seconds;
    }
}
