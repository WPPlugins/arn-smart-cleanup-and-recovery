<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Preview_Engine_WordPress {

    public function accept(array $item, array $context) {
        $module = sanitize_key($item['module'] ?? '');
        return in_array($module, array('revisions', 'autosaves', 'trash-posts', 'expired-transients', 'wordpress-cleanup', 'wordpress_core'), true);
    }

    public function enrich(array $item, array $context) {
        $item['phase13_engine'] = 'wordpress_core';
        $item['preview_explanation'] = __('WordPress core maintenance candidate. Cleanup depends on safety classification and preview approval.', 'arn-smart-cleanup-and-recovery');

        if (empty($item['bytes'])) {
            $item['bytes'] = $this->estimate_bytes($item);
        }

        return $item;
    }

    private function estimate_bytes(array $item) {
        $module = sanitize_key($item['module'] ?? '');

        if ($module === 'expired-transients') {
            return 2048;
        }

        if ($module === 'revisions' || $module === 'autosaves') {
            return 8192;
        }

        return 4096;
    }
}
