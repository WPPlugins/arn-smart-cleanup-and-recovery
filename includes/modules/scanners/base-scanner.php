<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Base for the general WordPress-cleanup scanners (revisions, autosaves,
 * trash, expired transients, orphan meta, cron/widget residue, heavy
 * autoload options) - all own the 'wordpress-cleanup' scope, reachable
 * both directly and as part of Cleanup Launcher's scope=all aggregate run.
 */
abstract class ARNSMTCLARC_Base_Scanner implements ARNSMTCLARC_Scannable_Module_Interface {

    abstract public function get_module();

    abstract public function scan($scope);

    public function owning_scope() {
        return 'wordpress-cleanup';
    }

    /**
     * A scanner lists at most $limit rows of its kind per run and asks the
     * database for one more. When that extra row came back it is dropped here
     * and true is returned: the site has more than the list shows.
     */
    protected function over_limit(&$rows, $limit) {
        $rows = (array) $rows;
        if (count($rows) <= $limit) {
            return false;
        }

        $rows = array_slice($rows, 0, $limit);
        return true;
    }

    /**
     * Read-only row for a list cut at $limit, so the count on screen is not
     * read as the site's total. It is never cleaned up.
     */
    protected function limit_note($limit) {
        return $this->build_item(
            $this->get_module(),
            'scan_limit_note',
            'scan_limit_note_' . $this->get_module(),
            __('Scan notes', 'arn-smart-cleanup-and-recovery'),
            'info',
            'low',
            100,
            array(
                /* translators: %d: number of items listed */
                'description' => sprintf(__('Only the first %d items of this kind are listed; the site has more. Clean these up and scan again to see the rest.', 'arn-smart-cleanup-and-recovery'), (int) $limit),
                'cleanup_mode' => 'read_only_intelligence',
                'cleanup_eligibility' => 'protected',
                'protection_status' => 'protected',
                'review_reason' => __('Scan notes are not cleanup data.', 'arn-smart-cleanup-and-recovery'),
                'deletable' => false,
            )
        );
    }

    protected function build_item($module, $item_type, $item_key, $title, $severity, $risk, $confidence, array $payload = array()) {
        return array(
            'module' => sanitize_key($module),
            'item_type' => sanitize_key($item_type),
            'item_key' => sanitize_text_field($item_key),
            'severity' => sanitize_key($severity),
            'risk' => sanitize_key($risk),
            'confidence' => absint($confidence),
            'payload' => array_merge(
                array(
                    'title' => sanitize_text_field($title),
                    'deletable' => false,
                ),
                $payload
            ),
        );
    }
}
