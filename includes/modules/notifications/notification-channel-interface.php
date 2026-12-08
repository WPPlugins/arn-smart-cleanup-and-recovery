<?php
if (!defined('ABSPATH')) { exit; }

interface ARNSMTCLARC_Notification_Channel_Interface {
    public function get_key();
    public function is_enabled(array $settings);
    public function send(array $notification, array $settings);
}
