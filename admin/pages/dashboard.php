<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- page templates are included inside Admin_Router::render_callback(), so these variables are function-scoped, not globals
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Hero's Run Scan always carries an explicit scope (see module-shell.php)
 * so it can never collide with a scoped page's own Run Scan.
 *
 * Dashboard intentionally shows only sections backed by real data sources
 * (Health Breakdown, Quick Actions, Cleanup Status, Recent Activity via
 * ARNSMTCLARC_History_Repository). Do not add a section here without a real
 * data source behind it.
 */
$scope_counts = array();
foreach (ARNSMTCLARC_Scope_Registry::all() as $scope) {
    $flow = ARNSMTCLARC_State_Manager::get_flow($scope);
    $scope_counts[$scope] = $flow['scan_id'] !== '' ? ARNSMTCLARC_Result_Repository::count_by_scan($flow['scan_id']) : 0;
}

$recent_history = ARNSMTCLARC_History_Repository::latest(6);
$health = ARNSMTCLARC_Health_Score_Builder::build();

// Greeting uses the real server time (current_time('G')), never guessed.
$dashboard_hour = (int) current_time('G');
if ($dashboard_hour < 12) {
    $dashboard_greeting = __('Good morning', 'arn-smart-cleanup-and-recovery');
} elseif ($dashboard_hour < 18) {
    $dashboard_greeting = __('Good afternoon', 'arn-smart-cleanup-and-recovery');
} else {
    $dashboard_greeting = __('Good evening', 'arn-smart-cleanup-and-recovery');
}
$dashboard_site_name = get_bloginfo('name');

arnsmtclarc_render_module_shell(array(
    'title'       => __('Dashboard', 'arn-smart-cleanup-and-recovery'),
    'description' => __('Scan, analyze, preview, verify, clean, audit and maintain WordPress sites through a guarded state-driven flow.', 'arn-smart-cleanup-and-recovery'),
    'icon'        => 'dashboard',
    'scope'       => ARNSMTCLARC_Scope_Registry::ALL,
    'center_title' => sprintf(/* translators: 1: greeting (e.g. "Good morning"), 2: site name */ __('%1$s — %2$s', 'arn-smart-cleanup-and-recovery'), $dashboard_greeting, $dashboard_site_name),
    'center_desc'  => __('Site health, cleanup status and recent activity - pulled straight from the result store and the activity log.', 'arn-smart-cleanup-and-recovery'),
    'actions'     => array(),
    'center_extra' => static function () use ($scope_counts, $recent_history, $health) {
        ?>
        <?php
        // Delta must come from real history (get_trend_delta('overall'));
        // with no second real data point yet, show "First check", never a
        // fabricated 0/arrow.
        $overall_trend = $health['overall'] !== null ? ARNSMTCLARC_Health_Score_Builder::get_trend_delta('overall') : null;
        ?>
        <div class="arnsmtclarc-section-head is-plain">
            <h2><?php esc_html_e('Health Breakdown', 'arn-smart-cleanup-and-recovery'); ?></h2>
            <?php if ($health['overall'] !== null) : ?>
                <div class="arnsmtclarc-overall-score">
                    <strong><?php echo esc_html($health['overall']); ?></strong><small>/100</small>
                    <?php if ($overall_trend !== null) :
                        $dir = $overall_trend['direction'];
                        $symbol = $dir === 'up' ? '↑' : ($dir === 'down' ? '↓' : '→');
                        $tone_class = $dir === 'up' ? 'is-success' : ($dir === 'down' ? 'is-error' : 'is-muted');
                        ?>
                        <span class="arnsmtclarc-overall-score-trend <?php echo esc_attr($tone_class); ?>"><?php echo esc_html($symbol . ' ' . $overall_trend['delta']); ?></span>
                        <span class="arnsmtclarc-overall-score-caption"><?php esc_html_e('vs last real change', 'arn-smart-cleanup-and-recovery'); ?></span>
                    <?php else : ?>
                        <span class="arnsmtclarc-overall-score-caption"><?php esc_html_e('First check', 'arn-smart-cleanup-and-recovery'); ?></span>
                    <?php endif; ?>
                </div>
            <?php else : ?>
                <span class="arnsmtclarc-hint"><?php esc_html_e('Not enough data yet', 'arn-smart-cleanup-and-recovery'); ?></span>
            <?php endif; ?>
        </div>
        <?php
        $component_icons = array(
            'cleanup'     => 'universal-cleanup',
            'backup'      => 'backup-health',
            'security'    => 'hardening',
            'runtime'     => 'diagnostics',
        );
        ?>
        <?php if (empty($health['components'])) : ?>
            <div class="arnsmtclarc-empty-state">
                <strong><?php esc_html_e('No health data yet.', 'arn-smart-cleanup-and-recovery'); ?></strong>
                <span><?php esc_html_e('Run a scan to start building the health score.', 'arn-smart-cleanup-and-recovery'); ?></span>
            </div>
        <?php else : ?>
            <div class="arnsmtclarc-grid arnsmtclarc-grid-6">
                <?php foreach ($health['components'] as $component_key => $component) :
                    $score = (int) $component['score'];
                    $tone = $score >= 80 ? 'success' : ($score >= 50 ? 'warning' : 'error');
                    $trend = ARNSMTCLARC_Health_Score_Builder::get_trend($component_key);
                    ?>
                    <div class="arnsmtclarc-module-card arnsmtclarc-gauge-card arnsmtclarc-border-top-<?php echo esc_attr($tone); ?>">
                        <?php arnsmtclarc_render_gauge($score, $tone, $trend); ?>
                        <div class="arnsmtclarc-icon-box is-26 is-<?php echo esc_attr($tone); ?>">
                            <?php arnsmtclarc_icon($component_icons[$component_key] ?? 'dashboard'); ?>
                        </div>
                        <strong class="arnsmtclarc-block arnsmtclarc-fs-13 arnsmtclarc-text-center"><?php echo esc_html($component['label']); ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php
        $quick_actions = array(
            array(
                'title' => __('Cleanup Flow', 'arn-smart-cleanup-and-recovery'),
                'desc'  => __('Open the guarded Scan -> Review -> Preview -> Verify -> Cleanup -> Audit flow.', 'arn-smart-cleanup-and-recovery'),
                'icon'  => 'universal-cleanup',
                'tone'  => 'primary',
                'url'   => admin_url('admin.php?page=arn-smart-cleanup-and-recovery-cleanup-launcher'),
            ),
            array(
                'title' => __('Setup Wizard', 'arn-smart-cleanup-and-recovery'),
                'desc'  => __('Site type, cleanup policy and protection rules.', 'arn-smart-cleanup-and-recovery'),
                'icon'  => 'wizard',
                'tone'  => 'info',
                'url'   => admin_url('admin.php?page=arn-smart-cleanup-and-recovery-setup-wizard'),
            ),
            array(
                'title' => __('Backup & Restore', 'arn-smart-cleanup-and-recovery'),
                'desc'  => __('Create a backup or check restore readiness.', 'arn-smart-cleanup-and-recovery'),
                'icon'  => 'backup',
                'tone'  => 'success',
                'url'   => admin_url('admin.php?page=arn-smart-cleanup-and-recovery-backup-restore'),
            ),
            array(
                'title' => __('Diagnostics', 'arn-smart-cleanup-and-recovery'),
                'desc'  => __('Runtime health, hardening audit and logs.', 'arn-smart-cleanup-and-recovery'),
                'icon'  => 'diagnostics',
                'tone'  => 'warning',
                'url'   => admin_url('admin.php?page=arn-smart-cleanup-and-recovery-tools'),
            ),
        );
        ?>
        <div class="arnsmtclarc-grid arnsmtclarc-grid-4 arnsmtclarc-mt-16">
            <?php foreach ($quick_actions as $quick_action) : ?>
                <div class="arnsmtclarc-module-card arnsmtclarc-module-card-centered arnsmtclarc-border-top-<?php echo esc_attr($quick_action['tone']); ?>">
                    <div class="arnsmtclarc-module-card-content">
                        <div class="arnsmtclarc-icon-box<?php echo $quick_action['tone'] !== 'primary' ? ' is-' . esc_attr($quick_action['tone']) : ''; ?>"><?php arnsmtclarc_icon($quick_action['icon']); ?></div>
                        <h3 class="arnsmtclarc-module-title"><?php echo esc_html($quick_action['title']); ?></h3>
                        <p class="arnsmtclarc-module-desc"><?php echo esc_html($quick_action['desc']); ?></p>
                    </div>
                    <a class="arnsmtclarc-btn is-outline arnsmtclarc-btn-sm" href="<?php echo esc_url($quick_action['url']); ?>"><?php esc_html_e('Open', 'arn-smart-cleanup-and-recovery'); ?> &rarr;</a>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="arnsmtclarc-section-head is-plain-top">
            <h2><?php esc_html_e('Cleanup Status', 'arn-smart-cleanup-and-recovery'); ?></h2>
        </div>
        <div class="arnsmtclarc-grid arnsmtclarc-grid-4">
            <?php
            $module_links = array(ARNSMTCLARC_Scope_Registry::ALL => admin_url('admin.php?page=arn-smart-cleanup-and-recovery-cleanup-launcher'));
            $module_icons = array(ARNSMTCLARC_Scope_Registry::ALL => 'universal-cleanup');
            $module_tones = array(ARNSMTCLARC_Scope_Registry::ALL => 'primary');
            foreach ($module_links as $scope => $url) :
                $module_tone = $module_tones[$scope] ?? 'primary';
                // Segmented safe/review/dangerous bar only renders when Verify
                // has actually run for this scope (verify_id set) - never draw
                // a fabricated distribution, fall back to the plain count.
                $module_flow = ARNSMTCLARC_State_Manager::get_flow($scope);
                $module_safe = (int) ($module_flow['safe_item_count'] ?? 0);
                $module_review = (int) ($module_flow['review_item_count'] ?? 0);
                $module_dangerous = (int) ($module_flow['dangerous_item_count'] ?? 0);
                $module_verified_total = $module_safe + $module_review + $module_dangerous;
                ?>
                <div class="arnsmtclarc-module-card arnsmtclarc-module-card-centered arnsmtclarc-border-top-<?php echo esc_attr($module_tone); ?>">
                    <div class="arnsmtclarc-module-card-content">
                        <a href="<?php echo esc_url($url); ?>" class="arnsmtclarc-module-card-link">
                            <div class="arnsmtclarc-icon-box<?php echo $module_tone !== 'primary' ? ' is-' . esc_attr($module_tone) : ''; ?>"><?php arnsmtclarc_icon($module_icons[$scope] ?? 'dashboard'); ?></div>
                            <h3 class="arnsmtclarc-module-title"><?php echo esc_html(ARNSMTCLARC_Scope_Registry::label($scope)); ?></h3>
                        </a>
                        <div>
                            <span><strong><?php echo esc_html($scope_counts[$scope]); ?></strong> <?php esc_html_e('detected', 'arn-smart-cleanup-and-recovery'); ?></span>
                        </div>
                        <?php if ($module_verified_total > 0) : ?>
                            <div class="arnsmtclarc-segmented-bar">
                                <?php if ($module_safe > 0) : ?><span class="arnsmtclarc-segment is-success" style="width:<?php echo esc_attr(round(($module_safe / $module_verified_total) * 100, 2)); ?>%" title="<?php echo esc_attr(sprintf(/* translators: %d: item count */ __('%d safe', 'arn-smart-cleanup-and-recovery'), $module_safe)); ?>"></span><?php endif; ?>
                                <?php if ($module_review > 0) : ?><span class="arnsmtclarc-segment is-warning" style="width:<?php echo esc_attr(round(($module_review / $module_verified_total) * 100, 2)); ?>%" title="<?php echo esc_attr(sprintf(/* translators: %d: item count */ __('%d needs review', 'arn-smart-cleanup-and-recovery'), $module_review)); ?>"></span><?php endif; ?>
                                <?php if ($module_dangerous > 0) : ?><span class="arnsmtclarc-segment is-error" style="width:<?php echo esc_attr(round(($module_dangerous / $module_verified_total) * 100, 2)); ?>%" title="<?php echo esc_attr(sprintf(/* translators: %d: item count */ __('%d dangerous', 'arn-smart-cleanup-and-recovery'), $module_dangerous)); ?>"></span><?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <button class="arnsmtclarc-btn is-outline arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="run_scan" data-arnsmtclarc-scope="<?php echo esc_attr($scope); ?>"><?php esc_html_e('Run Scan', 'arn-smart-cleanup-and-recovery'); ?></button>
                </div>
            <?php endforeach; ?>
        </div>

        <details class="arnsmtclarc-collapse arnsmtclarc-mt-16" open>
            <summary class="arnsmtclarc-section-head is-plain arnsmtclarc-cursor-pointer">
                <h2 class="arnsmtclarc-inline"><?php esc_html_e('Recent Activity', 'arn-smart-cleanup-and-recovery'); ?></h2>
            </summary>
            <?php
            // Deliberately styled as a timeline list (icon + left accent
            // border per event_group), distinct from the grid cards above.
            $activity_icons = array(
                'scan'       => array('icon' => 'scan-status', 'tone' => 'info'),
                'cleanup'    => array('icon' => 'universal-cleanup', 'tone' => 'success'),
                'verify'     => array('icon' => 'safe-mode', 'tone' => 'info'),
                'backup'     => array('icon' => 'backup', 'tone' => 'success'),
                'report'     => array('icon' => 'reports', 'tone' => 'muted'),
                'automation' => array('icon' => 'automation', 'tone' => 'warning'),
                'system'     => array('icon' => 'diagnostics', 'tone' => 'muted'),
            );
            ?>
            <?php if (empty($recent_history)) : ?>
                <div class="arnsmtclarc-empty-state">
                    <strong><?php esc_html_e('No activity recorded yet.', 'arn-smart-cleanup-and-recovery'); ?></strong>
                    <span><?php esc_html_e('Run a scan or cleanup to populate this list.', 'arn-smart-cleanup-and-recovery'); ?></span>
                </div>
            <?php else : ?>
                <ul class="arnsmtclarc-detail-list">
                    <?php foreach ($recent_history as $entry) :
                        $activity_meta = $activity_icons[$entry['event_group']] ?? $activity_icons['system'];
                        ?>
                        <li class="arnsmtclarc-accent-<?php echo esc_attr($activity_meta['tone']); ?> arnsmtclarc-items-center">
                            <div class="arnsmtclarc-flex-row arnsmtclarc-gap-12">
                                <div class="arnsmtclarc-icon-box is-32<?php echo $activity_meta['tone'] !== 'primary' ? ' is-' . esc_attr($activity_meta['tone']) : ''; ?>"><?php arnsmtclarc_icon($activity_meta['icon']); ?></div>
                                <div>
                                    <strong><?php echo esc_html($entry['summary']); ?></strong>
                                    <small><?php echo esc_html($entry['created_at']); ?></small>
                                </div>
                            </div>
                            <span class="arnsmtclarc-badge arnsmtclarc-badge-<?php echo esc_attr($activity_meta['tone']); ?>"><?php echo esc_html($entry['event_group']); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </details>
        <?php
    },
));
