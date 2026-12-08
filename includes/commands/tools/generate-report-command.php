<?php
if (!defined('ABSPATH')) {
    exit;
}

/** Command Bus entry point for the Reports tab's report-generation buttons. */
class ARNSMTCLARC_Generate_Report_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $type = isset($input['report_type']) ? sanitize_key($input['report_type']) : 'scan_report_json';
        $report = ARNSMTCLARC_Report_Builder::build($type);

        if (is_wp_error($report)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $report->get_error_message() ), 422);
        }

        ARNSMTCLARC_History_Repository::add('report_exported', $report['report_id'] ?? '', $report);

        return array(
            'message' => __('Report generated.', 'arn-smart-cleanup-and-recovery'),
            'data' => array(
                'report' => $report,
                'reports' => ARNSMTCLARC_Report_Repository::latest(10),
            ),
        );
    }
}
