<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Reads the confirmed profile through State_Manager, never raw get_option()
 * (pipeline state has one source of truth). An UNCONFIRMED profile is
 * deliberately not consulted - a provisional profile must never be treated
 * as authoritative, so batch sizing stays at the safe default until
 * Setup Wizard's confirm_profile has actually run.
 *
 * Settings > General "Batch size": Automatic (0, the default) keeps the
 * profile's batch size; a value (10-250) replaces it. The profile's time
 * limit, memory guard and resume always stay.
 */
class ARNSMTCLARC_Batch_Profile_Manager {
    /** The profile in use, with the Batch size setting applied. */
    public static function current() {
        $profile = self::automatic();
        $batch_size = absint(ARNSMTCLARC_Settings_Manager::get_settings()['batch_size'] ?? 0);

        $profile['automatic'] = $batch_size === 0;
        if ($batch_size > 0) {
            $profile['batch_size'] = max(10, min(250, $batch_size));
        }

        return $profile;
    }

    /** The profile the confirmed environment selects, before the Batch size setting. */
    public static function automatic() {
        $profile = 'standard_vps';

        if (!ARNSMTCLARC_State_Manager::is_profile_confirmed()) {
            return self::settings($profile);
        }

        $environment = ARNSMTCLARC_State_Manager::get_confirmed_profile();
        $environment = is_array($environment) ? $environment : array();

        // The confirmed profile is the environment blueprint: its batch_profile is
        // Batch_Profile_Builder's key (runtime['batch_profile'] is that builder's whole row).
        $batch_profile = is_string($environment['batch_profile'] ?? null) ? sanitize_key($environment['batch_profile']) : '';

        if (in_array($batch_profile, array('safe_shared_hosting', 'shared_hosting', 'normal_hosting'), true)) {
            $profile = 'shared_hosting';
        } elseif (in_array($batch_profile, array('high_capacity', 'high_memory'), true)) {
            $profile = 'high_memory';
        } elseif (in_array($batch_profile, array('multisite_safe'), true)) {
            $profile = 'multisite_safe';
        }

        return self::settings($profile);
    }

    public static function settings($profile) {
        $profiles = array(
            'shared_hosting' => array('profile' => 'shared_hosting', 'batch_size' => 50, 'time_limit' => 8, 'memory_guard' => true, 'resume_enabled' => true),
            'standard_vps' => array('profile' => 'standard_vps', 'batch_size' => 100, 'time_limit' => 15, 'memory_guard' => true, 'resume_enabled' => true),
            'high_memory' => array('profile' => 'high_memory', 'batch_size' => 200, 'time_limit' => 25, 'memory_guard' => true, 'resume_enabled' => true),
            'multisite_safe' => array('profile' => 'multisite_safe', 'batch_size' => 40, 'time_limit' => 7, 'memory_guard' => true, 'resume_enabled' => true),
        );

        return $profiles[$profile] ?? $profiles['standard_vps'];
    }
}
