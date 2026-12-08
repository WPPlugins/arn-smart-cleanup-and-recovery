<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- page templates are included inside Admin_Router::render_callback(), so these variables are function-scoped, not globals
if (!defined('ABSPATH')) {
    exit;
}

// Environment_Scanner + Environment_Intelligence_Builder run live on every
// page load - the same zero-persistence computation run_environment_detection
// runs over AJAX. Intentional: this is never a stale snapshot.
$raw_environment = (new ARNSMTCLARC_Environment_Scanner())->scan();
$intelligence     = (new ARNSMTCLARC_Environment_Intelligence_Builder())->build($raw_environment);
$profile          = $intelligence['environment_profile']['profile'] ?? array();
$advisor          = $profile['maintenance_advisor'] ?? array();
$user_config      = (new ARNSMTCLARC_User_Config_Store())->get();
$defaults         = new ARNSMTCLARC_User_Config_Defaults();

$setup_done      = ARNSMTCLARC_State_Manager::is_setup_completed();
$profile_locked  = ARNSMTCLARC_State_Manager::is_profile_confirmed();
$confirmed       = ARNSMTCLARC_State_Manager::get_confirmed_profile();

// Freely navigable tabs, like Tools/Settings - no auto-chaining.
$wizard_steps = array('environment', 'ecosystem', 'config', 'policy', 'results');

arnsmtclarc_render_module_shell(array(
    'title'       => __('Setup Wizard', 'arn-smart-cleanup-and-recovery'),
    'description' => __('Environment scan, site type, cleanup policy and protection policy are defined here before advanced operations.', 'arn-smart-cleanup-and-recovery'),
    'icon'        => 'wizard',
    'scope'       => null,
    'center_title' => __('Setup Wizard', 'arn-smart-cleanup-and-recovery'),
    'center_desc'  => __('Step through Environment, Ecosystem, Config, Policy & Runtime and Results - detection runs live, the rest fine-tune the profile it builds.', 'arn-smart-cleanup-and-recovery'),
    'actions'     => $setup_done
        ? array(
            array('label' => __('Re-run Environment Scan', 'arn-smart-cleanup-and-recovery'), 'command' => 'run_environment_detection'),
        )
        : array(
            array('label' => __('Run Environment Scan', 'arn-smart-cleanup-and-recovery'), 'command' => 'run_environment_detection', 'primary' => true),
        ),
    'tabs' => array(
        'environment' => array(
            'label' => __('1. Environment', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () use ($raw_environment, $wizard_steps) {
                $wp = $raw_environment['wordpress'];
                $server = $raw_environment['server'];
                $database = $raw_environment['database'];
                $uploads = $raw_environment['uploads'];
                $plugins = $raw_environment['plugins'];
                $theme = $raw_environment['theme'];
                $woocommerce = $raw_environment['woocommerce'];
                $environment_stats = array(
                    array('icon' => 'wordpress-cleanup', 'tone' => 'info', 'label' => __('WordPress', 'arn-smart-cleanup-and-recovery'), 'value' => $wp['wp_version'], 'sub' => __('Core version', 'arn-smart-cleanup-and-recovery')),
                    array('icon' => 'diagnostics', 'tone' => 'info', 'label' => __('PHP', 'arn-smart-cleanup-and-recovery'), 'value' => $server['php_version'], 'sub' => __('Runtime profile', 'arn-smart-cleanup-and-recovery')),
                    array('icon' => 'result-items', 'tone' => 'info', 'label' => __('Database', 'arn-smart-cleanup-and-recovery'), 'value' => size_format($database['total_bytes']), 'sub' => sprintf(/* translators: %d: table count */ __('%d tables', 'arn-smart-cleanup-and-recovery'), (int) $database['table_count'])),
                    array('icon' => 'woocommerce', 'tone' => !empty($woocommerce['enabled']) ? 'success' : 'muted', 'label' => __('WooCommerce', 'arn-smart-cleanup-and-recovery'), 'value' => !empty($woocommerce['enabled']) ? __('Active', 'arn-smart-cleanup-and-recovery') : __('Disabled', 'arn-smart-cleanup-and-recovery'), 'sub' => __('Layer activation', 'arn-smart-cleanup-and-recovery')),
                    array('icon' => 'backup', 'tone' => 'info', 'label' => __('Uploads Size', 'arn-smart-cleanup-and-recovery'), 'value' => $uploads['exists'] ? (size_format($uploads['total_bytes']) . ($uploads['scan_limited'] ? '+' : '')) : __('Not found', 'arn-smart-cleanup-and-recovery'), 'sub' => __('Disk profile', 'arn-smart-cleanup-and-recovery')),
                    array('icon' => 'plugin-residue', 'tone' => 'info', 'label' => __('Active Plugins', 'arn-smart-cleanup-and-recovery'), 'value' => $plugins['active_plugins'] . ' / ' . $plugins['total_plugins'], 'sub' => __('Registry input', 'arn-smart-cleanup-and-recovery')),
                    array('icon' => 'theme-residue', 'tone' => 'info', 'label' => __('Active Theme', 'arn-smart-cleanup-and-recovery'), 'value' => $theme['name'], 'sub' => __('Theme context', 'arn-smart-cleanup-and-recovery')),
                );
                ?>
                <p class="arnsmtclarc-hint arnsmtclarc-mt-0"><?php esc_html_e('Live detection, computed on every page load - no click required.', 'arn-smart-cleanup-and-recovery'); ?></p>
                <div class="arnsmtclarc-grid arnsmtclarc-grid-4">
                    <?php foreach ($environment_stats as $stat) : ?>
                        <?php arnsmtclarc_render_icon_stat_card($stat['icon'], $stat['tone'], $stat['value'], $stat['label'], $stat['sub']); ?>
                    <?php endforeach; ?>
                </div>
                <?php arnsmtclarc_render_wizard_nav('environment', $wizard_steps); ?>
                <?php
            },
        ),
        'ecosystem' => array(
            'label' => __('2. Ecosystem', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () use ($raw_environment, $advisor, $wizard_steps) {
                $detected = $raw_environment['plugins']['detected'] ?? array();
                $ecosystem_items = array();
                foreach ($detected as $key => $info) {
                    if (!empty($info['active'])) {
                        $tone = 'success';
                        $status_label = __('Active', 'arn-smart-cleanup-and-recovery');
                    } elseif (!empty($info['installed'])) {
                        $tone = 'warning';
                        $status_label = __('Installed', 'arn-smart-cleanup-and-recovery');
                    } else {
                        $tone = 'error';
                        $status_label = __('Not Detected', 'arn-smart-cleanup-and-recovery');
                    }
                    $ecosystem_items[$key] = array('tone' => $tone, 'status' => $status_label, 'version' => $info['version'] ?? '');
                }
                $ecosystem_priority = array('success' => 0, 'warning' => 1, 'error' => 2);
                uasort($ecosystem_items, static function ($a, $b) use ($ecosystem_priority) {
                    return ($ecosystem_priority[$a['tone']] ?? 9) <=> ($ecosystem_priority[$b['tone']] ?? 9);
                });
                ?>
                <div class="arnsmtclarc-record-head is-icon-row">
                    <div class="arnsmtclarc-icon-heading">
                        <div class="arnsmtclarc-icon-box"><?php arnsmtclarc_icon('plugin-residue'); ?></div>
                        <strong><?php esc_html_e('Ecosystem', 'arn-smart-cleanup-and-recovery'); ?></strong>
                    </div>
                </div>
                <p class="arnsmtclarc-hint"><?php esc_html_e('SEO, builder, custom field, language, ARN and plugin registry signals.', 'arn-smart-cleanup-and-recovery'); ?></p>
                <?php if (empty($ecosystem_items)) : ?>
                    <div class="arnsmtclarc-empty-state">
                        <strong><?php esc_html_e('Nothing detected yet.', 'arn-smart-cleanup-and-recovery'); ?></strong>
                    </div>
                <?php else : ?>
                    <div class="arnsmtclarc-grid arnsmtclarc-grid-2">
                        <?php foreach ($ecosystem_items as $key => $item) : ?>
                            <?php arnsmtclarc_render_accent_row('plugin-residue', $item['tone'], str_replace('_', ' ', ucfirst($key)), $item['version'] ? ('v' . $item['version']) : null, $item['status']); ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php arnsmtclarc_render_advisor_block($advisor['ecosystem'] ?? array(), 2); ?>
                <?php arnsmtclarc_render_wizard_nav('ecosystem', $wizard_steps); ?>
                <?php
            },
        ),
        'config' => array(
            'label' => __('3. Config', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () use ($user_config, $defaults, $wizard_steps) {
                ?>
                <div class="arnsmtclarc-record-panel">
                    <div class="arnsmtclarc-record-head arnsmtclarc-icon-heading">
                        <div class="arnsmtclarc-icon-box is-28"><?php arnsmtclarc_icon('settings'); ?></div>
                        <div><strong><?php esc_html_e('Step 3 — Configuration & Protection Policy', 'arn-smart-cleanup-and-recovery'); ?></strong><span><?php esc_html_e('Cleanup and Recovery uses this to decide how cautiously to clean and what stays protected.', 'arn-smart-cleanup-and-recovery'); ?></span></div>
                    </div>
                    <form id="arnsmtclarc-env-config-form">
                        <div class="arnsmtclarc-grid arnsmtclarc-grid-3">
                            <div class="arnsmtclarc-field-row is-wide">
                                <label><?php esc_html_e('Site Type', 'arn-smart-cleanup-and-recovery'); ?></label>
                                <select name="site_type">
                                    <?php foreach ($defaults->allowed_site_types() as $type) : ?>
                                        <option value="<?php echo esc_attr($type); ?>" <?php selected($user_config['site_type'], $type); ?>><?php echo esc_html($defaults->option_label($type)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="arnsmtclarc-field-row is-wide">
                                <label><?php esc_html_e('Cleanup Policy', 'arn-smart-cleanup-and-recovery'); ?></label>
                                <select name="cleanup_sensitivity">
                                    <?php foreach ($defaults->allowed_cleanup_sensitivities() as $sensitivity) : ?>
                                        <option value="<?php echo esc_attr($sensitivity); ?>" <?php selected($user_config['cleanup_sensitivity'], $sensitivity); ?>><?php echo esc_html($defaults->option_label($sensitivity)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="arnsmtclarc-field-row is-wide">
                                <label><?php esc_html_e('Automation Preference', 'arn-smart-cleanup-and-recovery'); ?></label>
                                <select name="automation_preference">
                                    <?php foreach ($defaults->allowed_automation_preferences() as $pref) : ?>
                                        <option value="<?php echo esc_attr($pref); ?>" <?php selected($user_config['automation_preference'], $pref); ?>><?php echo esc_html($defaults->option_label($pref)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <p class="arnsmtclarc-hint"><?php esc_html_e('Protected data (never a cleanup target unless a registry adapter allows it):', 'arn-smart-cleanup-and-recovery'); ?></p>
                        <div class="arnsmtclarc-grid arnsmtclarc-grid-4">
                            <?php foreach ($defaults->allowed_protection_preferences() as $pref) : ?>
                                <label class="arnsmtclarc-toggle-row">
                                    <input type="checkbox" name="protection_preferences[]" value="<?php echo esc_attr($pref); ?>" <?php checked(in_array($pref, $user_config['protection_preferences'], true)); ?>>
                                    <span><?php echo esc_html($defaults->option_label($pref)); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>

                    </form>
                    <button class="arnsmtclarc-btn is-primary" type="button" data-arnsmtclarc-command="save_environment_config" data-arnsmtclarc-form="#arnsmtclarc-env-config-form"><?php esc_html_e('Save Setup', 'arn-smart-cleanup-and-recovery'); ?></button>
                    <p class="arnsmtclarc-hint"><?php esc_html_e('After saving, run Environment Scan again so the profile reflects these preferences.', 'arn-smart-cleanup-and-recovery'); ?></p>
                </div>
                <?php arnsmtclarc_render_wizard_nav('config', $wizard_steps); ?>
                <?php
            },
        ),
        // Policy and Runtime are intentionally one step (both are light on
        // content) - nothing merged/removed, they just render sequentially.
        'policy' => array(
            'label' => __('4. Policy & Runtime', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () use ($profile, $advisor, $raw_environment, $wizard_steps) {
                $runtime = $profile['runtime'] ?? array();
                $batch = $runtime['batch_profile'] ?? array();
                ?>
                <h3 class="arnsmtclarc-icon-heading"><span class="arnsmtclarc-icon-box is-26 is-inline"><?php arnsmtclarc_icon('automation'); ?></span><?php esc_html_e('Policy', 'arn-smart-cleanup-and-recovery'); ?></h3>
                <?php arnsmtclarc_render_advisor_block($advisor['policy'] ?? array(), 2); ?>

                <h3 class="arnsmtclarc-icon-heading arnsmtclarc-mt-20"><span class="arnsmtclarc-icon-box is-26 is-inline"><?php arnsmtclarc_icon('diagnostics'); ?></span><?php esc_html_e('Runtime', 'arn-smart-cleanup-and-recovery'); ?></h3>
                <?php
                $policy_risk_tone = array('low' => 'success', 'medium' => 'warning', 'high' => 'error');
                $policy_risk_key = strtolower((string) ($profile['risk_level'] ?? ''));
                ?>
                <div class="arnsmtclarc-grid arnsmtclarc-grid-4">
                    <?php arnsmtclarc_render_icon_stat_card('automation', 'info', str_replace('_', ' ', $profile['batch_profile'] ?? '-'), __('Batch Profile', 'arn-smart-cleanup-and-recovery')); ?>
                    <?php arnsmtclarc_render_icon_stat_card('diagnostics', $policy_risk_tone[$policy_risk_key] ?? 'info', ucfirst($profile['risk_level'] ?? '-'), __('Risk Level', 'arn-smart-cleanup-and-recovery'), ((int) ($profile['risk_score'] ?? 0)) . '/100'); ?>
                    <?php arnsmtclarc_render_icon_stat_card('diagnostics', 'info', $raw_environment['server']['memory_limit'] ?? '-', __('Memory', 'arn-smart-cleanup-and-recovery')); ?>
                    <?php arnsmtclarc_render_icon_stat_card('scan-status', !empty($batch['queue_required']) ? 'warning' : 'success', !empty($batch['queue_required']) ? __('Yes', 'arn-smart-cleanup-and-recovery') : __('Ready', 'arn-smart-cleanup-and-recovery'), __('Queue Required', 'arn-smart-cleanup-and-recovery')); ?>
                </div>
                <?php arnsmtclarc_render_advisor_block($advisor['runtime'] ?? array(), 3); ?>
                <?php arnsmtclarc_render_wizard_nav('policy', $wizard_steps); ?>
                <?php
            },
        ),
        'results' => array(
            'label' => __('5. Results', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () use ($profile, $advisor, $setup_done, $profile_locked, $confirmed, $wizard_steps) {
                // Deliberately does NOT compare live vs. confirmed profile for
                // equality (small fields like risk_score rarely match exactly,
                // which would make both blocks render almost always). Once
                // setup is confirmed, show ONLY the confirmed profile - the
                // live preview only matters before anything is confirmed.
                $is_confirmed = $setup_done && $profile_locked;
                ?>
                <div class="arnsmtclarc-record-panel">
                    <div class="arnsmtclarc-record-head arnsmtclarc-icon-heading">
                        <div class="arnsmtclarc-icon-box is-28 <?php echo $is_confirmed ? 'is-success' : ''; ?>"><?php arnsmtclarc_icon('wizard'); ?></div>
                        <div>
                            <strong><?php echo esc_html($is_confirmed ? __('Step 5 — Results (Confirmed Profile)', 'arn-smart-cleanup-and-recovery') : __('Step 5 — Results (Live Preview)', 'arn-smart-cleanup-and-recovery')); ?></strong>
                            <span><?php echo esc_html($is_confirmed ? __('This is the profile currently in effect on this site.', 'arn-smart-cleanup-and-recovery') : __('What Confirm below would lock in, computed right now.', 'arn-smart-cleanup-and-recovery')); ?></span>
                        </div>
                    </div>
                    <?php arnsmtclarc_render_profile_summary($is_confirmed ? $confirmed : $profile); ?>
                </div>
                <?php arnsmtclarc_render_advisor_block($advisor['results'] ?? array(), 2); ?>

                <div class="arnsmtclarc-record-panel arnsmtclarc-mt-16">
                    <div class="arnsmtclarc-record-head arnsmtclarc-icon-heading">
                        <div class="arnsmtclarc-icon-box is-28"><?php arnsmtclarc_icon('settings'); ?></div>
                        <strong><?php esc_html_e('Finish Setup', 'arn-smart-cleanup-and-recovery'); ?></strong>
                    </div>
                    <?php if ($is_confirmed) : ?>
                        <p class="arnsmtclarc-status-ok">
                            <?php esc_html_e('Setup already completed - the profile above is in effect. Re-running the scan (above) will not change anything until you confirm a new profile.', 'arn-smart-cleanup-and-recovery'); ?>
                        </p>
                    <?php else : ?>
                        <p class="arnsmtclarc-status-pending">
                            <?php esc_html_e('Use "Run/Re-run Environment Scan" above, then Confirm below to finish setup.', 'arn-smart-cleanup-and-recovery'); ?>
                        </p>
                    <?php endif; ?>

                    <?php
                    // Confirm must not depend on JS to become usable: the
                    // button ships enabled, with data-arnsmtclarc-profile
                    // pre-filled from the already-computed $profile (same
                    // data run_environment_detection would compute). If JS
                    // fails to load/run, the button still works. JS may still
                    // refresh this attribute after a live re-scan
                    // (applyEnvironmentScanResult()).
                    ?>
                    <button type="button" class="arnsmtclarc-btn is-primary" data-arnsmtclarc-command="confirm_profile" data-arnsmtclarc-profile="<?php echo esc_attr(wp_json_encode($profile)); ?>">
                        <?php echo esc_html($setup_done ? __('Confirm New Profile', 'arn-smart-cleanup-and-recovery') : __('Confirm Detected Profile', 'arn-smart-cleanup-and-recovery')); ?>
                    </button>
                    <p class="arnsmtclarc-hint"><?php esc_html_e('Uses the environment profile detected above. Use "Run/Re-run Environment Scan" first if you want the freshest data before confirming.', 'arn-smart-cleanup-and-recovery'); ?></p>
                    <div data-arnsmtclarc-field="detected_profile_preview"></div>
                </div>
                <?php arnsmtclarc_render_wizard_nav('results', $wizard_steps); ?>
                <?php
            },
        ),
    ),
));
