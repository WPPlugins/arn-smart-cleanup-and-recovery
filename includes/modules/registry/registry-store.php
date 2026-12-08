<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plain option-backed cache of the registry snapshot - deliberately NOT
 * routed through State_Manager. Unlike setup_completed/profile_confirmed/
 * per-scope flow (real pipeline decisions a user made), this snapshot is
 * a fully rebuildable derived artifact: Registry_Manager::build_snapshot()
 * can regenerate it at any time from the registered adapters and
 * ARNSMTCLARC_ARN_Registry, with no user decision baked in. Storing it as a
 * plain option (like a transient/cache would be) rather than pipeline
 * state is the correct call here, not an exception to the state-manager
 * rule.
 */
class ARNSMTCLARC_Registry_Store {

    const OPTION_KEY = 'arnsmtclarc_registry_snapshot';

    public static function get() {
        $snapshot = get_option(self::OPTION_KEY, array());
        return is_array($snapshot) ? $snapshot : array();
    }

    public static function save(array $snapshot) {
        $snapshot['updated_at'] = current_time('mysql');
        update_option(self::OPTION_KEY, $snapshot, false);
        return $snapshot;
    }

}
