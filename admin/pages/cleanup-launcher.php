<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- page templates are included inside Admin_Router::render_callback(), so these variables are function-scoped, not globals
if (!defined('ABSPATH')) {
    exit;
}

require_once ARNSMTCLARC_PATH . 'admin/partials/operation-flow.php';

// The whole cleanup runs through the Operation Flow below (one scope: the ten
// WordPress cleanup scanners).
$scope_counts = array();
foreach (ARNSMTCLARC_Scope_Registry::all() as $scope) {
    $flow = ARNSMTCLARC_State_Manager::get_flow($scope);
    $scope_counts[$scope] = $flow['scan_id'] !== '' ? ARNSMTCLARC_Result_Repository::count_by_scan($flow['scan_id']) : 0;
}

arnsmtclarc_render_module_shell(array(
    'title'       => __('Cleanup Launcher', 'arn-smart-cleanup-and-recovery'),
    'description' => __('Clean revisions, transients, orphaned meta and other database clutter through one guarded flow: scan, review, preview, verify, clean and audit.', 'arn-smart-cleanup-and-recovery'),
    'icon'        => 'universal-cleanup',
    'scope'       => ARNSMTCLARC_Scope_Registry::ALL,
    'actions'     => array(),
    // This page already has its own Operation Flow (below) whose own Scan
    // step scans the correct scope - the hero's copy is hidden so there's
    // only one Run Scan entry point.
    'hide_hero_scan_button' => true,
    // Render order: Hero -> Cleanup Flow (before_center, lands directly under
    // Hero).
    'before_center' => static function () use ($scope_counts) {
        echo '<div id="arnsmtclarc-cleanup-flow">';
        arnsmtclarc_render_operation_flow(ARNSMTCLARC_Scope_Registry::ALL, $scope_counts[ARNSMTCLARC_Scope_Registry::ALL], __('Cleanup Flow', 'arn-smart-cleanup-and-recovery'));
        echo '</div>';
    },
));
