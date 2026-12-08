<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers the WP admin menu + submenus. Each submenu callback just
 * requires the matching admin/pages/*.php template - no logic here. Scope
 * mapping (which page = which ARNSMTCLARC_Scope_Registry scope) lives in one
 * array so it's obvious at a glance which pages are scope-bound and which
 * are separate engines (Backup, Tools, Settings are not cleanup scopes).
 */
class ARNSMTCLARC_Admin_Router {

    const CAPABILITY = 'manage_options';
    const MENU_SLUG   = 'arn-smart-cleanup-and-recovery';

    /**
     * slug => [title, template file, scope-or-null]
     * Order here = order in the WP admin menu, matching the tab order in
     * the approved design. Public: also used by app-shell.php to build the
     * nav-row that mirrors this same page list.
     */
    public static function pages() {
        return array(
            'arn-smart-cleanup-and-recovery'                 => array('Dashboard',        'dashboard.php',        null),
            'arn-smart-cleanup-and-recovery-setup-wizard'     => array('Setup Wizard',     'setup-wizard.php',     null),
            'arn-smart-cleanup-and-recovery-cleanup-launcher' => array('Cleanup Launcher', 'cleanup-launcher.php', ARNSMTCLARC_Scope_Registry::ALL),
            'arn-smart-cleanup-and-recovery-backup-restore'   => array('Backup & Restore', 'backup-restore.php',   null),
            'arn-smart-cleanup-and-recovery-tools'            => array('Tools',            'tools.php',            null),
            'arn-smart-cleanup-and-recovery-settings'         => array('Settings',         'settings.php',         null),
        );
    }

    public function register_menu() {
        $pages = self::pages();

        /**
         * THE FIX for the Dashboard rendering twice on real WordPress: the
         * first pages() entry shares its slug with self::MENU_SLUG, and WP's
         * add_submenu_page() below (used so the sidebar's first item reads
         * "Dashboard" instead of the top-level menu_title "Cleanup and Recovery") hooks
         * onto the SAME action as add_menu_page's own callback when parent
         * slug === child slug. Registering a callback here too meant both
         * fired on one page load. add_menu_page's callback is intentionally
         * left empty - the foreach below is the ONLY place that registers
         * the real callback for every slug, including this first one. Our
         * PHP-stub tests never caught this because they don't replicate
         * WP's actual action-hook wiring, only render each registered
         * callback once per test - a real WordPress install is what
         * surfaced it.
         */
        add_menu_page(
            __('ARN Smart Cleanup and Recovery', 'arn-smart-cleanup-and-recovery'),
            __('Cleanup and Recovery', 'arn-smart-cleanup-and-recovery'),
            self::CAPABILITY,
            self::MENU_SLUG,
            '',
            'dashicons-shield',
            58
        );

        foreach ($pages as $slug => $page) {
            list($title, $template, $scope) = $page;
            add_submenu_page(
                self::MENU_SLUG,
                $title,
                $title,
                self::CAPABILITY,
                $slug,
                $this->render_callback($template, $scope)
            );
        }
    }

    private function render_callback($template, $scope) {
        return static function () use ($template, $scope) {
            $path = ARNSMTCLARC_PATH . 'admin/pages/' . $template;

            require_once ARNSMTCLARC_PATH . 'admin/partials/app-shell.php';
            require_once ARNSMTCLARC_PATH . 'admin/partials/module-shell.php';
            require_once ARNSMTCLARC_PATH . 'admin/partials/page-helpers.php';

            $current_slug = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : self::MENU_SLUG; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only nav highlighting

            // Single outer wrap for the whole page (topbar + module body):
            // one max-width/centering rule here, everything inside renders
            // at width:100% - this is what keeps the topbar and the module
            // body pixel-aligned instead of each independently capping its
            // own width and risking drift between the two.
            echo '<div class="arnsmtclarc-page-wrap">';

            arnsmtclarc_render_topbar($current_slug);

            if (!file_exists($path)) {
                echo '<div class="wrap"><p>' . esc_html(sprintf(
                    /* translators: %s: template file name */
                    __('Page template missing: %s', 'arn-smart-cleanup-and-recovery'),
                    $template
                )) . '</p></div>';
                echo '</div><!-- .arnsmtclarc-page-wrap -->';
                return;
            }
            require $path;

            echo '</div><!-- .arnsmtclarc-page-wrap -->';
        };
    }

    /** Used by Assets_Manager to decide whether to enqueue on the current screen. */
    public static function is_arnsmtclarc_screen($hook_suffix) {
        return isset($_GET['page']) && strpos(sanitize_key(wp_unslash($_GET['page'])), self::MENU_SLUG) === 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection
    }

    /**
     * Every other page here is deliberately per-site (scans/cleans/backs up
     * THIS site's own data). This ONE page is the exception: a read-only
     * cross-site overview for Network Admin with a link into each site's
     * own real dashboard - it does not scan, clean or touch any site's data.
     */
    const NETWORK_MENU_SLUG = 'arn-smart-cleanup-and-recovery-network';

    public function register_network_menu() {
        add_menu_page(
            __('ARN Smart Cleanup and Recovery — Network', 'arn-smart-cleanup-and-recovery'),
            __('Cleanup and Recovery', 'arn-smart-cleanup-and-recovery'),
            'manage_network',
            self::NETWORK_MENU_SLUG,
            array($this, 'render_network_overview'),
            'dashicons-shield',
            58
        );
    }

    public function render_network_overview() {
        require_once ARNSMTCLARC_PATH . 'admin/partials/module-shell.php';
        require ARNSMTCLARC_PATH . 'admin/pages/network-overview.php';
    }
}
