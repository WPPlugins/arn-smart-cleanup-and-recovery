<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The pre-cleanup gate that approves/blocks Cleanup and triggers the
 * automatic backup. Scope normalization uses
 * `ARNSMTCLARC_Scope_Registry::normalize()` (State_Manager has no
 * normalize_scope() method - see Verify_Repository). classify_item()'s
 * check for the base classification string is 'verify_required', matching
 * what Preview's Safety_Classifier emits.
 */
class ARNSMTCLARC_Verify_Runner {

    public function run($preview_id) {
        $preview_id = sanitize_text_field($preview_id);

        if ($preview_id === '') {
            return new WP_Error('arnsmtclarc_missing_preview', __('Review plan is required before Verify.', 'arn-smart-cleanup-and-recovery'));
        }

        $preview = ARNSMTCLARC_Preview_Repository::get($preview_id);

        if (empty($preview) || empty($preview['items'])) {
            return new WP_Error('arnsmtclarc_invalid_preview', __('Valid review plan data was not found. Build Review Plan again.', 'arn-smart-cleanup-and-recovery'));
        }

        $dependency_analyzer = new ARNSMTCLARC_Dependency_Analyzer();
        $registry_validator = new ARNSMTCLARC_Registry_Validator();
        $runtime_engine = new ARNSMTCLARC_Runtime_Risk_Engine();
        $impact_analyzer = new ARNSMTCLARC_Registry_Impact_Analyzer();
        $plan_builder = new ARNSMTCLARC_Cleanup_Plan_Builder();
        $item_builder = new ARNSMTCLARC_Verify_Item_Builder();
        $risk_scoring_engine = new ARNSMTCLARC_Real_Risk_Scoring_Engine();
        $smart_auto_review_engine = new ARNSMTCLARC_Smart_Auto_Review_Engine();
        $relation_map_engine = new ARNSMTCLARC_Relation_Map_Engine();

        $items = array();
        $counts = array(
            'safe' => 0,
            'needs_review' => 0,
            'dangerous' => 0,
            'protected' => 0,
        );

        $affected_relations = 0;
        $protected_relations = 0;
        $possible_broken_refs = 0;
        $registry_impact_count = 0;
        $affected_plugins = array();
        $impact_messages = array();
        $estimated_recovery_bytes = 0;
        $builder_protection_count = 0;
        $seo_protection_count = 0;
        $custom_field_protection_count = 0;
        $arn_impact_count = 0;
        $affected_arn_systems = array();
        $arn_impact_messages = array();
        $relation_map_count = 0;
        $relation_break_probability_total = 0;
        $relation_affected_systems = array();
        $relation_consequence_count = 0;
        $consequence_affected_systems = array();
        $manual_review_reason_count = 0;
        $danger_reason_count = 0;
        $auto_review_safe_count = 0;
        $auto_review_manual_count = 0;
        $auto_review_blocked_count = 0;
        $auto_cleanup_allowed_count = 0;
        $auto_review_signals = array();

        foreach ($preview['items'] as $item) {
            $dependency = $dependency_analyzer->analyze($item);
            $relation_map = $relation_map_engine->analyze($item, $dependency);
            $dependency = $relation_map_engine->merge_dependency($dependency, $relation_map);
            $registry = $registry_validator->validate($item);
            $registry_impact = $impact_analyzer->analyze($item, $registry, $dependency);
            $arn_cleanup_policy = (new ARNSMTCLARC_ARN_Cleanup_Policy())->evaluate($item, $registry);
            $registry_impact['arn_cleanup_policy'] = $arn_cleanup_policy;
            $registry_impact['relation_map_v2'] = $relation_map;
            $verify = $this->classify_item($item, $dependency, $registry, $registry_impact);
            $risk_result = $risk_scoring_engine->score($item, $dependency, $registry, $registry_impact, $verify);
            $verify = array_merge($verify, $risk_result);
            $auto_review = $smart_auto_review_engine->decide($item, $verify, $dependency, $registry, $registry_impact);
            $verify['smart_auto_review'] = $auto_review;
            $verify['risk'] = sanitize_key($auto_review['decision'] ?? $verify['risk']);
            $verify['auto_review_decision'] = sanitize_key($auto_review['decision'] ?? 'needs_review');
            $verify['cleanup_recommendation'] = sanitize_key($auto_review['recommendation'] ?? 'manual_review_required');
            $verify['cleanup_allowed'] = !empty($auto_review['cleanup_allowed']);
            $item = $item_builder->build($item, $verify, $dependency, $registry, $registry_impact);

            if (($auto_review['decision'] ?? '') === 'safe') { $auto_review_safe_count++; }
            if (($auto_review['decision'] ?? '') === 'needs_review') { $auto_review_manual_count++; }
            if (($auto_review['decision'] ?? '') === 'dangerous') { $auto_review_blocked_count++; }
            if (!empty($auto_review['cleanup_allowed'])) { $auto_cleanup_allowed_count++; }
            foreach ((array) ($auto_review['signals'] ?? array()) as $signal) {
                $signal = sanitize_key($signal);
                if ($signal !== '') { $auto_review_signals[$signal] = true; }
            }

            foreach ((array) ($item['affected_systems'] ?? array()) as $system) {
                $system = sanitize_text_field($system);
                if ($system !== '') {
                    $consequence_affected_systems[$system] = true;
                }
            }
            $manual_review_reason_count += count((array) ($item['review_reasons'] ?? array()));
            $danger_reason_count += count((array) ($item['danger_reasons'] ?? array()));

            if (!empty($relation_map['has_relation_map'])) {
                $relation_map_count++;
                $relation_break_probability_total += (int) ($relation_map['break_probability'] ?? 0);
                $relation_consequence_count += count((array) ($relation_map['consequences'] ?? array()));
                foreach ((array) ($relation_map['affected_systems'] ?? array()) as $system) {
                    $system = sanitize_text_field($system);
                    if ($system !== '') {
                        $relation_affected_systems[$system] = true;
                    }
                }
            }

            if (!empty($arn_cleanup_policy['matched'])) {
                foreach ((array) ($arn_cleanup_policy['systems'] ?? array()) as $system) {
                    $system = sanitize_key($system);
                    if ($system !== '') {
                        $affected_arn_systems[$system] = true;
                    }
                }
                foreach ((array) ($arn_cleanup_policy['messages'] ?? array()) as $message) {
                    $arn_impact_messages[sanitize_text_field($message)] = true;
                }
            }

            if (!empty($item['arn_impact']['has_arn_impact'])) {
                $arn_impact_count += (int) ($item['arn_impact']['impact_count'] ?? 0);

                foreach ((array) ($item['affected_arn_systems'] ?? array()) as $system) {
                    $system = sanitize_key($system);
                    if ($system !== '') {
                        $affected_arn_systems[$system] = true;
                    }
                }

                foreach ((array) ($item['arn_impact_messages'] ?? array()) as $message) {
                    $arn_impact_messages[sanitize_text_field($message)] = true;
                }
            }

            $protection_categories = isset($item['protection_execution']['categories']) && is_array($item['protection_execution']['categories']) ? $item['protection_execution']['categories'] : array();
            if (!empty($protection_categories['builder'])) { $builder_protection_count++; }
            if (!empty($protection_categories['seo'])) { $seo_protection_count++; }
            if (!empty($protection_categories['custom_fields'])) { $custom_field_protection_count++; }

            $counts[$verify['risk']] = isset($counts[$verify['risk']]) ? $counts[$verify['risk']] + 1 : 1;
            $affected_relations += (int) $dependency['dependency_count'];

            if (!empty($registry['registry_protected'])) {
                $protected_relations++;
            }

            if (!empty($registry_impact['effect_count'])) {
                $registry_impact_count += (int) $registry_impact['effect_count'];
            }

            if (!empty($registry_impact['labels']) && is_array($registry_impact['labels'])) {
                foreach ($registry_impact['labels'] as $label) {
                    $affected_plugins[sanitize_text_field($label)] = true;
                }
            }

            if (!empty($registry_impact['effects']) && is_array($registry_impact['effects'])) {
                foreach ($registry_impact['effects'] as $effect) {
                    $impact_messages[sanitize_text_field($effect)] = true;
                }
            }

            if ($verify['risk'] === 'dangerous') {
                $possible_broken_refs++;
            }

            if (in_array($verify['risk'], array('safe', 'needs_review'), true)) {
                $estimated_recovery_bytes += (int) ($item['impact']['estimated_recovery_bytes'] ?? 0);
            }

            $items[] = $item;
        }

        $runtime = $runtime_engine->evaluate($items);
        $risk_score = $this->calculate_risk_score($counts, count($items), $runtime);
        $safe_gate_count = max((int) $counts['safe'], (int) $auto_review_safe_count, (int) $auto_cleanup_allowed_count);
        $status = $safe_gate_count > 0 ? (($auto_review_manual_count > 0 || $auto_review_blocked_count > 0 || $counts['dangerous'] > 0) ? 'review_required' : 'ready') : ($counts['dangerous'] > 0 ? 'blocked' : ($auto_review_manual_count > 0 ? 'review_required' : 'blocked'));
        $verify_id = 'verify_' . gmdate('Ymd_His') . '_' . wp_generate_password(6, false, false);

        $summary = array(
            'verify_id' => $verify_id,
            'preview_id' => $preview_id,
            'scan_id' => sanitize_text_field($preview['scan_id'] ?? ''),
            'scope' => ARNSMTCLARC_Scope_Registry::normalize($preview['summary']['scope'] ?? ARNSMTCLARC_Scope_Registry::ALL),
            'engine' => 'verify_cleanup_gate',
            'status' => $status,
            'item_count' => count($items),
            'safe_count' => (int) $counts['safe'],
            'needs_review_count' => (int) $counts['needs_review'],
            'dangerous_count' => (int) $counts['dangerous'],
            'protected_count' => (int) $counts['protected'],
            'affected_relations' => $affected_relations,
            'protected_relations' => $protected_relations,
            'possible_broken_refs' => $possible_broken_refs,
            'registry_impact_count' => $registry_impact_count,
            'builder_protection_count' => $builder_protection_count,
            'seo_protection_count' => $seo_protection_count,
            'custom_field_protection_count' => $custom_field_protection_count,
            'arn_impact_count' => $arn_impact_count,
            'affected_arn_systems' => array_values(array_keys($affected_arn_systems)),
            'arn_impact_messages' => array_values(array_slice(array_keys($arn_impact_messages), 0, 8)),
            'relation_map_count' => (int) $relation_map_count,
            'relation_consequence_count' => (int) $relation_consequence_count,
            'relation_avg_break_probability' => $relation_map_count > 0 ? (int) round($relation_break_probability_total / max(1, $relation_map_count)) : 0,
            'relation_affected_systems' => array_values(array_keys($relation_affected_systems)),
            'consequence_affected_systems' => array_values(array_keys($consequence_affected_systems)),
            'manual_review_reason_count' => (int) $manual_review_reason_count,
            'danger_reason_count' => (int) $danger_reason_count,
            'auto_review_safe_count' => (int) $auto_review_safe_count,
            'auto_review_manual_count' => (int) $auto_review_manual_count,
            'auto_review_blocked_count' => (int) $auto_review_blocked_count,
            'auto_cleanup_allowed_count' => (int) $auto_cleanup_allowed_count,
            'auto_review_signals' => array_values(array_keys($auto_review_signals)),
            'affected_plugins' => array_values(array_keys($affected_plugins)),
            'impact_messages' => array_values(array_slice(array_keys($impact_messages), 0, 8)),
            'estimated_recovery_bytes' => $estimated_recovery_bytes,
            'risk_score' => $risk_score,
            'runtime' => $runtime,
            'cleanup_allowed' => $safe_gate_count > 0,
            'manual_approval_required' => $auto_review_manual_count > 0,
            'cleanup_gate' => array(
                'safe_items_allowed' => (int) $safe_gate_count,
                'manual_review_items_blocked' => (int) $auto_review_manual_count,
                'dangerous_items_blocked' => (int) $auto_review_blocked_count,
                'requires_verify' => true,
                'requires_safe_decision' => true,
                'safe_subset_mode' => true,
            ),
            'message' => $status === 'ready'
                ? __('Verify completed. Cleanup gate is ready for safe items.', 'arn-smart-cleanup-and-recovery')
                : ($status === 'review_required'
                    ? __('Verify completed. Safe items can run now. Review and dangerous items remain blocked.', 'arn-smart-cleanup-and-recovery')
                    : __('Verify did not approve any safe cleanup item.', 'arn-smart-cleanup-and-recovery')),
        );

        $summary = ARNSMTCLARC_Verify_Result::summary($summary, $items);
        $summary['ui'] = (new ARNSMTCLARC_Verify_UI_Presenter())->build($summary, $items);

        $gate_decision = (new ARNSMTCLARC_Cleanup_Gate())->evaluate_summary($summary);
        $summary['cleanup_gate']['decision'] = $gate_decision;
        $summary['cleanup_gate_status'] = sanitize_key($gate_decision['status'] ?? 'blocked');
        $summary['cleanup_gate_allowed'] = !empty($gate_decision['allowed']);
        $summary['cleanup_gate_reasons'] = isset($gate_decision['reasons']) ? $gate_decision['reasons'] : array();

        $summary['plans'] = $plan_builder->build($items, $summary);

        ARNSMTCLARC_Verify_Repository::insert($verify_id, $preview_id, $summary['scan_id'], $summary, $items);
        ARNSMTCLARC_Logger::info('verify_runner', 'Verify and Cleanup Gate completed.', array(
            'verify_id' => $verify_id,
            'status' => $status,
            'safe_count' => $counts['safe'],
            'dangerous_count' => $counts['dangerous'],
        ));

        return array(
            'verify_id' => $verify_id,
            'summary' => $summary,
            'items' => $items,
        );
    }

    private function classify_item(array $item, array $dependency, array $registry, array $registry_impact = array()) {
        $base = sanitize_key($item['safety_classification'] ?? 'needs_review');
        $risk = 'needs_review';
        $score = 40;
        $reason = __('Verify requires manual review.', 'arn-smart-cleanup-and-recovery');

        $arn_policy = isset($registry_impact['arn_cleanup_policy']) && is_array($registry_impact['arn_cleanup_policy']) ? $registry_impact['arn_cleanup_policy'] : array();

        if (!empty($arn_policy['matched'])) {
            if (($arn_policy['status'] ?? '') === 'protected') {
                return array(
                    'risk' => 'protected',
                    'score' => 100,
                    'reason' => sanitize_text_field($arn_policy['reason'] ?? __('ARN cleanup policy protected this item.', 'arn-smart-cleanup-and-recovery')),
                );
            }

            if (!empty($arn_policy['allowed'])) {
                return array(
                    'risk' => 'safe',
                    'score' => 6,
                    'reason' => sanitize_text_field($arn_policy['reason'] ?? __('ARN cleanup policy marks this runtime cache as safe.', 'arn-smart-cleanup-and-recovery')),
                );
            }

            return array(
                'risk' => 'needs_review',
                'score' => 74,
                'reason' => sanitize_text_field($arn_policy['reason'] ?? __('ARN cleanup policy requires manual review.', 'arn-smart-cleanup-and-recovery')),
            );
        }

        $relation_map = isset($registry_impact['relation_map_v2']) && is_array($registry_impact['relation_map_v2']) ? $registry_impact['relation_map_v2'] : array();
        if (!empty($relation_map['has_blocking_relation'])) {
            return array(
                'risk' => 'needs_review',
                'score' => max(76, absint($relation_map['break_probability'] ?? 76)),
                'reason' => sanitize_text_field($relation_map['summary'] ?? __('Relation Map Engine found blocking dependency signals.', 'arn-smart-cleanup-and-recovery')),
            );
        }

        if (!empty($relation_map['requires_review'])) {
            return array(
                'risk' => 'needs_review',
                'score' => max(62, absint($relation_map['break_probability'] ?? 62)),
                'reason' => sanitize_text_field($relation_map['summary'] ?? __('Relation Map Engine requires manual review.', 'arn-smart-cleanup-and-recovery')),
            );
        }

        if (!empty($registry['registry_protected']) || $base === 'protected') {
            return array(
                'risk' => 'protected',
                'score' => 100,
                'reason' => $registry['registry_reason'] ?: __('Protected by preview safety rules.', 'arn-smart-cleanup-and-recovery'),
            );
        }

        if ((int) ($registry_impact['effect_count'] ?? 0) > 2 && !empty($registry['registry_matches'])) {
            return array(
                'risk' => 'dangerous',
                'score' => 88,
                'reason' => __('Multiple registry-managed impacts detected. Cleanup may affect connected plugin systems.', 'arn-smart-cleanup-and-recovery'),
            );
        }

        if ((int) $dependency['dependency_count'] > 2) {
            return array(
                'risk' => 'dangerous',
                'score' => 90,
                'reason' => __('Multiple dependencies detected. Cleanup may break relations.', 'arn-smart-cleanup-and-recovery'),
            );
        }

        if (!empty($registry_impact['arn_impact']['has_arn_impact'])) {
            return array(
                'risk' => !empty($registry['registry_protected']) ? 'protected' : 'needs_review',
                'score' => !empty($registry['registry_protected']) ? 100 : 72,
                'reason' => $registry_impact['arn_impact']['summary'] ?? __('ARN ecosystem impact detected. Cleanup requires review.', 'arn-smart-cleanup-and-recovery'),
            );
        }

        if (!empty($registry_impact['protection_execution']['has_protection_signal'])) {
            return array(
                'risk' => 'needs_review',
                'score' => 68,
                'reason' => $registry_impact['protection_execution']['summary'] ?? __('SEO, builder or custom field protection signal detected.', 'arn-smart-cleanup-and-recovery'),
            );
        }

        if ((int) ($registry_impact['effect_count'] ?? 0) > 0) {
            return array(
                'risk' => 'needs_review',
                'score' => 60,
                'reason' => $registry_impact['summary'] ?? __('Registry-aware impact detected.', 'arn-smart-cleanup-and-recovery'),
            );
        }

        if ((int) $dependency['dependency_count'] > 0 || $base === 'needs_review' || $base === 'verify_required') {
            return array(
                'risk' => 'needs_review',
                'score' => 55,
                'reason' => __('Dependencies or review requirement detected.', 'arn-smart-cleanup-and-recovery'),
            );
        }

        if ($base === 'safe_to_clean' || !empty($item['can_cleanup_later'])) {
            $risk = 'safe';
            $score = 8;
            $reason = __('No blocking dependency detected. Verify marks this item safe.', 'arn-smart-cleanup-and-recovery');
        }

        return array(
            'risk' => $risk,
            'score' => $score,
            'reason' => $reason,
        );
    }

    private function calculate_risk_score(array $counts, $total, array $runtime) {
        $total = max(1, (int) $total);
        $score = 0;
        $score += ((int) $counts['dangerous']) * 12;
        $score += ((int) $counts['needs_review']) * 4;
        $score += ((int) $counts['protected']) * 2;

        if (($runtime['risk'] ?? 'low') === 'medium') {
            $score += 10;
        }

        if (($runtime['risk'] ?? 'low') === 'high') {
            $score += 25;
        }

        return min(100, (int) round($score / $total * 4));
    }
}
