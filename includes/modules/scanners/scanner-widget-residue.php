<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Scanner_Widget_Residue extends ARNSMTCLARC_Base_Scanner {
    public function get_module() {
        return 'widget-residue';
    }

    public function scan($scope) {
        $items = array();
        $sidebars = get_option('sidebars_widgets', array());
        $inactive = isset($sidebars['wp_inactive_widgets']) && is_array($sidebars['wp_inactive_widgets']) ? $sidebars['wp_inactive_widgets'] : array();
        foreach (array_slice($inactive, 0, 200) as $widget_id) {
            $widget_id = sanitize_text_field((string) $widget_id);
            if ($widget_id === '') { continue; }
            $items[] = $this->build_item('widget-residue', 'inactive_widget', 'widget_' . md5($widget_id), __('Inactive widget', 'arn-smart-cleanup-and-recovery'), 'low', 'low', 82, array(
                'title' => sprintf(__('Inactive widget: %s', 'arn-smart-cleanup-and-recovery'), $widget_id),
                'description' => __('Widget is stored in the inactive widgets area. Review before cleanup because widgets may contain reusable content.', 'arn-smart-cleanup-and-recovery'),
                'option_name' => 'sidebars_widgets',
                'widget_id' => $widget_id,
                'cleanup_mode' => 'widget_residue_review',
                'deletable' => false,
            ));
        }
        return $items;
    }
}
