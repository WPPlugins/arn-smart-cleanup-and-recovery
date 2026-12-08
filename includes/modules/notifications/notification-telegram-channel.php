<?php
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Notification_Telegram_Channel implements ARNSMTCLARC_Notification_Channel_Interface {
    public function get_key() { return 'telegram'; }
    public function is_enabled(array $settings) { return !empty($settings['notify_telegram_enabled']) && ARNSMTCLARC_Settings_Manager::secret('notify_telegram_bot_token') !== '' && !empty($settings['notify_telegram_chat_id']); }
    public function send(array $notification, array $settings) {
        $token = sanitize_text_field(ARNSMTCLARC_Settings_Manager::secret('notify_telegram_bot_token'));
        $chat_id = sanitize_text_field($settings['notify_telegram_chat_id'] ?? '');
        if (!$token || !$chat_id) { return array('channel' => $this->get_key(), 'success' => false, 'message' => 'Missing Telegram credentials.'); }
        $url = 'https://api.telegram.org/bot' . rawurlencode($token) . '/sendMessage';
        $text = ($notification['title'] ?? 'ARN Smart Cleanup and Recovery') . "\n" . ($notification['message'] ?? '') . "\n" . home_url('/');
        $response = wp_safe_remote_post($url, array('timeout' => 12, 'body' => array('chat_id' => $chat_id, 'text' => $text)));
        return ARNSMTCLARC_Notification_Webhook_Channel::result($this->get_key(), $response);
    }
}
