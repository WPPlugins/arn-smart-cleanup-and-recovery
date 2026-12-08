<?php
if (!defined('ABSPATH')) { exit; }

interface ARNSMTCLARC_External_Backup_Provider_Interface {
    public function get_key();
    public function is_configured(array $settings);
    public function push(array $backup, array $settings);
}
