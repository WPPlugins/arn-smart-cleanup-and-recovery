<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Scanner_Cron_Residue extends ARNSMTCLARC_Base_Scanner {
    public function get_module() {
        return 'cron-residue';
    }

    public function scan($scope) {
        $items = array();
        $cron = _get_cron_array();
        if (!is_array($cron)) { return $items; }
        $now = time();
        $seen = array();
        foreach ($cron as $timestamp => $hooks) {
            if (!is_array($hooks) || (int) $timestamp > $now + DAY_IN_SECONDS) { continue; }
            foreach ($hooks as $hook => $events) {
                $hook = sanitize_key($hook);
                if ($hook === '' || isset($seen[$hook])) { continue; }
                $seen[$hook] = true;
                $age = max(0, $now - (int) $timestamp);
                if ($age < 7 * DAY_IN_SECONDS && strpos($hook, 'deprecated') === false && strpos($hook, 'legacy') === false) { continue; }
                $items[] = $this->build_item('cron-residue', 'stale_cron_hook', 'cron_' . md5($hook), __('Stale cron hook', 'arn-smart-cleanup-and-recovery'), 'medium', 'medium', 72, array(
                    'title' => sprintf(__('Stale cron hook: %s', 'arn-smart-cleanup-and-recovery'), $hook),
                    'description' => __('Cron event appears stale or legacy. It is review-only unless a future registry adapter explicitly marks it safe.', 'arn-smart-cleanup-and-recovery'),
                    'option_name' => 'cron',
                    'cron_hook' => $hook,
                    'timestamp' => (int) $timestamp,
                    'cleanup_mode' => 'cron_residue_review',
                    'deletable' => false,
                ));
            }
        }
        return array_slice($items, 0, 200);
    }
}
