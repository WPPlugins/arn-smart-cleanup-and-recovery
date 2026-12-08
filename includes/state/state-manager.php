<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * This class is the ONE place pipeline state lives. Nothing else should call
 * get_option()/update_option() directly for pipeline state - go through here.
 */
class ARNSMTCLARC_State_Manager {

    const OPTION_KEY = 'arnsmtclarc_state';

    /**
     * Full default shape of the stored state. Every key that anything in the
     * plugin reads must exist here so we never depend on isset() fallbacks
     * scattered across call sites.
     */
    private static function defaults() {
        return array(
            // Was Setup Wizard ever completed? Distinct from "was it opened".
            'setup_completed'    => false,
            'setup_completed_at' => '',

            // Was the auto-detected environment profile explicitly confirmed
            // by the user? A profile can be generated many times (re-scans)
            // without being confirmed. Nothing downstream should treat an
            // unconfirmed profile as authoritative.
            'profile_confirmed'    => false,
            'profile_confirmed_at' => '',
            'confirmed_profile'    => array(),

            // Per-scope pipeline flow. Every canonical scope (including
            // scan) gets its own isolated record. No cross-scope leakage.
            'flows' => self::empty_flows(),

            // Current/last background queue job. Single-slot: this plugin
            // runs one Cleanup and Recovery operation at a time (see Queue_Lock_Manager),
            // so there is only ever one "current" job to track, not a
            // per-scope list.
            'queue' => self::empty_queue(),
        );
    }

    private static function empty_queue() {
        return array(
            'job_id'   => '',
            'job_type' => '',
            'status'   => 'idle',
            'profile'  => array(),
            'lock'     => array(),
            'error'    => '',
            'result'   => array(),
            'updated_at' => '',
        );
    }

    private static function empty_flows() {
        $flows = array();
        foreach (ARNSMTCLARC_Scope_Registry::all() as $scope) {
            $flows[$scope] = self::empty_flow();
        }
        return $flows;
    }

    private static function empty_flow() {
        return array(
            'scan_id'          => '',
            'scan_completed'   => false,
            'scan_completed_at'=> '',
            'preview_id'       => '',

            'verify_id'    => '',

            // Cleanup gate: Verify's risk-scoring output is what decides
            // whether Cleanup is even allowed to run for this scope, and why.
            // 'cleanup_gate_status' is one of 'not_ready'/'blocked'/'ready';
            // 'cleanup_gate_reasons' is a plain list of human-readable reasons
            // (e.g. "3 dangerous items require manual review") - both are
            // set by Verify, read by Cleanup to decide whether to allow the
            // run, and by the UI to explain why a Cleanup button is disabled
            // instead of just greying it out.
            'cleanup_gate_allowed' => false,
            'cleanup_gate_status'  => 'not_ready',
            'cleanup_gate_reasons' => array(),

            // Item counts from the last Verify run, by risk bucket -
            // read by the UI (Operation Flow, Center card) and by Cleanup
            // itself to decide what it's allowed to touch without a
            // separate re-read of the full verify payload.
            'safe_item_count'      => 0,
            'review_item_count'    => 0,
            'dangerous_item_count' => 0,

            'cleanup_id'       => '',
            'audit_id'         => '',
        );
    }

    public static function get_state() {
        $stored = get_option(self::OPTION_KEY, array());
        return self::merge_with_defaults(is_array($stored) ? $stored : array());
    }

    private static function merge_with_defaults(array $stored) {
        $state = self::defaults();
        $state = array_replace($state, array_intersect_key($stored, $state));

        $state['flows'] = self::empty_flows();
        if (!empty($stored['flows']) && is_array($stored['flows'])) {
            foreach ($stored['flows'] as $scope => $flow) {
                $scope = ARNSMTCLARC_Scope_Registry::normalize($scope);
                if (is_array($flow)) {
                    $state['flows'][$scope] = array_replace(self::empty_flow(), $flow);
                }
            }
        }

        $state['queue'] = array_replace(self::empty_queue(), is_array($stored['queue'] ?? null) ? $stored['queue'] : array());

        return $state;
    }

    private static function save(array $state) {
        update_option(self::OPTION_KEY, $state, false);
        return $state;
    }

    // ---- Setup Wizard completion --------------------------------------

    public static function is_setup_completed() {
        return !empty(self::get_state()['setup_completed']);
    }

    public static function mark_setup_completed() {
        $state = self::get_state();
        $state['setup_completed'] = true;
        $state['setup_completed_at'] = current_time('mysql');
        return self::save($state);
    }

    // ---- Profile confirmation ------------------------------------------

    public static function is_profile_confirmed() {
        return !empty(self::get_state()['profile_confirmed']);
    }

    public static function confirm_profile(array $profile) {
        $state = self::get_state();
        $state['profile_confirmed'] = true;
        $state['profile_confirmed_at'] = current_time('mysql');
        $state['confirmed_profile'] = $profile;
        return self::save($state);
    }

    public static function get_confirmed_profile() {
        return self::get_state()['confirmed_profile'];
    }

    // ---- Per-scope flow --------------------------------------------------

    public static function get_flow($scope) {
        $scope = ARNSMTCLARC_Scope_Registry::normalize($scope);
        return self::get_state()['flows'][$scope];
    }

    public static function mark_scan_completed($scope, $scan_id) {
        $scope = ARNSMTCLARC_Scope_Registry::normalize($scope);
        $state = self::get_state();
        $state['flows'][$scope] = array_replace(self::empty_flow(), array(
            'scan_id' => $scan_id,
            'scan_completed' => true,
            'scan_completed_at' => current_time('mysql'),
        ));
        // A scope-severity component of the Health Score composite just
        // changed - invalidate its short cache so the Hero's next render
        // reflects this scan immediately rather than up to 60s late. A
        // Deliberate reverse call into ARNSMTCLARC_Health_Score_Builder - safe,
        // the autoloader is not order-dependent and this call has no side
        // effect beyond deleting one transient.
        ARNSMTCLARC_Health_Score_Builder::invalidate_cache();
        return self::save($state);
    }

    public static function update_flow($scope, array $partial) {
        $scope = ARNSMTCLARC_Scope_Registry::normalize($scope);
        $state = self::get_state();
        $state['flows'][$scope] = array_replace($state['flows'][$scope], $partial);
        ARNSMTCLARC_Health_Score_Builder::invalidate_cache();
        return self::save($state);
    }

    public static function reset_flow($scope) {
        $scope = ARNSMTCLARC_Scope_Registry::normalize($scope);
        $state = self::get_state();
        $state['flows'][$scope] = self::empty_flow();
        return self::save($state);
    }

    // ---- Background queue job tracking ------------------------------------

    public static function mark_queue_running($job_id, $job_type, array $profile, array $lock) {
        $state = self::get_state();
        $state['queue'] = array(
            'job_id' => sanitize_text_field($job_id),
            'job_type' => sanitize_key($job_type),
            'status' => 'running',
            'profile' => $profile,
            'lock' => $lock,
            'error' => '',
            'result' => array(),
            'updated_at' => current_time('mysql'),
        );
        return self::save($state);
    }

    public static function mark_queue_completed($job_id, array $result = array()) {
        $state = self::get_state();
        if ($state['queue']['job_id'] === sanitize_text_field($job_id)) {
            $state['queue']['status'] = 'completed';
            $state['queue']['result'] = $result;
            $state['queue']['updated_at'] = current_time('mysql');
        }
        return self::save($state);
    }

    public static function mark_queue_failed($job_id, $message) {
        $state = self::get_state();
        if ($state['queue']['job_id'] === sanitize_text_field($job_id)) {
            $state['queue']['status'] = 'failed';
            $state['queue']['error'] = sanitize_text_field($message);
            $state['queue']['updated_at'] = current_time('mysql');
        }
        return self::save($state);
    }
}
