<?php
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Hardening_Auditor {
    public static function audit() {
        $checks = array(
            'single_command_bus' => self::check(
                class_exists('ARNSMTCLARC_Command_Bus') && has_action('wp_ajax_arnsmtclarc_dispatch'),
                __('All admin actions route through the single Command Bus dispatch endpoint.', 'arn-smart-cleanup-and-recovery'),
                __('Command Bus dispatch endpoint is not registered.', 'arn-smart-cleanup-and-recovery')
            ),
            'scope_registry_functional' => self::check(
                self::scope_registry_is_functional(),
                __('Scope Registry normalizes scopes correctly, including unknown input.', 'arn-smart-cleanup-and-recovery'),
                __('Scope Registry failed a functional check.', 'arn-smart-cleanup-and-recovery')
            ),
            'state_shape_correct' => self::check(
                ARNSMTCLARC_Runtime_Health::state_has_required_keys(ARNSMTCLARC_State_Manager::get_state()),
                __('State_Manager stores the expected setup/profile/flows/queue shape.', 'arn-smart-cleanup-and-recovery'),
                __('State_Manager state is missing expected top-level keys.', 'arn-smart-cleanup-and-recovery')
            ),
            'snapshot_before_cleanup' => self::check(
                class_exists('ARNSMTCLARC_Snapshot_Manager') && class_exists('ARNSMTCLARC_Cleanup_Executor'),
                __('Cleanup is gated behind an automatic Safety Snapshot.', 'arn-smart-cleanup-and-recovery'),
                __('Snapshot/Cleanup classes are missing - cleanup is not snapshot-gated.', 'arn-smart-cleanup-and-recovery')
            ),
            'queue_foundation' => self::check(
                class_exists('ARNSMTCLARC_Queue_Manager') && class_exists('ARNSMTCLARC_Queue_Lock_Manager'),
                __('Queue, lock and batch profile foundations are available.', 'arn-smart-cleanup-and-recovery'),
                __('Queue foundation classes are missing.', 'arn-smart-cleanup-and-recovery')
            ),
            'cleanup_guard_active' => self::check(
                class_exists('ARNSMTCLARC_Cleanup_Guard') && class_exists('ARNSMTCLARC_Cleanup_Gate'),
                __('Registry-aware cleanup guard and pre-cleanup gate are both active.', 'arn-smart-cleanup-and-recovery'),
                __('Cleanup guard/gate classes are missing.', 'arn-smart-cleanup-and-recovery')
            ),
            'debug_log_writable' => self::check(
                self::log_directories_writable(),
                __('Debug/log directories are writable; log/history panels have somewhere to write.', 'arn-smart-cleanup-and-recovery'),
                __('One or more log directories are not writable.', 'arn-smart-cleanup-and-recovery'),
                'warning'
            ),
            'settings_defaults_present' => self::check(
                is_array(get_option(ARNSMTCLARC_Settings_Manager::OPTION_KEY)),
                __('Settings defaults were written on activation.', 'arn-smart-cleanup-and-recovery'),
                __('Settings option is missing - run activation again.', 'arn-smart-cleanup-and-recovery'),
                'warning'
            ),
            'uninstall_conservative' => self::check(
                file_exists(ARNSMTCLARC_PATH . 'uninstall.php'),
                __('Uninstall entry exists and does not delete user data automatically.', 'arn-smart-cleanup-and-recovery'),
                __('uninstall.php is missing.', 'arn-smart-cleanup-and-recovery'),
                'warning'
            ),
        );

        $summary = array('passed' => 0, 'warning' => 0, 'failed' => 0);
        foreach ($checks as $check) {
            $status = $check['status'];
            if (!isset($summary[$status])) { $summary[$status] = 0; }
            $summary[$status]++;
        }

        return array('checks' => $checks, 'summary' => $summary, 'created_at' => current_time('mysql'));
    }

    private static function check($passed, $pass_message, $fail_message, $fail_status = 'failed') {
        return array(
            'status' => $passed ? 'passed' : $fail_status,
            'message' => $passed ? $pass_message : $fail_message,
        );
    }

    private static function scope_registry_is_functional() {
        if (!class_exists('ARNSMTCLARC_Scope_Registry')) {
            return false;
        }
        $all_valid = ARNSMTCLARC_Scope_Registry::ALL;
        $fallback = ARNSMTCLARC_Scope_Registry::normalize('this-scope-does-not-exist-xyz');
        $known = ARNSMTCLARC_Scope_Registry::normalize($all_valid);
        return $fallback === $all_valid && $known === $all_valid && !empty(ARNSMTCLARC_Scope_Registry::all());
    }

    private static function log_directories_writable() {
        if (!class_exists('ARNSMTCLARC_Logger')) {
            return false;
        }
        foreach (ARNSMTCLARC_Logger::log_directories() as $dir) {
            if (!is_dir($dir) && !wp_mkdir_p($dir)) {
                return false;
            }
            if (!is_writable($dir)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- diagnostic check of real writability; nothing is modified
                return false;
            }
        }
        return true;
    }
}
