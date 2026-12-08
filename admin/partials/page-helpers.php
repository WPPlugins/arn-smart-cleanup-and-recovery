<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Render helpers of the Dashboard and Setup Wizard pages. Admin_Router loads
 * this file once (require_once) with the other partials, so a page template
 * that is rendered more than once in a request never declares them again.
 */

// Half-circle SVG gauge. $trend must only be 'up'/'down'/'flat' when
// Health_Score_Builder::get_trend() has a real prior data point, otherwise
// null - never draw a fabricated arrow.
function arnsmtclarc_render_gauge($score, $tone, $trend = null, $size = 88) {
    $score = $score === null ? 0 : max(0, min(100, (int) $score));
    $radius = 45;
    $circumference = M_PI * $radius;
    $offset = $circumference * (1 - ($score / 100));
    $trend_labels = array(
        'up'   => array('symbol' => '↑', 'class' => 'is-success', 'title' => __('Improved since the last real change', 'arn-smart-cleanup-and-recovery')),
        'down' => array('symbol' => '↓', 'class' => 'is-error', 'title' => __('Dropped since the last real change', 'arn-smart-cleanup-and-recovery')),
        'flat' => array('symbol' => '→', 'class' => 'is-muted', 'title' => __('Unchanged since the last real change', 'arn-smart-cleanup-and-recovery')),
    );
    ?>
    <div class="arnsmtclarc-gauge-wrap arnsmtclarc-gauge-<?php echo esc_attr($tone); ?>">
        <svg viewBox="0 0 100 58" width="<?php echo (int) $size; ?>" height="<?php echo (int) ($size * 0.58); ?>" class="arnsmtclarc-gauge">
            <path d="M 5 50 A 45 45 0 0 1 95 50" fill="none" stroke="var(--arnsmtclarc-divider)" stroke-width="9" stroke-linecap="round" />
            <path d="M 5 50 A 45 45 0 0 1 95 50" fill="none" stroke="var(--arnsmtclarc-<?php echo esc_attr($tone); ?>)" stroke-width="9" stroke-linecap="round"
                  stroke-dasharray="<?php echo esc_attr(round($circumference, 2)); ?>"
                  stroke-dashoffset="<?php echo esc_attr(round($offset, 2)); ?>" />
        </svg>
        <div class="arnsmtclarc-gauge-value">
            <strong><?php echo esc_html($score); ?></strong>
            <?php if ($trend !== null && isset($trend_labels[$trend])) : ?>
                <span class="arnsmtclarc-gauge-trend <?php echo esc_attr($trend_labels[$trend]['class']); ?>" title="<?php echo esc_attr($trend_labels[$trend]['title']); ?>"><?php echo esc_html($trend_labels[$trend]['symbol']); ?></span>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

/**
 * $columns lays the decision list out in a arnsmtclarc-grid-N grid (default
 * null keeps a single column). This is the one shared advisor render point
 * used by Ecosystem/Policy/Runtime/Results - changing it here
 * changes it everywhere.
 */
function arnsmtclarc_render_advisor_block(array $advice, $columns = null) {
    if (empty($advice)) {
        return;
    }
    $list_class = 'arnsmtclarc-grid arnsmtclarc-grid-' . (int) ($columns ?: 1);
    ?>
    <div class="arnsmtclarc-alert arnsmtclarc-alert-info arnsmtclarc-mt-16">
        <span><strong><?php echo esc_html($advice['title'] ?? ''); ?>:</strong> <?php echo esc_html($advice['summary'] ?? ''); ?></span>
    </div>
    <?php if (!empty($advice['decisions'])) : ?>
        <div class="<?php echo esc_attr($list_class); ?> arnsmtclarc-mt-8">
            <?php foreach ((array) $advice['decisions'] as $decision) : ?>
                <?php arnsmtclarc_render_accent_row('maintenance', 'info', $decision); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php
}

/**
 * @param string   $current Current step slug.
 * @param string[] $steps   Ordered step slugs.
 */
function arnsmtclarc_render_wizard_nav($current, array $steps) {
    $index = array_search($current, $steps, true);
    $prev = $index > 0 ? $steps[$index - 1] : null;
    $next = ($index !== false && $index < count($steps) - 1) ? $steps[$index + 1] : null;
    $base = remove_query_arg('tab');
    ?>
    <div class="arnsmtclarc-inline-actions arnsmtclarc-mt-20 arnsmtclarc-justify-between">
        <div>
            <?php if ($prev) : ?>
                <a class="arnsmtclarc-btn is-outline" href="<?php echo esc_url(add_query_arg('tab', $prev, $base)); ?>">&larr; <?php esc_html_e('Back', 'arn-smart-cleanup-and-recovery'); ?></a>
            <?php endif; ?>
        </div>
        <div>
            <?php if ($next) : ?>
                <a class="arnsmtclarc-btn is-primary" href="<?php echo esc_url(add_query_arg('tab', $next, $base)); ?>"><?php esc_html_e('Next', 'arn-smart-cleanup-and-recovery'); ?> &rarr;</a>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

/**
 * Shared profile render (stat cards + badge lists) used by both the Results
 * step's live preview and Finish Setup's confirmed profile - keeps the two
 * displays visually identical without duplicating markup.
 */
function arnsmtclarc_render_profile_summary(array $profile) {
    if (empty($profile)) {
        ?>
        <div class="arnsmtclarc-empty-state">
            <strong><?php esc_html_e('No profile data yet.', 'arn-smart-cleanup-and-recovery'); ?></strong>
        </div>
        <?php
        return;
    }

    $label = static function ($value) {
        return str_replace('_', ' ', ucfirst((string) $value));
    };
    $active_layers = array_map($label, (array) ($profile['active_layers'] ?? array()));
    $disabled_layers = array_map($label, (array) ($profile['disabled_layers'] ?? array()));
    $protected_data = array_map($label, (array) ($profile['protected_data'] ?? array()));
    $risk_tone = array('low' => 'success', 'medium' => 'warning', 'high' => 'error');
    $risk_level_key = strtolower((string) ($profile['risk_level'] ?? ''));
    ?>
    <div class="arnsmtclarc-grid arnsmtclarc-grid-4">
        <?php arnsmtclarc_render_icon_stat_card('dashboard', 'info', ucfirst($profile['site_type'] ?? '-'), __('Site Type', 'arn-smart-cleanup-and-recovery')); ?>
        <?php arnsmtclarc_render_icon_stat_card('diagnostics', $risk_tone[$risk_level_key] ?? 'info', ucfirst($profile['risk_level'] ?? '-'), __('Risk Level', 'arn-smart-cleanup-and-recovery'), isset($profile['risk_score']) ? ((int) $profile['risk_score'] . '/100') : null); ?>
        <?php arnsmtclarc_render_icon_stat_card('automation', 'info', str_replace('_', ' ', $profile['batch_profile'] ?? '-'), __('Batch Profile', 'arn-smart-cleanup-and-recovery')); ?>
        <?php arnsmtclarc_render_icon_stat_card('settings', 'success', count($active_layers), __('Active Layers', 'arn-smart-cleanup-and-recovery')); ?>
    </div>
    <div class="arnsmtclarc-grid arnsmtclarc-grid-2">
        <div class="arnsmtclarc-record-panel">
            <div class="arnsmtclarc-record-head"><strong><?php esc_html_e('Active Layers', 'arn-smart-cleanup-and-recovery'); ?></strong></div>
            <div class="arnsmtclarc-inline-actions">
                <?php if (empty($active_layers)) : ?>
                    <span class="arnsmtclarc-badge arnsmtclarc-badge-muted"><?php esc_html_e('None', 'arn-smart-cleanup-and-recovery'); ?></span>
                <?php else : foreach ($active_layers as $layer_label) : ?>
                    <span class="arnsmtclarc-badge arnsmtclarc-badge-success"><?php echo esc_html($layer_label); ?></span>
                <?php endforeach; endif; ?>
            </div>
        </div>
        <div class="arnsmtclarc-record-panel">
            <div class="arnsmtclarc-record-head"><strong><?php esc_html_e('Protected Data', 'arn-smart-cleanup-and-recovery'); ?></strong></div>
            <div class="arnsmtclarc-inline-actions">
                <?php if (empty($protected_data)) : ?>
                    <span class="arnsmtclarc-badge arnsmtclarc-badge-muted"><?php esc_html_e('None', 'arn-smart-cleanup-and-recovery'); ?></span>
                <?php else : foreach ($protected_data as $protected_label) : ?>
                    <span class="arnsmtclarc-badge arnsmtclarc-badge-muted"><?php echo esc_html($protected_label); ?></span>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>
    <?php if (!empty($disabled_layers)) : ?>
        <div class="arnsmtclarc-alert arnsmtclarc-alert-warning arnsmtclarc-mt-16">
            <span><strong><?php esc_html_e('Disabled layers:', 'arn-smart-cleanup-and-recovery'); ?></strong> <?php echo esc_html(implode(', ', $disabled_layers)); ?></span>
        </div>
    <?php endif; ?>
    <?php
}
