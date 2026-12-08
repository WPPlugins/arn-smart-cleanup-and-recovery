<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Here, there is exactly ONE wp_ajax_arnsmtclarc_dispatch endpoint. Every
 * command is its own small class registered under a name. Nonce check,
 * capability check, and error response shape happen once, here, for every
 * command. A new command = one new file. plugin.php is never touched again.
 */
class ARNSMTCLARC_Command_Bus {

    /** @var array<string,string> command name => fully-qualified class name */
    private $commands = array();

    public function register($name, $class) {
        $this->commands[$name] = $class;
    }

    public function register_hooks() {
        add_action('wp_ajax_arnsmtclarc_dispatch', array($this, 'dispatch'));
    }

    public function dispatch() {
        check_ajax_referer('arnsmtclarc_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'arn-smart-cleanup-and-recovery')), 403);
        }

        $name = isset($_POST['command']) ? sanitize_key(wp_unslash($_POST['command'])) : '';

        if ($name === '' || !isset($this->commands[$name])) {
            wp_send_json_error(array('message' => __('Unknown command.', 'arn-smart-cleanup-and-recovery')), 404);
        }

        $class = $this->commands[$name];
        /** @var ARNSMTCLARC_Command_Interface $command */
        $command = new $class();

        $input = wp_unslash($_POST);
        unset($input['action'], $input['nonce'], $input['command']);

        // A list or nested value is accepted only in the fields a command
        // declares in its ARRAY_FIELDS constant (the setup checkbox group, the
        // detected profile). Anywhere else it is a malformed request: it is
        // refused with 400 before the command runs, so it can never be read as
        // an empty, default or "Array" value and change data.
        $array_fields = defined($class . '::ARRAY_FIELDS') ? (array) constant($class . '::ARRAY_FIELDS') : array();
        foreach ($input as $key => $value) {
            if (is_array($value) && !in_array($key, $array_fields, true)) {
                wp_send_json_error(array('message' => __('The request has a malformed field, so nothing was changed.', 'arn-smart-cleanup-and-recovery')), 400);
                return;
            }
        }

        try {
            $result = $command->handle($input);
        } catch (ARNSMTCLARC_Command_Exception $e) {
            // Command messages are escaped where they are thrown (esc_html__/esc_html),
            // because exception text counts as output for WordPress coding standards.
            // The JSON reply is consumed by admin.js as plain text (alert/console/.text()),
            // never as HTML, so it is decoded back here to keep apostrophes and quotes readable.
            wp_send_json_error(array('message' => wp_specialchars_decode($e->getMessage(), ENT_QUOTES)), $e->status());
            return;
        } catch (\Throwable $e) {
            /**
             * Last-resort safety net: any throwable that isn't already a
             * clean Command_Exception (e.g. a scanner hitting a TypeError
             * against messy real-site data) is logged and turned into a
             * real JSON error response, instead of an uncaught fatal that
             * leaves the AJAX request dead, the button stuck, and any
             * Queue lock the command held never released.
             *
             * Deliberately scoped to ONLY $command->handle() - not the
             * wp_send_json_success() call below. In real WordPress that
             * call terminates via wp_die()/exit and never throws, but the
             * test suite's stub simulates that by throwing a sentinel
             * exception the test harness catches one level up - wrapping
             * it in this same try would swallow that signal instead of
             * letting it propagate.
             */
            ARNSMTCLARC_Logger::error('command_bus', 'Unhandled error while dispatching a command.', array(
                'command' => $name,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ));
            // Settings > Notification "Failed scan/cleanup": a scan or cleanup that broke off.
            $failure_events = array(
                'run_scan' => 'scan_failed',
                'start_scan_batch' => 'scan_failed',
                'process_scan_batch' => 'scan_failed',
                'run_cleanup' => 'cleanup_failed',
            );
            if (isset($failure_events[$name])) {
                ARNSMTCLARC_Notification_Hub::dispatch($failure_events[$name], array(
                    'severity' => 'high',
                    'message' => sprintf(
                        /* translators: %s: error message */
                        __('A scan or cleanup stopped with an unexpected error: %s', 'arn-smart-cleanup-and-recovery'),
                        $e->getMessage()
                    ),
                ));
            }
            wp_send_json_error(array('message' => sprintf(
                /* translators: %s: error message */
                __('Unexpected error: %s', 'arn-smart-cleanup-and-recovery'),
                $e->getMessage()
            )), 500);
            return;
        }

        /**
         * Every command returns {message, data}. wp_send_json_success()
         * wraps its argument in its OWN {success, data} envelope - passing
         * $result straight to it would double-nest the real payload at
         * response.data.data.*, while admin.js reads response.data.profile /
         * response.data.items directly. Flatten here once, for every
         * command, instead of patching each command/admin.js handler.
         */
        $payload = isset($result['data']) && is_array($result['data']) ? $result['data'] : array();
        $payload['message'] = isset($result['message']) ? $result['message'] : '';
        wp_send_json_success($payload);
    }
}
