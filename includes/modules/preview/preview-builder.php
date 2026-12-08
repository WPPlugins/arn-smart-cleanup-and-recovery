<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The old build() took a $scope and then re-filtered the scan's stored
 * items down to that scope's module list via a private
 * filter_items_by_scope()/modules_for_scope() pair, PLUS its own private
 * normalize_scope()/scope_label() duplicating what ARNSMTCLARC_Scope_Registry
 * already does. That filtering step existed because the old Scan Runner
 * always ran every scanner globally regardless of scope (the plugin's
 * original root bug) - so by the time Preview ran, a single scan_id could
 * contain items from every module, and Preview had to sort out afterwards
 * which ones belonged to the requested scope.
 *
 * That bug is already fixed upstream: ARNSMTCLARC_Run_Scan_Command only
 * ever runs the modules ARNSMTCLARC_Module_Registry::for_scope($scope)
 * returns, so a scan_id for scope=X already contains only scope=X's items
 * (or every module's items, if scope=all was explicitly requested - itself
 * a valid scope, not "no scope"). Re-filtering by module list here would
 * just repeat a check the pipeline already guarantees, so it's dropped;
 * $scope is still normalized via Scope_Registry and carried through purely
 * for labeling/display, matching what the caller actually asked for.
 */
class ARNSMTCLARC_Preview_Builder {

    public function build($scan_id, $scope = ARNSMTCLARC_Scope_Registry::ALL) {
        $scan_id = sanitize_text_field($scan_id);
        $scope = ARNSMTCLARC_Scope_Registry::normalize($scope);
        $preview_id = 'prev_' . str_replace('-', '', wp_generate_uuid4());

        if ($scan_id === '') {
            ARNSMTCLARC_Logger::warning('preview_builder', 'Preview request failed before build because scan_id is empty.', array(
                'preview_id' => $preview_id,
                'fail_reason' => 'missing_scan_id',
            ));
            return new WP_Error('arnsmtclarc_missing_scan', __('Run Scan before requesting preview.', 'arn-smart-cleanup-and-recovery'));
        }

        $context = (new ARNSMTCLARC_Preview_Context_Loader())->load();

        if (is_wp_error($context)) {
            ARNSMTCLARC_Logger::error('preview_builder', 'Preview context could not be loaded.', array(
                'preview_id' => $preview_id,
                'scan_id' => $scan_id,
                'fail_reason' => $context->get_error_message(),
            ));
            return $context;
        }

        $rows = ARNSMTCLARC_Result_Repository::get_by_scan($scan_id, 1000);
        $items = ARNSMTCLARC_Result_Repository::normalize_items_for_display($rows);

        if (empty($items)) {
            ARNSMTCLARC_Logger::warning('preview_builder', 'Preview request failed because Result Store has no records for scan.', array(
                'preview_id' => $preview_id,
                'scan_id' => $scan_id,
                'fail_reason' => 'empty_result_store',
            ));
            return new WP_Error('arnsmtclarc_empty_preview', __('No Result Store records are available for preview.', 'arn-smart-cleanup-and-recovery'));
        }

        $engine_manager = new ARNSMTCLARC_Preview_Engine_Manager();
        $classifier = new ARNSMTCLARC_Safety_Classifier();
        $impact_calculator = new ARNSMTCLARC_Impact_Calculator();
        $registry_explainer = new ARNSMTCLARC_Registry_Preview_Explainer();

        $preview_items = array();
        $highest_risk = 'low';
        $lowest_confidence = 100;

        foreach ($items as $item) {
            $item = $engine_manager->enrich($item, $context);
            $item = $this->normalize_preview_item($item, count($preview_items) + 1);

            $classification = $classifier->classify($item, $context);

            $item['safety_classification'] = sanitize_key($classification['classification'] ?? 'needs_review');
            $item['safety_reason'] = sanitize_text_field($classification['reason'] ?? '');
            $item['can_cleanup_later'] = !empty($classification['can_cleanup']);
            $item['cleanup_eligibility'] = !empty($classification['can_cleanup']) && $item['safety_classification'] === 'safe' ? 'eligible' : ($item['safety_classification'] === 'dangerous' ? 'blocked' : 'review_required');
            $item['review_reason'] = $item['safety_reason'];
            $item = $registry_explainer->decorate($item);

            $classification['classification'] = $item['safety_classification'];
            $classification['can_cleanup'] = !empty($item['can_cleanup_later']);
            $impact = $impact_calculator->calculate_item($item, $classification, $context);
            $item['impact'] = $impact;

            $highest_risk = $this->max_risk($highest_risk, sanitize_key($item['risk'] ?? 'low'));
            $lowest_confidence = min($lowest_confidence, absint($item['confidence'] ?? 0));

            $preview_items[] = $item;
        }

        $impact_summary = $impact_calculator->summarize($preview_items, $context);
        $registry_preview_summary = $registry_explainer->summarize($preview_items);

        $summary = array(
            'status' => 'ready',
            'created_at' => current_time('mysql'),
            'preview_id' => $preview_id,
            'scan_id' => $scan_id,
            'engine' => 'preview_engine',
            'scope' => $scope,
            'scope_label' => ARNSMTCLARC_Scope_Registry::label($scope),
            'environment_loaded' => true,
            'environment_version' => sanitize_text_field($context['environment_version'] ?? 'unknown'),
            'item_count' => count($preview_items),
            'risk' => $highest_risk,
            'confidence' => $lowest_confidence,
            'modules' => $impact_summary['modules'],
            'impact_summary' => $impact_summary,
            'registry_preview_summary' => $registry_preview_summary,
            'policy_snapshot' => $context['policy_snapshot'],
            'runtime_profile' => $context['runtime_profile'],
            'safety_counts' => $impact_summary['totals'],
            'estimated_recovery_bytes' => (int) ($impact_summary['totals']['estimated_recovery_bytes'] ?? 0),
            'safe_recovery_bytes' => (int) ($impact_summary['totals']['safe_recovery_bytes'] ?? 0),
            'review_recovery_bytes' => (int) ($impact_summary['totals']['review_recovery_bytes'] ?? 0),
            'protected_bytes' => (int) ($impact_summary['totals']['protected_bytes'] ?? 0),
            'registry_matched_count' => (int) ($registry_preview_summary['matched'] ?? 0),
            'registry_protected_count' => (int) ($registry_preview_summary['protected'] ?? 0),
            'registry_review_count' => (int) ($registry_preview_summary['needs_review'] ?? 0),
            'estimated_speed_gain' => sanitize_text_field($impact_summary['estimated_speed_gain'] ?? '0%'),
            'impact' => sprintf(
                /* translators: 1: item count, 2: estimated recovery */
                __('Preview generated %1$d item-level candidates. Estimated recoverable data: %2$s. No cleanup was executed.', 'arn-smart-cleanup-and-recovery'),
                count($preview_items),
                size_format((int) ($impact_summary['totals']['estimated_recovery_bytes'] ?? 0))
            ),
            'deletes_now' => 0,
            'cleanup_allowed_now' => false,
            'preview_rule' => __('Preview only. Preview never deletes or mutates data.', 'arn-smart-cleanup-and-recovery'),
        );

        $stored = ARNSMTCLARC_Preview_Repository::insert($preview_id, $scan_id, $summary, $preview_items);

        if (is_wp_error($stored)) {
            ARNSMTCLARC_Logger::error('preview_builder', 'Preview build completed but storage failed.', array(
                'preview_id' => $preview_id,
                'scan_id' => $scan_id,
                'fail_reason' => $stored->get_error_message(),
            ));
            return $stored;
        }

        ARNSMTCLARC_Logger::info('preview_builder', 'Preview Ready package created and stored.', array(
            'preview_id' => $preview_id,
            'scan_id' => $scan_id,
            'items' => count($preview_items),
            'estimated_recovery_bytes' => (int) ($impact_summary['totals']['estimated_recovery_bytes'] ?? 0),
        ));

        return array(
            'preview_id' => $preview_id,
            'scan_id' => $scan_id,
            'status' => 'ready',
            'created_at' => $summary['created_at'],
            'item_count' => count($preview_items),
            'summary' => $summary,
            'items' => $preview_items,
            'scope' => $scope,
            'scope_label' => ARNSMTCLARC_Scope_Registry::label($scope),
            'context' => array(
                'environment_version' => $context['environment_version'],
                'active_layers' => $context['active_layers'],
                'runtime_profile' => $context['runtime_profile'],
                'policy_snapshot' => $context['policy_snapshot'],
            ),
        );
    }

    private function normalize_preview_item(array $item, $index) {
        $module = sanitize_key($item['module'] ?? ($item['module_key'] ?? 'wordpress'));
        $type = sanitize_key($item['type'] ?? ($item['item_type'] ?? 'result'));
        $raw_id = $item['item_id'] ?? ($item['id'] ?? ($item['post_id'] ?? ''));

        if ($raw_id === '') {
            $raw_id = $module . '_' . $type . '_' . absint($index);
        }

        $item['item_id'] = sanitize_text_field((string) $raw_id);
        $item['module'] = $module;
        $item['type'] = $type;
        $item['label'] = sanitize_text_field($item['label'] ?? ($item['title'] ?? __('Detected item', 'arn-smart-cleanup-and-recovery')));

        if (empty($item['title'])) {
            $item['title'] = $item['label'];
        }

        if (empty($item['owner'])) {
            $item['owner'] = sanitize_text_field($item['plugin_owner'] ?? ($item['source'] ?? 'wordpress'));
        }

        $item['protection_status'] = sanitize_key($item['protection_status'] ?? (!empty($item['protected']) ? 'protected' : 'unprotected'));
        $item['relation_status'] = sanitize_key($item['relation_status'] ?? 'unchecked');
        $item['cleanup_eligibility'] = sanitize_key($item['cleanup_eligibility'] ?? (!empty($item['deletable']) ? 'eligible' : 'review_required'));
        $item['review_reason'] = sanitize_text_field($item['review_reason'] ?? ($item['safety_reason'] ?? ($item['description'] ?? '')));

        return $item;
    }

    private function max_risk($current, $candidate) {
        $order = array(
            'info' => 0,
            'low' => 1,
            'medium' => 2,
            'high' => 3,
            'critical' => 4,
        );

        $current_score = isset($order[$current]) ? $order[$current] : 0;
        $candidate_score = isset($order[$candidate]) ? $order[$candidate] : 0;

        return $candidate_score > $current_score ? $candidate : $current;
    }
}
