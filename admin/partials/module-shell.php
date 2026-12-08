<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Every admin page renders through this ONE function - Hero → Center →
 * (tabs) → Findings - so pages can never drift into inconsistent layouts.
 *
 * The "Run Scan" button rendered here ALWAYS carries data-scope explicitly,
 * resolved to this page's OWN scope ($hero_scope below), falling back to
 * 'all' only on scope=null pages - never hardcode it to 'all' unconditionally,
 * that silently scans the wrong scope on scope-bound pages.
 *
 * Visual design (tokens, buttons, cards, hero, stats, tabs, alerts) lives in
 * assets/css/admin.css. Icons are optional decoration (arnsmtclarc_icon()
 * renders nothing for a missing slug) - not a functional dependency the
 * "no silent class_exists() skip" rule is about.
 */
/**
 * Maps a Findings item's real classification (whichever pipeline stage
 * produced it) to a badge class/label.
 */
function arnsmtclarc_findings_badge($stage, array $item) {
    if ($stage === 'verify') {
        $risk = sanitize_key($item['verify_risk'] ?? 'needs_review');
        $map = array('safe' => 'success', 'needs_review' => 'warning', 'dangerous' => 'error', 'protected' => 'muted');
        return array('key' => $risk, 'class' => $map[$risk] ?? 'muted', 'label' => str_replace('_', ' ', $risk));
    }

    if ($stage === 'preview') {
        $classification = sanitize_key($item['safety_classification'] ?? 'needs_review');
        $map = array('safe_to_clean' => 'success', 'needs_review' => 'warning', 'protected' => 'muted', 'snapshot_required' => 'info', 'verify_required' => 'info');
        return array('key' => $classification, 'class' => $map[$classification] ?? 'muted', 'label' => str_replace('_', ' ', $classification));
    }

    // 'scan' stage: only raw severity/risk exist yet, so bucket conservatively.
    $risk = $item['risk'] ?? 'low';
    $severity = $item['severity'] ?? 'info';
    if ($severity === 'critical' || $risk === 'critical' || $risk === 'high') {
        $bucket = 'critical';
    } elseif ($risk === 'medium' || $severity === 'warning') {
        $bucket = 'needs_review';
    } elseif ($risk === 'low') {
        $bucket = 'safe';
    } else {
        $bucket = 'info';
    }
    $map = array('critical' => 'error', 'needs_review' => 'warning', 'safe' => 'success', 'info' => 'muted');
    return array('key' => $bucket, 'class' => $map[$bucket], 'label' => str_replace('_', ' ', $bucket));
}

/**
 * Second-level grouping within a badge group (e.g. "Needs Review") so a
 * large group isn't one flat wall of rows. Category is derived from the
 * item's own real item_type/module fields, not a new classification system.
 */
function arnsmtclarc_findings_category(array $item) {
    $item_type = sanitize_key($item['item_type'] ?? '');
    $module = sanitize_key($item['module'] ?? '');

    if (strpos($item_type, 'orphan') !== false && strpos($item_type, 'meta') !== false) {
        return __('Orphan Meta', 'arn-smart-cleanup-and-recovery');
    }

    if ($module === 'wordpress-cleanup' || in_array($item_type, array('revision', 'autosave', 'trash_post', 'expired_transient', 'stale_cron_hook', 'heavy_autoload_option', 'inactive_widget'), true)) {
        return __('Database', 'arn-smart-cleanup-and-recovery');
    }

    return __('Other', 'arn-smart-cleanup-and-recovery');
}

/**
 * Groups every item by its real classification into one <details> per
 * group - nothing is truncated, but groups needing attention (error/
 * warning) open by default while the rest stay collapsed. Each group is
 * further split into <details> per category so a large group doesn't
 * dump every item flat either.
 */
function arnsmtclarc_findings_groups($stage, array $items) {
    $groups = array();
    foreach ($items as $item) {
        $badge = arnsmtclarc_findings_badge($stage, $item);
        $key = $badge['key'];
        if (!isset($groups[$key])) {
            $groups[$key] = array('label' => $badge['label'], 'class' => $badge['class'], 'categories' => array());
        }
        $category = arnsmtclarc_findings_category($item);
        if (!isset($groups[$key]['categories'][$category])) {
            $groups[$key]['categories'][$category] = array();
        }
        $groups[$key]['categories'][$category][] = $item;
    }

    $priority = array('error' => 0, 'warning' => 1, 'info' => 2, 'muted' => 3, 'success' => 4);
    uasort($groups, static function ($a, $b) use ($priority) {
        return ($priority[$a['class']] ?? 9) <=> ($priority[$b['class']] ?? 9);
    });

    foreach ($groups as &$group) {
        ksort($group['categories']);
    }
    unset($group);

    return $groups;
}

function arnsmtclarc_render_module_shell(array $args) {
    $args = array_replace(array(
        'title'        => '',
        'description'  => '',
        'icon'         => null,      // SVG slug under assets/svg/, e.g. 'dashboard'
        'scope'        => null,      // null = this page is not scope-bound (Dashboard, Setup Wizard, Backup, Tools, Settings)
        'center_title' => null,      // defaults to "{title} Center" below
        'center_desc'  => null,      // defaults to $args['description']
        'actions'      => array(),   // Center card action buttons: ['label' => ..., 'command' => ..., 'primary' => bool, 'disabled' => bool, 'params' => array (optional static extra payload fields), 'confirm' => string (optional confirm() prompt for destructive actions)]
        'tabs'         => array(),   // slug => ['label' => ..., 'render' => callable]. Optional sub-navigation within this one page.
        'before_center' => null,     // optional callable, rendered between Hero and the Center card (e.g. Cleanup Launcher's Operation Flow)
        'center_extra'  => null,     // optional callable, rendered inside the Center card body, after its actions (e.g. Cleanup Launcher's scope picker)
        'queue_reference_type' => null, // optional: for scope=null pages whose own Queue jobs aren't keyed by a scope (e.g. Backup & Restore's are keyed by backup_id) - see the Queue Progress block below.
        'health_component' => null, // optional: this page's own Health_Score_Builder component key (e.g. 'backup') - the hero ring shows THAT component's own score instead of the overall composite. Omit (default) for pages that should show the site-wide overall score (Dashboard, Setup Wizard, Cleanup Launcher).
        // When true, hides the hero's own Run Scan button - only pages that
        // already have their own Operation Flow (with its own scope-correct
        // Scan step button) pass this, so the two don't duplicate the same
        // action on the same page.
        'hide_hero_scan_button' => false,
    ), $args);

    $scope = $args['scope'];
    $center_title = $args['center_title'] ?? sprintf(
        /* translators: %s: page title */
        __('%s Center', 'arn-smart-cleanup-and-recovery'),
        $args['title']
    );
    $center_desc = $args['center_desc'] ?? $args['description'];

    /**
     * Hero must read/scan the PAGE'S OWN scope, not always scope=all -
     * otherwise a scope-bound page's Run Scan silently updates flow['all']
     * while that page's own Operation Flow/Queue Progress (which read the
     * page's real scope) never change. scope=null pages (Dashboard/Setup
     * Wizard/Backup/Tools/Settings) still fall back to the default scope.
     */
    $hero_scope = $scope ?? ARNSMTCLARC_Scope_Registry::ALL;
    $hero_flow = ARNSMTCLARC_State_Manager::get_flow($hero_scope);
    $hero_has_scan = $hero_flow['scan_id'] !== '';
    $hero_record_count = $hero_has_scan ? ARNSMTCLARC_Result_Repository::count_by_scan($hero_flow['scan_id']) : 0;

    /**
     * ARNSMTCLARC_Health_Score_Builder computes a real composite across every
     * scored sub-system (cleanup scan severity, Backup
     * Health Analyzer, Hardening Auditor, Runtime Health guards) - full
     * breakdown shown on the Dashboard.
     *
     * A page opts into ITS OWN component's score via 'health_component'
     * (backup-restore.php passes its own key) instead of always showing the site-wide overall -
     * same per-module isolation as Queue Progress. If that component isn't
     * available yet, the ring shows the neutral "no data" state rather than
     * silently falling back to an unrelated overall number. Pages with no
     * 'health_component' (Dashboard, Setup Wizard, Cleanup Launcher) keep
     * the site-wide overall score.
     */
    $hero_health = ARNSMTCLARC_Health_Score_Builder::build();
    $hero_health_subtitle = __('Scan and verify signals', 'arn-smart-cleanup-and-recovery');
    if (!empty($args['health_component'])) {
        $hero_health_score = $hero_health['components'][$args['health_component']]['score'] ?? null;
        $hero_health_label = $hero_health['components'][$args['health_component']]['label'] ?? __('Module Health', 'arn-smart-cleanup-and-recovery');
    } else {
        $hero_health_score = $hero_health['overall'];
        $hero_health_label = __('Site Score', 'arn-smart-cleanup-and-recovery');
    }

    $hero_scan_status = __('Idle', 'arn-smart-cleanup-and-recovery');
    if ($hero_flow['audit_id'] !== '') {
        $hero_scan_status = __('Audited', 'arn-smart-cleanup-and-recovery');
    } elseif ($hero_flow['cleanup_id'] !== '') {
        $hero_scan_status = __('Cleaned', 'arn-smart-cleanup-and-recovery');
    } elseif ($hero_flow['verify_id'] !== '') {
        $hero_scan_status = __('Verified', 'arn-smart-cleanup-and-recovery');
    } elseif ($hero_flow['preview_id'] !== '') {
        $hero_scan_status = __('Preview Ready', 'arn-smart-cleanup-and-recovery');
    } elseif ($hero_has_scan) {
        $hero_scan_status = __('Scanned', 'arn-smart-cleanup-and-recovery');
    }

    $hero_last_scan = $hero_flow['scan_completed_at'] !== '' ? $hero_flow['scan_completed_at'] : '—';
    $hero_cleanup_lock = !empty($hero_flow['cleanup_gate_allowed']) ? __('Unlocked', 'arn-smart-cleanup-and-recovery') : __('Locked', 'arn-smart-cleanup-and-recovery');

    /**
     * Traffic-light banding: 80+ green, 50-79 amber, below 50 red; no scan
     * yet stays neutral gray instead of claiming either a clean or dirty site.
     */
    $hero_ring_color = 'var(--arnsmtclarc-divider)';
    $hero_ring_class = 'is-idle';
    if ($hero_health_score !== null) {
        if ($hero_health_score >= 80) {
            $hero_ring_color = 'var(--arnsmtclarc-success)';
            $hero_ring_class = 'is-good';
        } elseif ($hero_health_score >= 50) {
            $hero_ring_color = 'var(--arnsmtclarc-warning)';
            $hero_ring_class = 'is-warning';
        } else {
            $hero_ring_color = 'var(--arnsmtclarc-error)';
            $hero_ring_class = 'is-critical';
        }
    }
    $hero_ring_style = sprintf(
        'background: conic-gradient(%s 0%% %d%%, var(--arnsmtclarc-divider) %d%% 100%%);',
        $hero_ring_color,
        (int) $hero_health_score,
        (int) $hero_health_score
    );

    /**
     * Queue Progress must be scoped per page, not the single globally-latest
     * job - otherwise a page shows an unrelated module's (or Backup's)
     * progress just because it happened to run most recently. Every batch
     * job is stored with reference_id = its real scope (see
     * Start_Scan_Batch_Command and the run_sync() calls in
     * Request_Preview/Verify/Cleanup/Audit_Command), so a scope-bound page
     * only ever sees its own latest activity. Backup & Restore (scope=null,
     * jobs keyed by backup_id) opts in via 'queue_reference_type' => 'backup'.
     * Pages with neither (Setup Wizard/Tools/Settings) fall
     * back to the global view - they have no single "own" job type.
     */
    if (!empty($args['queue_reference_type'])) {
        $hero_queue_jobs = ARNSMTCLARC_Queue_Repository::latest_by_type($args['queue_reference_type'], 1);
    } elseif ($scope !== null) {
        $hero_queue_jobs = ARNSMTCLARC_Queue_Repository::latest_by_reference($scope, 1);
    } else {
        $hero_queue_jobs = ARNSMTCLARC_Queue_Repository::latest(1);
    }
    $hero_queue_job = !empty($hero_queue_jobs) ? $hero_queue_jobs[0] : null;
    $hero_queue_active = $hero_queue_job && in_array($hero_queue_job['status'], array('pending', 'running'), true);
    /**
     * "Queue Progress" means CURRENT activity - only shows a real percentage
     * while a job is genuinely pending/running; a finished job falls back to
     * Idle with a "last job" note instead of freezing at its final number.
     */
    $hero_queue_progress = $hero_queue_active ? (int) $hero_queue_job['progress'] : 0;
    $hero_queue_status_labels = array(
        'pending'   => __('Pending', 'arn-smart-cleanup-and-recovery'),
        'running'   => __('Running', 'arn-smart-cleanup-and-recovery'),
        'completed' => __('Completed', 'arn-smart-cleanup-and-recovery'),
        'failed'    => __('Failed', 'arn-smart-cleanup-and-recovery'),
        'cancelled' => __('Cancelled', 'arn-smart-cleanup-and-recovery'),
    );
    if ($hero_queue_active) {
        $hero_queue_status = $hero_queue_status_labels[$hero_queue_job['status']] ?? ucfirst($hero_queue_job['status']);
    } elseif ($hero_queue_job) {
        $last_label = $hero_queue_status_labels[$hero_queue_job['status']] ?? ucfirst($hero_queue_job['status']);
        // Relative time only - the Last Scan metric (same row) already shows
        // the absolute timestamp, no need to repeat it here.
        $hero_queue_status = sprintf(
            /* translators: 1: how long ago 2: last job's final status */
            __('Idle · %1$s ago, %2$s', 'arn-smart-cleanup-and-recovery'),
            human_time_diff(strtotime($hero_queue_job['updated_at'])),
            $last_label
        );
    } else {
        $hero_queue_status = __('Idle', 'arn-smart-cleanup-and-recovery');
    }

    /**
     * Reads the current scope's real pipeline state and shows the most
     * advanced stage's real classification: Verify's final risk decision
     * (safe/needs_review/dangerous/protected - what Cleanup itself acts on)
     * if Verify has run, else Preview's safety_classification, else a raw
     * Scan bucket. Only rendered for scope-bound pages - scope=null pages
     * have no scan concept of their own.
     */
    $findings_stage = 'none';
    $findings_items = array();
    $findings_total = 0;
    // get_by_scan() caps at 500 rows for performance - $findings_scan_total
    // keeps the real unlimited count so the render side can say "500 of 838
    // shown" instead of silently implying 500 is everything.
    $findings_scan_total = 0;
    if ($scope !== null) {
        $findings_flow = ARNSMTCLARC_State_Manager::get_flow($scope);
        if (!empty($findings_flow['verify_id'])) {
            $findings_verify = ARNSMTCLARC_Verify_Repository::get($findings_flow['verify_id']);
            $findings_items = isset($findings_verify['items']) && is_array($findings_verify['items']) ? $findings_verify['items'] : array();
            $findings_stage = 'verify';
        } elseif (!empty($findings_flow['preview_id'])) {
            $findings_preview = ARNSMTCLARC_Preview_Repository::get($findings_flow['preview_id']);
            $findings_items = isset($findings_preview['items']) && is_array($findings_preview['items']) ? $findings_preview['items'] : array();
            $findings_stage = 'preview';
        } elseif (!empty($findings_flow['scan_id'])) {
            $findings_rows = ARNSMTCLARC_Result_Repository::get_by_scan($findings_flow['scan_id'], 500);
            $findings_items = ARNSMTCLARC_Result_Repository::normalize_items_for_display($findings_rows);
            $findings_stage = 'scan';
            $findings_scan_total = ARNSMTCLARC_Result_Repository::count_by_scan($findings_flow['scan_id']);
        }
        $findings_total = count($findings_items);
    }
    $findings_stage_labels = array(
        'verify'  => __('Verify — final classification Cleanup will act on', 'arn-smart-cleanup-and-recovery'),
        'preview' => __('Preview — pending Verify', 'arn-smart-cleanup-and-recovery'),
        'scan'    => __('Scan — raw results, not yet previewed', 'arn-smart-cleanup-and-recovery'),
    );
    ?>
    <div class="wrap arnsmtclarc-module" data-arnsmtclarc-scope="<?php echo esc_attr($scope ?? ''); ?>">

        <?php
        $health_score_tooltip = __('Starts at 100. Each finding subtracts points by severity: critical -15, high -8, medium -3 (uncapped), warning up to -30 total, low up to -25 total, info up to -10 total.', 'arn-smart-cleanup-and-recovery');
        ?>
        <section class="arnsmtclarc-hero">
            <div class="arnsmtclarc-hero-top">
                <div class="arnsmtclarc-ring <?php echo esc_attr($hero_ring_class); ?>" style="<?php echo esc_attr($hero_ring_style); ?>" title="<?php echo esc_attr($hero_health_label . ' — ' . $health_score_tooltip . ' ' . $hero_health_subtitle); ?>"><strong data-arnsmtclarc-field="health_score"><?php echo $hero_health_score !== null ? esc_html($hero_health_score) : '—'; ?></strong><small>/100</small></div>
                <div class="arnsmtclarc-hero-title-block">
                    <h1><?php echo esc_html($args['title']); ?></h1>
                    <?php if ($args['description']) : ?>
                        <p class="arnsmtclarc-hero-desc"><?php echo esc_html($args['description']); ?></p>
                    <?php endif; ?>
                </div>
                <?php if (empty($args['hide_hero_scan_button'])) : ?>
                    <button class="arnsmtclarc-btn is-primary" type="button" data-arnsmtclarc-command="run_scan" data-arnsmtclarc-scope="<?php echo esc_attr($hero_scope); ?>"><?php esc_html_e('Run Scan', 'arn-smart-cleanup-and-recovery'); ?></button>
                <?php endif; ?>
            </div>

            <div class="arnsmtclarc-hero-status-row">
                <div class="arnsmtclarc-queue-progress">
                    <span class="arnsmtclarc-queue-label"><?php esc_html_e('Queue Progress', 'arn-smart-cleanup-and-recovery'); ?></span>
                    <div class="arnsmtclarc-progress-track"><span class="arnsmtclarc-progress-bar" style="width:<?php echo (int) $hero_queue_progress; ?>%"></span></div>
                    <strong><?php echo (int) $hero_queue_progress; ?>%</strong>
                    <span class="arnsmtclarc-queue-status"><?php echo esc_html($hero_queue_status); ?></span>
                </div>
                <div class="arnsmtclarc-hero-metric-strip">
                    <div class="arnsmtclarc-hero-metric"><span><?php esc_html_e('Result Items', 'arn-smart-cleanup-and-recovery'); ?></span><strong data-arnsmtclarc-field="result_items"><?php echo esc_html($hero_record_count); ?></strong></div>
                    <div class="arnsmtclarc-hero-metric"><span><?php esc_html_e('Scan Status', 'arn-smart-cleanup-and-recovery'); ?></span><strong data-arnsmtclarc-field="scan_status"><?php echo esc_html($hero_scan_status); ?></strong></div>
                    <div class="arnsmtclarc-hero-metric"><span><?php esc_html_e('Last Scan', 'arn-smart-cleanup-and-recovery'); ?></span><strong data-arnsmtclarc-field="last_scan"><?php echo esc_html($hero_last_scan); ?></strong></div>
                    <div class="arnsmtclarc-hero-metric"><span><?php esc_html_e('Cleanup', 'arn-smart-cleanup-and-recovery'); ?></span><strong data-arnsmtclarc-field="cleanup_lock"><?php echo esc_html($hero_cleanup_lock); ?></strong></div>
                    <div class="arnsmtclarc-hero-metric"><span><?php echo esc_html($hero_health_label); ?></span><strong><?php echo $hero_health_score !== null ? esc_html($hero_health_score) : '—'; ?></strong></div>
                </div>
            </div>
        </section>

        <?php if (!empty($args['before_center'])) : ?>
            <?php call_user_func($args['before_center']); ?>
        <?php endif; ?>

        <!-- Center Card: page-specific identity + real actions, replacing
             the old generic "Action Flow" card - matches arnsmtclarc-old's
             "{Page} Center" section-head pattern. Placed right under the
             Hero (2026-09-15, user correction: every page had this title
             buried below its tabs/content instead of announcing the page
             first) - tabs now render inside this same visual flow, right
             after it. -->
        <section class="arnsmtclarc-card arnsmtclarc-center">
            <div class="arnsmtclarc-section-head">
                <div class="arnsmtclarc-section-title-wrap">
                    <div class="arnsmtclarc-icon-box"><?php arnsmtclarc_icon($args['icon'] ?: 'dashboard'); ?></div>
                    <div>
                        <h2><?php echo esc_html($center_title); ?></h2>
                        <?php if ($center_desc) : ?>
                            <p class="arnsmtclarc-section-desc"><?php echo esc_html($center_desc); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!empty($args['actions'])) : ?>
                    <div class="arnsmtclarc-inline-actions">
                        <?php foreach ($args['actions'] as $action) : ?>
                            <span class="arnsmtclarc-action-slot">
                                <button
                                    type="button"
                                    class="arnsmtclarc-btn <?php echo !empty($action['primary']) ? 'is-primary' : 'is-outline'; ?>"
                                    data-arnsmtclarc-command="<?php echo esc_attr($action['command']); ?>"
                                    <?php echo $scope !== null ? 'data-arnsmtclarc-scope="' . esc_attr($scope) . '" ' : ''; ?>
                                    <?php echo !empty($action['params']) ? 'data-arnsmtclarc-params="' . esc_attr(wp_json_encode($action['params'])) . '" ' : ''; ?>
                                    <?php echo !empty($action['confirm']) ? 'data-arnsmtclarc-confirm="' . esc_attr($action['confirm']) . '" ' : ''; ?>
                                    <?php disabled(!empty($action['disabled'])); ?>
                                ><?php echo esc_html($action['label']); ?></button>
                                <?php if (!empty($action['disabled'])) : ?>
                                    <?php arnsmtclarc_coming_soon_badge(); ?>
                                <?php endif; ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php if (!empty($args['center_extra'])) : ?>
                <div class="arnsmtclarc-card-body">
                    <?php call_user_func($args['center_extra']); ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if (!empty($args['tabs'])) : ?>
            <?php arnsmtclarc_render_module_tabs($args['tabs']); ?>
        <?php endif; ?>

        <?php if ($scope !== null) : ?>
        <!-- Findings Area: real Verify/Preview/Scan results for this page's
             own scope - see the block above the opening <div> for how
             $findings_items/$findings_stage are resolved. -->
        <section class="arnsmtclarc-card arnsmtclarc-findings">
            <?php
            // .arnsmtclarc-section-head always uses justify-content:space-between,
            // so the icon+title must be wrapped together in one
            // .arnsmtclarc-section-title-wrap flex item (as Center/Operation
            // Flow do) - as two separate flex items they'd get pushed to
            // opposite ends.
            ?>
            <div class="arnsmtclarc-section-head">
                <div class="arnsmtclarc-section-title-wrap">
                    <div class="arnsmtclarc-icon-box"><?php arnsmtclarc_icon('reports'); ?></div>
                    <div>
                        <h2><?php esc_html_e('Findings', 'arn-smart-cleanup-and-recovery'); ?></h2>
                    <?php if ($findings_total > 0) : ?>
                        <p class="arnsmtclarc-section-desc"><?php
                            if ($findings_scan_total > $findings_total) {
                                echo esc_html(sprintf(
                                    /* translators: 1: shown count, 2: real total count, 3: pipeline stage description */
                                    __('Showing %1$d of %2$d item(s) — %3$s', 'arn-smart-cleanup-and-recovery'),
                                    $findings_total,
                                    $findings_scan_total,
                                    $findings_stage_labels[$findings_stage] ?? ''
                                ));
                            } else {
                                echo esc_html(sprintf(
                                    /* translators: 1: item count, 2: pipeline stage description */
                                    __('%1$d item(s) — %2$s', 'arn-smart-cleanup-and-recovery'),
                                    $findings_total,
                                    $findings_stage_labels[$findings_stage] ?? ''
                                ));
                            }
                        ?></p>
                    <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="arnsmtclarc-card-body">
                <div class="arnsmtclarc-findings-body" data-arnsmtclarc-field="findings">
                    <?php if (empty($findings_items)) : ?>
                        <?php
                        // Real "tara" action lives only in Operation Flow's CTA - this panel
                        // just shows a neutral note, not a duplicate instruction.
                        ?>
                        <div class="arnsmtclarc-empty-state">
                            <strong><?php esc_html_e('No findings yet', 'arn-smart-cleanup-and-recovery'); ?></strong>
                            <span><?php esc_html_e('Findings will appear here once a scan for this module completes.', 'arn-smart-cleanup-and-recovery'); ?></span>
                        </div>
                    <?php else :
                        $findings_groups = arnsmtclarc_findings_groups($findings_stage, $findings_items);
                        // Segmented bar + legend summarize the same $findings_groups data the
                        // accordion below uses - in addition to it, not instead of it.
                        $findings_group_totals = array();
                        foreach ($findings_groups as $findings_group_key => $findings_group_for_total) {
                            $group_total = 0;
                            foreach ($findings_group_for_total['categories'] as $findings_category_items_for_total) {
                                $group_total += count($findings_category_items_for_total);
                            }
                            $findings_group_totals[$findings_group_key] = $group_total;
                        }
                        ?>
                        <?php if ($findings_total > 0) : ?>
                            <div class="arnsmtclarc-segmented-bar">
                                <?php foreach ($findings_groups as $findings_group_key => $findings_group_for_bar) :
                                    $segment_total = $findings_group_totals[$findings_group_key] ?? 0;
                                    if ($segment_total <= 0) { continue; }
                                    $segment_pct = ($segment_total / $findings_total) * 100;
                                    ?>
                                    <span class="arnsmtclarc-segment is-<?php echo esc_attr($findings_group_for_bar['class']); ?>" style="width:<?php echo esc_attr(round($segment_pct, 2)); ?>%" title="<?php echo esc_attr($findings_group_for_bar['label'] . ': ' . $segment_total); ?>"></span>
                                <?php endforeach; ?>
                            </div>
                            <div class="arnsmtclarc-segmented-legend">
                                <?php foreach ($findings_groups as $findings_group_key => $findings_group_for_legend) :
                                    $legend_total = $findings_group_totals[$findings_group_key] ?? 0;
                                    if ($legend_total <= 0) { continue; }
                                    ?>
                                    <span class="arnsmtclarc-legend-item"><span class="arnsmtclarc-legend-dot is-<?php echo esc_attr($findings_group_for_legend['class']); ?>"></span><?php echo esc_html($findings_group_for_legend['label']); ?> <strong><?php echo esc_html($legend_total); ?></strong></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php foreach ($findings_groups as $findings_group) :
                            // Groups that need attention (error/warning) open by
                            // default; a clean site's "safe"/"protected" groups
                            // stay collapsed - real data all reachable (every
                            // item is here, nothing is truncated away), just not
                            // dumped as one unfiltered wall on page load.
                            $findings_group_open = in_array($findings_group['class'], array('error', 'warning'), true);
                            $findings_group_total = 0;
                            foreach ($findings_group['categories'] as $findings_category_items) { $findings_group_total += count($findings_category_items); }
                            ?>
                            <details class="arnsmtclarc-collapse arnsmtclarc-findings-group arnsmtclarc-accent-<?php echo esc_attr($findings_group['class']); ?>" <?php echo $findings_group_open ? 'open' : ''; ?>>
                                <summary class="arnsmtclarc-section-head">
                                    <span>
                                        <span class="arnsmtclarc-badge arnsmtclarc-badge-<?php echo esc_attr($findings_group['class']); ?>"><?php echo esc_html($findings_group['label']); ?></span>
                                        <strong class="arnsmtclarc-findings-count"><?php echo esc_html($findings_group_total); ?></strong>
                                    </span>
                                </summary>
                                <?php foreach ($findings_group['categories'] as $findings_category_label => $findings_category_items) : ?>
                                    <details class="arnsmtclarc-collapse arnsmtclarc-findings-category">
                                        <summary class="arnsmtclarc-section-head">
                                            <span>
                                                <?php echo esc_html($findings_category_label); ?>
                                                <strong class="arnsmtclarc-findings-count"><?php echo esc_html(count($findings_category_items)); ?></strong>
                                            </span>
                                        </summary>
                                        <ul class="arnsmtclarc-detail-list">
                                            <?php foreach ($findings_category_items as $finding_item) :
                                                $finding_meta = array_filter(array(
                                                    $finding_item['item_type'] ?? '',
                                                    !empty($finding_item['post_id']) ? 'ID ' . $finding_item['post_id'] : '',
                                                    $finding_item['option_name'] ?? '',
                                                    $finding_item['path'] ?? '',
                                                ));
                                                ?>
                                                <li>
                                                    <div>
                                                        <strong><?php echo esc_html($finding_item['title'] ?? ($finding_item['label'] ?? __('Detected item', 'arn-smart-cleanup-and-recovery'))); ?></strong>
                                                        <span><?php echo esc_html($finding_item['description'] ?? ($finding_item['review_reason'] ?? '')); ?></span>
                                                        <?php if (!empty($finding_meta)) : ?>
                                                            <small><?php echo esc_html(implode(' · ', $finding_meta)); ?></small>
                                                        <?php endif; ?>
                                                    </div>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </details>
                                <?php endforeach; ?>
                            </details>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php if (!empty($args['extra_render'])) : ?>
            <?php call_user_func($args['extra_render']); ?>
        <?php endif; ?>

    </div><!-- .arnsmtclarc-module -->
    <?php
}

/**
 * $tabs: slug => ['label' => string, 'render' => callable, 'actions' => ?callable]
 * 'actions' is optional - a tab can render short controls (a filter strip,
 * a single refresh/generate button) into the same row as the tab pills
 * instead of spending a full line inside the panel body for them. Only the
 * ACTIVE tab's 'actions' callback runs.
 */
function arnsmtclarc_render_module_tabs(array $tabs) {
    $slugs = array_keys($tabs);
    $requested = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selection
    $active = in_array($requested, $slugs, true) ? $requested : $slugs[0];

    $base_url = remove_query_arg('tab');
    ?>
    <div class="arnsmtclarc-tabs-row">
        <nav class="arnsmtclarc-tabs">
            <?php foreach ($tabs as $slug => $tab) : ?>
                <a
                    class="arnsmtclarc-tab<?php echo $slug === $active ? ' is-active' : ''; ?>"
                    href="<?php echo esc_url(add_query_arg('tab', $slug, $base_url)); ?>"
                ><?php echo esc_html($tab['label']); ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if (!empty($tabs[$active]['actions'])) : ?>
            <div class="arnsmtclarc-tabs-actions">
                <?php call_user_func($tabs[$active]['actions']); ?>
            </div>
        <?php endif; ?>
    </div>

    <section class="arnsmtclarc-card arnsmtclarc-tab-panel">
        <div class="arnsmtclarc-card-body">
            <?php call_user_func($tabs[$active]['render']); ?>
        </div>
    </section>
    <?php
}

function arnsmtclarc_coming_soon_badge() {
    ?>
    <span class="arnsmtclarc-badge arnsmtclarc-badge-warning arnsmtclarc-coming-soon"><?php esc_html_e('Coming Soon', 'arn-smart-cleanup-and-recovery'); ?></span>
    <?php
}

/**
 * Reuses the SAME markup as dashboard.php's Quick Actions/Module Status
 * cards (`.arnsmtclarc-module-card .arnsmtclarc-module-card-centered` +
 * inline `border-top:3px solid var(--arnsmtclarc-{tone})` +
 * `.arnsmtclarc-module-card-content` + `.arnsmtclarc-icon-box.is-{tone}` +
 * `h3.arnsmtclarc-module-title`) rather than a separate CSS class - keeps
 * every "icon + big number" card in the plugin visually identical.
 *
 * @param string      $icon  Icon slug.
 * @param string      $tone  'success'|'warning'|'error'|'info'|'primary'|'muted'.
 * @param string      $value Big value text (already formatted).
 * @param string      $label Small label under the icon.
 * @param string|null $sub   Optional small caption below the value.
 */
function arnsmtclarc_render_icon_stat_card($icon, $tone, $value, $label, $sub = null) {
    $tone = sanitize_key($tone);
    ?>
    <div class="arnsmtclarc-module-card arnsmtclarc-module-card-centered arnsmtclarc-border-top-<?php echo esc_attr($tone); ?>">
        <div class="arnsmtclarc-module-card-content">
            <div class="arnsmtclarc-icon-box<?php echo $tone !== 'primary' ? ' is-' . esc_attr($tone) : ''; ?>"><?php arnsmtclarc_icon($icon); ?></div>
            <h3 class="arnsmtclarc-module-title"><?php echo esc_html($label); ?></h3>
            <div class="arnsmtclarc-module-foot"><strong><?php echo esc_html($value); ?></strong></div>
            <?php if ($sub !== null && $sub !== '') : ?>
                <p class="arnsmtclarc-module-desc"><?php echo esc_html($sub); ?></p>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

/**
 * Shared icon+left-accent+optional-badge row - used by Setup Wizard's
 * Ecosystem tab and by `arnsmtclarc_render_advisor_block()` (the one advisor
 * render function shared by Media/Ecosystem/Store/Policy/Runtime/Results),
 * so a change here applies everywhere at once.
 *
 * @param string      $icon  Icon slug.
 * @param string      $tone  'success'|'warning'|'error'|'info'|'primary'|'muted'.
 * @param string      $title Main line (bold).
 * @param string|null $sub   Optional small caption under the title.
 * @param string|null $badge Optional right-aligned badge text (status pill).
 */
function arnsmtclarc_render_accent_row($icon, $tone, $title, $sub = null, $badge = null) {
    $tone = sanitize_key($tone);
    ?>
    <div class="arnsmtclarc-accent-<?php echo esc_attr($tone); ?> arnsmtclarc-accent-row">
        <div class="arnsmtclarc-accent-row-main">
            <div class="arnsmtclarc-icon-box is-30<?php echo $tone !== 'primary' ? ' is-' . esc_attr($tone) : ''; ?>"><?php arnsmtclarc_icon($icon); ?></div>
            <div class="arnsmtclarc-accent-row-text">
                <strong><?php echo esc_html($title); ?></strong>
                <?php if ($sub !== null && $sub !== '') : ?><small><?php echo esc_html($sub); ?></small><?php endif; ?>
            </div>
        </div>
        <?php if ($badge !== null && $badge !== '') : ?>
            <span class="arnsmtclarc-badge arnsmtclarc-badge-<?php echo esc_attr($tone); ?>"><?php echo esc_html($badge); ?></span>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Decorative only - a missing icon slug renders nothing rather than a
 * broken image. Icons are presentation, not a functional dependency, so
 * this doesn't fall under the "no silent class_exists() skip" rule.
 */
function arnsmtclarc_icon($slug, $alt = '') {
    $slug = sanitize_file_name($slug);
    $path = ARNSMTCLARC_PATH . 'assets/svg/' . $slug . '.svg';

    if (!file_exists($path)) {
        return;
    }

    echo '<img class="arnsmtclarc-icon" src="' . esc_url(ARNSMTCLARC_URL . 'assets/svg/' . $slug . '.svg') . '" alt="' . esc_attr($alt) . '">';
}
