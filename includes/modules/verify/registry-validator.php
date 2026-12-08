<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Validator {

    public function validate(array $item, array $context = array()) {
        $explain = ARNSMTCLARC_Registry_Lookup::explain_item($item);

        if (!empty($explain['matched'])) {
            $protected = $explain['risk'] === 'protected';
            $first = !empty($explain['matches'][0]) ? $explain['matches'][0] : array();

            return array(
                'registry_protected' => $protected,
                'registry_reason' => $first['message'] ?? __('Registry rule matched.', 'arn-smart-cleanup-and-recovery'),
                'registry_risk' => $explain['risk'],
                'registry_matches' => $explain['matches'],
            );
        }

        $type = sanitize_key($item['item_type'] ?? '');
        $title = strtolower((string) ($item['title'] ?? ''));
        $protected = false;
        $reason = '';

        $protected_types = array(
            'order',
            'customer',
            'payment',
            'subscription',
            'refund',
        );

        foreach ($protected_types as $protected_type) {
            if (strpos($type, $protected_type) !== false || strpos($title, $protected_type) !== false) {
                $protected = true;
                $reason = sprintf(__('Registry protected %s data.', 'arn-smart-cleanup-and-recovery'), $protected_type);
                break;
            }
        }

        if (!$protected && strpos($type, 'seo') !== false) {
            $protected = true;
            $reason = __('SEO metadata is protected by default.', 'arn-smart-cleanup-and-recovery');
        }

        if (!$protected && strpos($type, 'builder') !== false) {
            $protected = true;
            $reason = __('Builder metadata is protected by default.', 'arn-smart-cleanup-and-recovery');
        }

        if (!$protected && strpos((string) ($item['path'] ?? ''), '/uploads/arn-nextgen/') !== false) {
            $protected = true;
            $reason = __('ARN next-gen media path is protected.', 'arn-smart-cleanup-and-recovery');
        }

        return array(
            'registry_protected' => $protected,
            'registry_reason' => $reason,
            'registry_risk' => $protected ? 'protected' : 'unknown',
            'registry_matches' => array(),
        );
    }
}
