<?php
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Notification_Email_Channel implements ARNSMTCLARC_Notification_Channel_Interface {
    public function get_key() { return 'email'; }
    public function is_enabled(array $settings) {
        return !empty($settings['notify_email_enabled']) || !empty($settings['notify_on_cleanup']);
    }
    public function send(array $notification, array $settings) {
        $to = !empty($settings['notify_email_to']) ? sanitize_email($settings['notify_email_to']) : get_option('admin_email');
        if (!$to || !is_email($to)) {
            return array('channel' => $this->get_key(), 'success' => false, 'message' => 'Invalid email recipient.');
        }
        $subject = $notification['title'] ?? '[ARN Smart Cleanup and Recovery] Notification';
        $body = self::format_body($notification);
        $sent = wp_mail($to, $subject, $body);
        return array('channel' => $this->get_key(), 'success' => (bool) $sent, 'message' => $sent ? 'Email sent.' : 'wp_mail returned false.');
    }
    private static function format_body(array $notification) {
        $lines = array(
            $notification['title'] ?? 'ARN Smart Cleanup and Recovery Notification',
            '',
            $notification['message'] ?? '',
            '',
            'Event: ' . ($notification['event_type'] ?? ''),
            'Severity: ' . ($notification['severity'] ?? 'info'),
            'Site: ' . home_url('/'),
            'Time: ' . current_time('mysql'),
        );
        return implode("\n", array_map('wp_strip_all_tags', $lines));
    }
}
