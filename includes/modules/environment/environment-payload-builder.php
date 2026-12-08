<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Environment_Payload_Builder {
    public function build(array $sections) {
        return array(
            'schema_version' => '12.1',
            'generated_at' => current_time('mysql'),
            'mode' => 'detect_only',
            'wordpress' => isset($sections['wordpress']) ? $sections['wordpress'] : array(),
            'server' => isset($sections['server']) ? $sections['server'] : array(),
            'database' => isset($sections['database']) ? $sections['database'] : array(),
            'uploads' => isset($sections['uploads']) ? $sections['uploads'] : array(),
            'plugins' => isset($sections['plugins']) ? $sections['plugins'] : array(),
            'theme' => isset($sections['theme']) ? $sections['theme'] : array(),
            'woocommerce' => isset($sections['woocommerce']) ? $sections['woocommerce'] : array(),
        );
    }
}
