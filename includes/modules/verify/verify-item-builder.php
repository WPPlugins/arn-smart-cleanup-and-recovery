<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Verify_Item_Builder {

    public function build(array $preview_item, array $verify, array $dependency, array $registry, array $registry_impact) {
        $base_consequences = array_merge(
            ARNSMTCLARC_Verify_Consequence::from_dependency($dependency),
            ARNSMTCLARC_Verify_Consequence::from_registry_impact($registry_impact),
            isset($registry_impact['relation_map_v2']['consequences']) && is_array($registry_impact['relation_map_v2']['consequences']) ? $registry_impact['relation_map_v2']['consequences'] : array()
        );

        $consequence_engine = new ARNSMTCLARC_Consequence_Engine();
        $consequence_result = $consequence_engine->compose($preview_item, $verify, $dependency, $registry, $registry_impact, $base_consequences);
        $consequences = $consequence_result['consequences'];

        $item = $preview_item;
        $item['verify_risk'] = sanitize_key($verify['risk'] ?? 'needs_review');
        $item['verify_score'] = absint($verify['score'] ?? 40);
        $item['verify_reason'] = sanitize_text_field($verify['reason'] ?? '');
        $item['dependency_analysis'] = $dependency;
        $item['registry_validation'] = $registry;
        $item['registry_impact'] = $registry_impact;
        $item['impact_summary'] = $registry_impact['summary'] ?? '';
        $item['impact_effects'] = $registry_impact['effects'] ?? array();
        $item['protection_execution'] = $registry_impact['protection_execution'] ?? array();
        $item['arn_impact'] = $registry_impact['arn_impact'] ?? array();
        $item['affected_arn_systems'] = $registry_impact['affected_arn_systems'] ?? array();
        $item['arn_impact_messages'] = $registry_impact['arn_impact_messages'] ?? array();
        $item['arn_cleanup_policy'] = $registry_impact['arn_cleanup_policy'] ?? array();
        $item['relation_map_v2'] = $registry_impact['relation_map_v2'] ?? array();
        $item['verify_v2'] = ARNSMTCLARC_Verify_Result::item($preview_item, $verify, $dependency, $registry, $registry_impact, $consequences);
        $item['verify_v2']['consequence_engine'] = $consequence_result;
        $item['consequence_model'] = $item['verify_v2']['consequences'];
        $item['affected_systems'] = $consequence_result['affected_systems'];
        $item['review_reasons'] = $consequence_result['review_reasons'];
        $item['danger_reasons'] = $consequence_result['danger_reasons'];
        $item['why_needs_review'] = $consequence_result['why_needs_review'];
        $item['why_dangerous'] = $consequence_result['why_dangerous'];
        $item['consequence_summary'] = $consequence_result['message_summary'];
        $item['smart_auto_review'] = isset($verify['smart_auto_review']) && is_array($verify['smart_auto_review']) ? $verify['smart_auto_review'] : array();
        $item['auto_review_decision'] = sanitize_key($verify['auto_review_decision'] ?? $item['verify_risk']);
        $item['cleanup_recommendation'] = sanitize_key($verify['cleanup_recommendation'] ?? 'manual_review_required');
        $item['cleanup_allowed_by_verify'] = !empty($verify['cleanup_allowed']);
        $item['manual_approval_required'] = !empty($item['smart_auto_review']['manual_approval_required']);
        $item['auto_review_reasons'] = isset($item['smart_auto_review']['review_reasons']) && is_array($item['smart_auto_review']['review_reasons']) ? $item['smart_auto_review']['review_reasons'] : array();

        return $item;
    }
}
