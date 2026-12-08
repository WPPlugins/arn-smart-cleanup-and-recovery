<?php
if (!defined('ABSPATH')) {
    exit;
}

/** Command Bus entry point for running the Hardening audit. */
class ARNSMTCLARC_Run_Hardening_Audit_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $audit = ARNSMTCLARC_Hardening_Auditor::audit();

        // Must stay wrapped under 'audit' - Hardening_Auditor::audit()'s own
        // 'summary' key collides with History_Repository's reserved
        // 'summary' key (a human-readable string it builds automatically),
        // which silently casts an array to the literal text "Array" when
        // rendered.
        ARNSMTCLARC_History_Repository::add('hardening_audit_completed', '', array('audit' => $audit));

        return array(
            'message' => __('Hardening audit completed.', 'arn-smart-cleanup-and-recovery'),
            'data' => array('hardening_audit' => $audit),
        );
    }
}
