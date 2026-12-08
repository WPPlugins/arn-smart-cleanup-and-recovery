<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Deliberately does NOT repeat the page title/description here (that
 * would duplicate module-shell.php's Hero, which already carries it plus
 * the health ring/queue progress) - this banner is brand identity + real
 * version info only.
 */
function arnsmtclarc_render_topbar($current_slug) {
    $pages = ARNSMTCLARC_Admin_Router::pages();
    $settings_slug = 'arn-smart-cleanup-and-recovery-settings';
    // Tools has its own status pill next to Settings, not a nav-row entry -
    // keeps the same link from appearing twice.
    $tools_slug = 'arn-smart-cleanup-and-recovery-tools';

    // One icon per page, mirroring what each admin/pages/*.php already
    // passes as its own hero icon - kept here too since the nav row needs
    // it before that page's own file has even loaded.
    $nav_icons = array(
        'arn-smart-cleanup-and-recovery'                  => 'dashboard',
        'arn-smart-cleanup-and-recovery-setup-wizard'      => 'wizard',
        'arn-smart-cleanup-and-recovery-cleanup-launcher'  => 'universal-cleanup',
        'arn-smart-cleanup-and-recovery-backup-restore'    => 'backup',
        'arn-smart-cleanup-and-recovery-tools'             => 'diagnostics',
    );
    ?>
    <div class="arnsmtclarc-topbar-wrap">
        <header class="arnsmtclarc-topbar">
            <a class="arnsmtclarc-brand" href="<?php echo esc_url(admin_url('admin.php?page=arn-smart-cleanup-and-recovery')); ?>">
                <span class="arnsmtclarc-brand-text"><?php esc_html_e('Cleanup and Recovery', 'arn-smart-cleanup-and-recovery'); ?></span>
            </a>

            <div class="arnsmtclarc-top-status">
                <a class="arnsmtclarc-status-pill<?php echo $current_slug === $tools_slug ? ' is-active' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=' . $tools_slug)); ?>">
                    <?php arnsmtclarc_icon('diagnostics'); ?><?php esc_html_e('Tools', 'arn-smart-cleanup-and-recovery'); ?>
                </a>
                <a class="arnsmtclarc-status-pill<?php echo $current_slug === $settings_slug ? ' is-active' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=' . $settings_slug)); ?>">
                    <?php arnsmtclarc_icon('settings'); ?><?php esc_html_e('Settings', 'arn-smart-cleanup-and-recovery'); ?>
                </a>
                <span class="arnsmtclarc-status-pill is-static"><?php echo esc_html('v' . ARNSMTCLARC_VERSION); ?></span>
            </div>
        </header>

        <nav class="arnsmtclarc-nav-row" aria-label="<?php esc_attr_e('Cleanup and Recovery navigation', 'arn-smart-cleanup-and-recovery'); ?>">
            <?php foreach ($pages as $slug => $page) : ?>
                <?php if ($slug === $settings_slug || $slug === $tools_slug) { continue; } ?>
                <a class="arnsmtclarc-nav-link<?php echo $slug === $current_slug ? ' is-active' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=' . $slug)); ?>">
                    <?php arnsmtclarc_icon($nav_icons[$slug] ?? 'dashboard'); ?>
                    <span><?php echo esc_html($page[0]); ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>
    <?php
}
