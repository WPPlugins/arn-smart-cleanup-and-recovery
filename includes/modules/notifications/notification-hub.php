<?php
if (!defined('ABSPATH')) { exit; }

/**
 * ARNSMTCLARC_Event_Severity_Engine and ARNSMTCLARC_Logger are hard
 * dependencies here - no class_exists() guard.
 *
 * `ARNSMTCLARC_Settings_Manager::get_settings()` is called UNGUARDED and must
 * stay that way - Settings is a real hard prerequisite for this class, not
 * an optional one. Do not add a class_exists() guard here.
 */
class ARNSMTCLARC_Notification_Hub {
    public static function dispatch($event, array $payload = array()) {
        $event = sanitize_key($event);
        $severity = ARNSMTCLARC_Event_Severity_Engine::normalize(($payload['severity'] ?? ''), $event);
        $settings = ARNSMTCLARC_Settings_Manager::get_settings();

        if (!self::event_enabled($event, $severity, $settings)) {
            return array('sent' => false, 'status' => 'skipped', 'event' => $event, 'reason' => 'event_disabled');
        }

        $force = !empty($payload['force_delivery']) || ARNSMTCLARC_Event_Severity_Engine::bypass_rate_limit($severity);
        if (!$force && !self::can_send($event)) {
            $id = ARNSMTCLARC_Notification_Repository::store($event, $severity, self::title($event, $severity), sanitize_textarea_field($payload['message'] ?? ''), $payload, 'rate_limited');
            return array('sent' => false, 'status' => 'rate_limited', 'event' => $event, 'notification_id' => $id);
        }

        $notification = array(
            'event_type' => $event,
            'severity' => $severity,
            'title' => self::title($event, $severity),
            'message' => sanitize_textarea_field($payload['message'] ?? self::title($event, $severity)),
            'payload' => $payload,
        );

        $id = ARNSMTCLARC_Notification_Repository::store($event, $severity, $notification['title'], $notification['message'], $payload, 'queued');
        $delivery_report = self::deliver($notification, $settings);
        $status = self::resolve_status($delivery_report);
        ARNSMTCLARC_Notification_Repository::update_status($id, $status, $delivery_report);

        if (!$force) {
            set_transient('arnsmtclarc_notify_' . md5($event . home_url()), 1, max(5 * MINUTE_IN_SECONDS, absint($settings['notify_rate_limit_minutes'] ?? 60) * MINUTE_IN_SECONDS));
        }

        ARNSMTCLARC_Logger::info('notification_delivery', 'Notification dispatch processed.', array(
            'event' => $event,
            'severity' => $severity,
            'status' => $status,
            'notification_id' => $id,
        ));

        return array('sent' => $status === 'sent', 'status' => $status, 'event' => $event, 'notification_id' => $id, 'delivery_report' => $delivery_report);
    }

    public static function test($channel = 'all') {
        return self::dispatch('test_notification', array(
            'severity' => 'info',
            'message' => __('This is a test notification from ARN Smart Cleanup and Recovery.', 'arn-smart-cleanup-and-recovery'),
            'force_delivery' => true,
            'test_channel' => sanitize_key($channel),
        ));
    }

    private static function deliver(array $notification, array $settings) {
        $requested_channel = sanitize_key($notification['payload']['test_channel'] ?? 'all');
        $report = array();

        foreach (self::channels() as $channel) {
            if ($requested_channel !== 'all' && $requested_channel !== $channel->get_key()) {
                continue;
            }
            if (!$channel->is_enabled($settings)) {
                $report[] = array('channel' => $channel->get_key(), 'success' => false, 'skipped' => true, 'message' => 'Channel disabled or missing credentials.');
                continue;
            }
            $report[] = $channel->send($notification, $settings);
        }

        return $report;
    }

    private static function channels() {
        return array(
            new ARNSMTCLARC_Notification_Email_Channel(),
            new ARNSMTCLARC_Notification_Webhook_Channel(),
            new ARNSMTCLARC_Notification_Slack_Channel(),
            new ARNSMTCLARC_Notification_Discord_Channel(),
            new ARNSMTCLARC_Notification_Telegram_Channel(),
        );
    }

    private static function resolve_status(array $delivery_report) {
        $attempted = 0;
        $sent = 0;
        foreach ($delivery_report as $row) {
            if (!empty($row['skipped'])) { continue; }
            $attempted++;
            if (!empty($row['success'])) { $sent++; }
        }
        if ($sent > 0) { return 'sent'; }
        if ($attempted > 0) { return 'failed'; }
        return 'stored';
    }

    private static function event_enabled($event, $severity, array $settings) {
        if (in_array($severity, array('critical', 'emergency'), true)) { return true; }
        if ($event === 'test_notification') { return true; }
        $event_map = array(
            'scan_failed' => 'notify_event_failed_scan',
            'cleanup_failed' => 'notify_event_failed_scan',
            'cleanup_completed' => 'notify_event_cleanup_completed',
            'backup_failed' => 'notify_event_backup_restore',
            'backup_completed' => 'notify_event_backup_restore',
            'restore_failed' => 'notify_event_backup_restore',
            'restore_completed' => 'notify_event_backup_restore',
            'auto_mode_completed' => 'notify_event_auto_mode',
            'auto_mode_blocked' => 'notify_event_auto_mode',
        );
        $key = $event_map[$event] ?? '';
        return !$key || !empty($settings[$key]);
    }

    private static function can_send($event) {
        return !get_transient('arnsmtclarc_notify_' . md5($event . home_url()));
    }

    private static function title($event, $severity) {
        return '[ARN Smart Cleanup and Recovery] ' . ucwords(str_replace('_', ' ', sanitize_key($event))) . ' (' . sanitize_key($severity) . ')';
    }
}
