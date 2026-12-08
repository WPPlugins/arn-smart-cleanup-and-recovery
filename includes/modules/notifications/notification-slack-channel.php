<?php
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Notification_Slack_Channel implements ARNSMTCLARC_Notification_Channel_Interface {
    public function get_key() { return 'slack'; }
    public function is_enabled(array $settings) { return !empty($settings['notify_slack_enabled']) && ARNSMTCLARC_Settings_Manager::secret('notify_slack_webhook') !== ''; }
    public function send(array $notification, array $settings) {
        $url = esc_url_raw(ARNSMTCLARC_Settings_Manager::secret('notify_slack_webhook'));
        if (!$url) { return array('channel' => $this->get_key(), 'success' => false, 'message' => 'Missing Slack webhook.'); }
        $payload = array('text' => '*' . ($notification['title'] ?? 'ARN Smart Cleanup and Recovery') . "*\n" . ($notification['message'] ?? '') . "\nSite: " . home_url('/'));
        $response = wp_safe_remote_post($url, array('timeout' => 12, 'headers' => array('Content-Type' => 'application/json'), 'body' => wp_json_encode($payload)));
        return ARNSMTCLARC_Notification_Webhook_Channel::result($this->get_key(), $response);
    }
}
