<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- page templates are included inside Admin_Router::render_callback(), so these variables are function-scoped, not globals
if (!defined('ABSPATH')) {
    exit;
}

if (!current_user_can('manage_network')) {
    wp_die(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'));
}

/**
 * Read-only cross-site view (see Admin_Router::register_network_menu()'s
 * docblock for why this is the one network-level exception to "every page
 * is per-site"). Reads each site's own Cleanup and Recovery state via get_blog_option()
 * (the multisite-safe way to read another site's option without a
 * switch_to_blog() round-trip per site) - never writes anything, never
 * scans, never touches site content.
 */
$sites = get_sites(array('number' => 200));
$site_total = count($sites);
?>
<div class="wrap arnsmtclarc-module">
    <section class="arnsmtclarc-hero arnsmtclarc-mb-16">
        <div class="arnsmtclarc-hero-title-block">
            <span class="arnsmtclarc-kicker"><?php esc_html_e('Network Overview', 'arn-smart-cleanup-and-recovery'); ?></span>
            <h1><?php esc_html_e('ARN Smart Cleanup and Recovery — Network', 'arn-smart-cleanup-and-recovery'); ?></h1>
            <p class="arnsmtclarc-hero-desc"><?php echo esc_html(sprintf(/* translators: %d: site count */ __('Read-only status for %d site(s) on this network. Each site\'s own scan, cleanup and backup actions still happen on that site\'s own dashboard - nothing here writes to any site.', 'arn-smart-cleanup-and-recovery'), $site_total)); ?></p>
        </div>
    </section>

    <section class="arnsmtclarc-card">
        <div class="arnsmtclarc-section-head">
            <div class="arnsmtclarc-section-title-wrap">
                <div class="arnsmtclarc-icon-box"><?php arnsmtclarc_icon('dashboard'); ?></div>
                <div>
                    <h2><?php esc_html_e('Sites', 'arn-smart-cleanup-and-recovery'); ?></h2>
                    <p class="arnsmtclarc-section-desc"><?php esc_html_e('Setup status and last scan, read directly from each site\'s own Cleanup and Recovery state.', 'arn-smart-cleanup-and-recovery'); ?></p>
                </div>
            </div>
        </div>
        <div class="arnsmtclarc-card-body">
            <?php if (empty($sites)) : ?>
                <div class="arnsmtclarc-empty-state">
                    <strong><?php esc_html_e('No sites found.', 'arn-smart-cleanup-and-recovery'); ?></strong>
                </div>
            <?php else : ?>
                <ul class="arnsmtclarc-detail-list">
                    <?php foreach ($sites as $site) :
                        $site_id = (int) $site->blog_id;
                        $state = get_blog_option($site_id, ARNSMTCLARC_State_Manager::OPTION_KEY, array());
                        $state = is_array($state) ? $state : array();
                        $setup_done = !empty($state['setup_completed']);
                        $all_flow = isset($state['flows'][ARNSMTCLARC_Scope_Registry::ALL]) && is_array($state['flows'][ARNSMTCLARC_Scope_Registry::ALL]) ? $state['flows'][ARNSMTCLARC_Scope_Registry::ALL] : array();
                        $last_scan = !empty($all_flow['scan_completed_at']) ? $all_flow['scan_completed_at'] : '';
                        $site_url = get_home_url($site_id);
                        $dashboard_url = get_admin_url($site_id, 'admin.php?page=arn-smart-cleanup-and-recovery');
                        $site_details = get_blog_details($site_id);
                        $site_name = $site_details ? $site_details->blogname : $site_url;
                        ?>
                        <li>
                            <div>
                                <strong><?php echo esc_html($site_name); ?></strong>
                                <span><?php echo esc_html($site_url); ?></span>
                                <small><?php echo esc_html(sprintf(
                                    /* translators: 1: yes/no setup status, 2: last scan date or dash */
                                    __('Setup: %1$s · Last scan: %2$s', 'arn-smart-cleanup-and-recovery'),
                                    $setup_done ? __('Complete', 'arn-smart-cleanup-and-recovery') : __('Not started', 'arn-smart-cleanup-and-recovery'),
                                    $last_scan ?: '—'
                                )); ?></small>
                            </div>
                            <span class="arnsmtclarc-inline-actions">
                                <span class="arnsmtclarc-badge arnsmtclarc-badge-<?php echo $setup_done ? 'success' : 'muted'; ?>"><?php echo $setup_done ? esc_html__('Ready', 'arn-smart-cleanup-and-recovery') : esc_html__('Needs setup', 'arn-smart-cleanup-and-recovery'); ?></span>
                                <a class="arnsmtclarc-btn is-outline arnsmtclarc-btn-sm" href="<?php echo esc_url($dashboard_url); ?>"><?php esc_html_e('Open', 'arn-smart-cleanup-and-recovery'); ?> &rarr;</a>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($site_total >= 200) : ?>
                    <p class="arnsmtclarc-hint"><?php esc_html_e('Showing the first 200 sites.', 'arn-smart-cleanup-and-recovery'); ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
</div>
