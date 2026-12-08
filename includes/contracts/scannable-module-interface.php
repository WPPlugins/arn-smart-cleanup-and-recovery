<?php
if (!defined('ABSPATH')) {
    exit;
}

interface ARNSMTCLARC_Scannable_Module_Interface {

    /**
     * Which canonical scope this module belongs to. A module only runs when
     * the requested scope matches this (or when scope is 'all').
     */
    public function owning_scope();

    /**
     * Run the scan for this module. $scope is always already normalized by
     * ARNSMTCLARC_Scope_Registry - implementations never need to normalize
     * or guess it themselves.
     *
     * @return array Result items for this module (shape defined per-module,
     *               but must include a 'module' key identifying the source).
     */
    public function scan($scope);
}
