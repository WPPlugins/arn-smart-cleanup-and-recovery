<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Run_Scan_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $scope = ARNSMTCLARC_Scope_Registry::normalize($input['scope'] ?? ARNSMTCLARC_Scope_Registry::ALL);

        $modules = ARNSMTCLARC_Module_Registry::for_scope($scope);

        if (empty($modules)) {
            throw new ARNSMTCLARC_Command_Exception(
                sprintf(
                    /* translators: %s: scope label */
                    esc_html__('No scan modules are registered for "%s" yet.', 'arn-smart-cleanup-and-recovery'),
                    esc_html( ARNSMTCLARC_Scope_Registry::label($scope) )
                ),
                404
            );
        }

        $result = (new ARNSMTCLARC_Queue_Manager())->run_sync(
            'scan',
            array('reference_id' => $scope),
            function ($job_id, $profile) use ($scope, $modules) {
                $items = array();
                foreach ($modules as $module) {
                    $items = array_merge($items, $module->scan($scope));
                }

                $scan_id = 'scan_' . $scope . '_' . uniqid('', true);

                // Persist every item to Result_Repository so Preview (next
                // layer) has something real to read back via
                // get_by_scan()/get_by_scan_and_module() - this is the
                // same scan_id that flow record below points at, so the
                // two stay in lockstep.
                //
                // Every scanner already returns the exact flat shape
                // Result_Repository::insert() expects at the top level
                // (module/item_type/item_key/severity/risk/confidence/payload)
                // - pass $item through as-is. Re-wrapping it in a
                // {module, payload} envelope makes insert() silently fall
                // back to defaults (item_type=result, severity=info,
                // risk=low, confidence=100) since it reads those fields
                // from the outer level, breaking every severity-based
                // signal downstream (see smoke-test.php TEST 31).
                foreach ($items as $item) {
                    ARNSMTCLARC_Result_Repository::insert($scan_id, $item);
                }

                ARNSMTCLARC_State_Manager::mark_scan_completed($scope, $scan_id);

                return array(
                    'message' => sprintf(
                        /* translators: %s: scope label */
                        __('Scan completed for %s.', 'arn-smart-cleanup-and-recovery'),
                        ARNSMTCLARC_Scope_Registry::label($scope)
                    ),
                    'data' => array(
                        'scope'   => $scope,
                        'scan_id' => $scan_id,
                        'items'   => $items,
                        'stored'  => ARNSMTCLARC_Result_Repository::count_by_scan($scan_id),
                        'flow'    => ARNSMTCLARC_State_Manager::get_flow($scope),
                    ),
                    'processed_count' => count($items),
                );
            },
            'scan'
        );

        if (is_wp_error($result)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $result->get_error_message() ), 500);
        }

        return $result;
    }
}
