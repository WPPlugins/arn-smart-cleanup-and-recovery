<?php
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Notification_Webhook_Channel implements ARNSMTCLARC_Notification_Channel_Interface {
    public function get_key() { return 'webhook'; }
    public function is_enabled(array $settings) { return !empty($settings['notify_webhook_enabled']) && ARNSMTCLARC_Settings_Manager::secret('notify_webhook_url') !== ''; }
    public function send(array $notification, array $settings) {
        $url = esc_url_raw(ARNSMTCLARC_Settings_Manager::secret('notify_webhook_url'));
        if (!$url) { return array('channel' => $this->get_key(), 'success' => false, 'message' => 'Missing webhook URL.'); }
        // Admin-entered URL: the safe variant refuses localhost/private-network targets.
        $response = wp_safe_remote_post($url, array(
            'timeout' => 12,
            'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
            'body' => wp_json_encode(self::payload($notification)),
        ));
        return self::result($this->get_key(), $response);
    }
    public static function payload(array $notification) {
        return array(
            'product' => 'ARN Smart Cleanup and Recovery',
            'site' => home_url('/'),
            'event_type' => $notification['event_type'] ?? '',
            'severity' => $notification['severity'] ?? 'info',
            'title' => $notification['title'] ?? '',
            'message' => $notification['message'] ?? '',
            'payload' => $notification['payload'] ?? array(),
            'created_at' => current_time('mysql'),
        );
    }
    public static function result($channel, $response) {
        if (is_wp_error($response)) {
            return array('channel' => $channel, 'success' => false, 'message' => $response->get_error_message());
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        return array('channel' => $channel, 'success' => $code >= 200 && $code < 300, 'message' => 'HTTP ' . $code);
    }
}
