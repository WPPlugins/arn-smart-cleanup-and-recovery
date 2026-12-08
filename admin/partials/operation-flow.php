<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The 5 steps map directly onto fields ARNSMTCLARC_State_Manager::get_flow($scope)
 * tracks (scan_id, preview_id, verify_id, cleanup_id, audit_id).
 *
 * Pipeline order is Scan -> Preview -> Verify -> Cleanup -> Audit: Verify
 * (dependency/relation/risk checks, decides whether Cleanup is allowed) runs
 * BEFORE Cleanup, matching "verify, then clean up". Cleanup takes the
 * database backup ("Backup before cleanup") and the Safety Snapshot before it
 * deletes anything. Audit (a post-cleanup results/health check) runs
 * automatically right after Cleanup finishes.
 */
function arnsmtclarc_render_operation_flow($scope, $record_count = 0, $title = '') {
    $scope = ARNSMTCLARC_Scope_Registry::normalize($scope);
    $flow = ARNSMTCLARC_State_Manager::get_flow($scope);

    $scan_done = !empty($flow['scan_completed']) || $flow['scan_id'] !== '';
    $preview_id = (string) $flow['preview_id'];
    $verify_id = (string) $flow['verify_id'];
    $cleanup_id = (string) $flow['cleanup_id'];
    $audit_id = (string) $flow['audit_id'];
    $gate_allowed = !empty($flow['cleanup_gate_allowed']);

    $can_preview = $scan_done && (int) $record_count > 0 && $cleanup_id === '';
    $can_verify_stage = $preview_id !== '' && $cleanup_id === '';
    $can_cleanup = $verify_id !== '' && $gate_allowed && $cleanup_id === '';
    $can_audit = $cleanup_id !== '' && $audit_id === '';

    $steps = array(
        'scan' => array('label' => __('Scan', 'arn-smart-cleanup-and-recovery'), 'state' => $scan_done ? 'done' : 'active', 'num' => $scan_done ? '✓' : '1'),
        'review' => array('label' => __('Review + Preview', 'arn-smart-cleanup-and-recovery'), 'state' => $preview_id !== '' ? 'done' : ($can_preview ? 'active' : 'locked'), 'num' => $preview_id !== '' ? '✓' : '2'),
        'verify' => array('label' => __('Verify', 'arn-smart-cleanup-and-recovery'), 'state' => $verify_id !== '' ? 'done' : ($can_verify_stage ? 'active' : 'locked'), 'num' => $verify_id !== '' ? '✓' : '3'),
        'cleanup' => array('label' => __('Cleanup', 'arn-smart-cleanup-and-recovery'), 'state' => $cleanup_id !== '' ? 'done' : ($can_cleanup ? 'active' : 'locked'), 'num' => $cleanup_id !== '' ? '✓' : '4'),
        'audit' => array('label' => __('Audit', 'arn-smart-cleanup-and-recovery'), 'state' => $audit_id !== '' ? 'done' : ($can_audit ? 'active' : 'locked'), 'num' => $audit_id !== '' ? '✓' : '5'),
    );
    ?>
    <section class="arnsmtclarc-card arnsmtclarc-operation-flow" data-arnsmtclarc-scope="<?php echo esc_attr($scope); ?>">
        <div class="arnsmtclarc-section-head">
            <div class="arnsmtclarc-section-title-wrap">
                <div class="arnsmtclarc-icon-box"><?php arnsmtclarc_icon('universal-cleanup'); ?></div>
                <h2><?php echo esc_html($title ?: __('Operation Flow', 'arn-smart-cleanup-and-recovery')); ?></h2>
            </div>
            <span class="arnsmtclarc-badge arnsmtclarc-badge-muted"><?php echo esc_html(sprintf(
                /* translators: %d: number of records in scope */
                __('%d records', 'arn-smart-cleanup-and-recovery'),
                (int) $record_count
            )); ?></span>
        </div>
        <div class="arnsmtclarc-card-body">
            <?php if (!$scan_done) : ?>
                <?php
                // No scan yet: single CTA instead of the full 5-step stepper (which
                // renders once a real scan exists, in the else branch below).
                ?>
                <div class="arnsmtclarc-empty-state arnsmtclarc-p-22">
                    <div>
                        <strong><?php esc_html_e('Ready to start', 'arn-smart-cleanup-and-recovery'); ?></strong>
                        <span><?php esc_html_e('Run your first scan to populate this pipeline - Preview, Verify, Cleanup and Audit unlock automatically as you go.', 'arn-smart-cleanup-and-recovery'); ?></span>
                    </div>
                </div>
                <button class="arnsmtclarc-btn is-primary arnsmtclarc-mt-12" type="button" data-arnsmtclarc-command="run_scan" data-arnsmtclarc-scope="<?php echo esc_attr($scope); ?>"><?php esc_html_e('Run First Scan', 'arn-smart-cleanup-and-recovery'); ?></button>
            <?php else : ?>
                <div class="arnsmtclarc-flow-steps">
                    <?php foreach ($steps as $step) : ?>
                        <div class="arnsmtclarc-flow-step is-<?php echo esc_attr($step['state']); ?>">
                            <span class="arnsmtclarc-flow-num"><?php echo esc_html($step['num']); ?></span>
                            <?php echo esc_html($step['label']); ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($cleanup_id !== '' && $audit_id === '' && !$can_audit) : ?>
                    <div class="arnsmtclarc-alert arnsmtclarc-alert-info">
                        <span><?php esc_html_e('Audit runs automatically right after Cleanup. If it has not appeared yet, refresh this page.', 'arn-smart-cleanup-and-recovery'); ?></span>
                    </div>
                <?php endif; ?>

                <div class="arnsmtclarc-flow-stage-grid">
                    <article class="arnsmtclarc-flow-stage is-done">
                        <strong><?php esc_html_e('Scan', 'arn-smart-cleanup-and-recovery'); ?></strong>
                        <p><?php esc_html_e('Scan completed and Result Store is ready.', 'arn-smart-cleanup-and-recovery'); ?></p>
                        <button class="arnsmtclarc-btn is-outline" type="button" data-arnsmtclarc-command="run_scan" data-arnsmtclarc-scope="<?php echo esc_attr($scope); ?>"><?php esc_html_e('Run Scan', 'arn-smart-cleanup-and-recovery'); ?></button>
                    </article>
                    <article class="arnsmtclarc-flow-stage is-<?php echo esc_attr($steps['review']['state']); ?>">
                        <strong><?php esc_html_e('Review + Preview', 'arn-smart-cleanup-and-recovery'); ?></strong>
                        <p><?php echo esc_html(sprintf(
                            /* translators: %d: number of scoped records */
                            __('%d scoped records will be converted into a dry-run preview.', 'arn-smart-cleanup-and-recovery'),
                            (int) $record_count
                        )); ?></p>
                        <button class="arnsmtclarc-btn is-outline" type="button" data-arnsmtclarc-command="request_preview" data-arnsmtclarc-scope="<?php echo esc_attr($scope); ?>"><?php echo $preview_id !== '' ? esc_html__('Rebuild Preview', 'arn-smart-cleanup-and-recovery') : esc_html__('Create Preview', 'arn-smart-cleanup-and-recovery'); ?></button>
                    </article>
                    <article class="arnsmtclarc-flow-stage is-<?php echo esc_attr($steps['verify']['state']); ?>">
                        <strong><?php esc_html_e('Verify', 'arn-smart-cleanup-and-recovery'); ?></strong>
                        <p><?php esc_html_e('Dependency, registry and relation checks run here. Approving Verify unlocks Cleanup.', 'arn-smart-cleanup-and-recovery'); ?></p>
                        <button class="arnsmtclarc-btn is-outline" type="button" data-arnsmtclarc-command="run_verify" data-arnsmtclarc-scope="<?php echo esc_attr($scope); ?>" <?php disabled($preview_id === ''); ?>><?php echo $verify_id !== '' ? esc_html__('Re-run Verify', 'arn-smart-cleanup-and-recovery') : esc_html__('Run Verify', 'arn-smart-cleanup-and-recovery'); ?></button>
                    </article>
                    <article class="arnsmtclarc-flow-stage is-<?php echo esc_attr($steps['cleanup']['state']); ?>">
                        <strong><?php esc_html_e('Cleanup', 'arn-smart-cleanup-and-recovery'); ?></strong>
                        <p><?php esc_html_e('Verified-safe items only. A Safety Snapshot is taken first, and a database backup too while "Backup before cleanup" is on (Backup & Restore > Storage & Retention).', 'arn-smart-cleanup-and-recovery'); ?></p>
                        <button class="arnsmtclarc-btn is-outline" type="button" data-arnsmtclarc-command="run_cleanup" data-arnsmtclarc-scope="<?php echo esc_attr($scope); ?>" data-arnsmtclarc-confirm="<?php esc_attr_e('This will permanently delete the items Verify approved as safe (a Safety Snapshot is created automatically first). Continue?', 'arn-smart-cleanup-and-recovery'); ?>" <?php disabled(!$can_cleanup); ?>><?php esc_html_e('Confirm Cleanup', 'arn-smart-cleanup-and-recovery'); ?></button>
                        <?php if ($verify_id !== '' && !$gate_allowed && $cleanup_id === '') : ?>
                            <span class="arnsmtclarc-hint"><?php esc_html_e('Verify did not approve automatic cleanup for this scope - items need manual review.', 'arn-smart-cleanup-and-recovery'); ?></span>
                        <?php endif; ?>
                    </article>
                    <article class="arnsmtclarc-flow-stage is-<?php echo esc_attr($steps['audit']['state']); ?>">
                        <strong><?php esc_html_e('Audit', 'arn-smart-cleanup-and-recovery'); ?></strong>
                        <p><?php esc_html_e('Runs automatically right after Cleanup and confirms the final state and site health.', 'arn-smart-cleanup-and-recovery'); ?></p>
                        <button class="arnsmtclarc-btn is-outline" type="button" data-arnsmtclarc-command="run_audit" data-arnsmtclarc-scope="<?php echo esc_attr($scope); ?>" <?php disabled($cleanup_id === ''); ?>><?php echo $audit_id !== '' ? esc_html__('Re-run Audit', 'arn-smart-cleanup-and-recovery') : esc_html__('Run Audit', 'arn-smart-cleanup-and-recovery'); ?></button>
                    </article>
                </div>
            <?php endif; ?>
        </div>
    </section>
    <?php
}
