<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * A composite Health Score across several real sub-systems (database/
 * cleanup, runtime, backup, security), built ONLY from
 * data this codebase already computes and stores - no new scanning, no
 * invented numbers:
 * - cleanup: the severity-weighted formula the Hero uses, applied to the
 *   latest stored scan (Result_Repository) - cheap, no live re-scan.
 * - backup: ARNSMTCLARC_Backup_Health_Analyzer::analyze() - already real,
 *   already tested (Backup & Restore's own Health Score stat card).
 * - security: derived from ARNSMTCLARC_Hardening_Auditor::audit()'s real
 *   pass/warning/fail counts.
 * - runtime: derived from ARNSMTCLARC_Runtime_Health::report()'s real
 *   boolean checks (schema present, state shape correct, asset/module/
 *   cleanup guards active).
 *
 * A component only appears when real data exists for it (no scan yet
 * means that component is simply absent,
 * not faked as some default number) - the overall score averages whatever
 * components are actually available.
 */
class ARNSMTCLARC_Health_Score_Builder {

    const CACHE_KEY = 'arnsmtclarc_health_score_cache';
    const HISTORY_OPTION = 'arnsmtclarc_health_score_history';
    const HISTORY_LIMIT = 20;

    /**
     * This composite is now computed on the Hero of every single admin
     * page (module-shell.php runs on every page load) - Backup_Health_Analyzer
     * alone re-verifies up to 10 recent backups and Runtime_Health checks
     * 17 tables, so recomputing on every navigation would add real, needless
     * latency. Cached briefly (60s) as a safety net, but State_Manager's
     * mark_scan_completed()/update_flow() (every scan/preview/verify/
     * cleanup/audit) proactively call invalidate_cache() - so in practice
     * the number you see right after a Run Scan/Cleanup is never stale, the
     * 60s window only covers signals this class reads but nothing directly
     * invalidates (a new backup, a re-run hardening audit).
     */
    public static function build() {
        $cached = get_transient(self::CACHE_KEY);
        if (is_array($cached) && isset($cached['overall']) && isset($cached['components'])) {
            return $cached;
        }

        $result = self::compute();
        set_transient(self::CACHE_KEY, $result, MINUTE_IN_SECONDS);
        self::record_snapshot($result);

        return $result;
    }

    public static function invalidate_cache() {
        delete_transient(self::CACHE_KEY);
    }

    private static function record_snapshot(array $result) {
        $history = get_option(self::HISTORY_OPTION, array());
        if (!is_array($history)) {
            $history = array();
        }

        $component_scores = array();
        foreach ($result['components'] as $key => $component) {
            $component_scores[$key] = (int) $component['score'];
        }

        $last = end($history);
        if ($last !== false && isset($last['components']) && $last['components'] === $component_scores) {
            return;
        }

        $history[] = array(
            'captured_at' => current_time('mysql'),
            'overall'     => $result['overall'],
            'components'  => $component_scores,
        );

        if (count($history) > self::HISTORY_LIMIT) {
            $history = array_slice($history, -self::HISTORY_LIMIT);
        }

        update_option(self::HISTORY_OPTION, $history, false);
    }

    /**
     * 'up' (score improved since the last real change), 'down' (got worse),
     * 'flat' (recorded again at the same value), or null - null means there
     * is no real second data point YET for this component (first scan ever,
     * or a component that just started existing) - shown as "first check" rather than a guessed arrow.
     */
    public static function get_trend($component_key) {
        $result = self::get_trend_delta($component_key);
        return $result === null ? null : $result['direction'];
    }

    /**
     * Returns both direction and the real numeric delta (e.g. "+5"), from
     * the same real history. `$component_key === 'overall'` is special -
     * reads the snapshot's top-level `overall` field, not the `components`
     * sub-array. get_trend() is a thin wrapper around this for gauges that
     * only need direction.
     */
    public static function get_trend_delta($component_key) {
        $history = get_option(self::HISTORY_OPTION, array());
        if (!is_array($history) || count($history) < 2) {
            return null;
        }

        $seen = array();
        for ($i = count($history) - 1; $i >= 0; $i--) {
            $value = $component_key === 'overall'
                ? ($history[$i]['overall'] ?? null)
                : ($history[$i]['components'][$component_key] ?? null);
            if ($value !== null) {
                $seen[] = (int) $value;
                if (count($seen) === 2) {
                    break;
                }
            }
        }

        if (count($seen) < 2) {
            return null;
        }

        $delta = $seen[0] - $seen[1];
        $direction = $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'flat');

        return array('direction' => $direction, 'delta' => abs($delta));
    }

    private static function compute() {
        $components = array();

        $cleanup_score = self::scope_severity_score(ARNSMTCLARC_Scope_Registry::ALL);
        if ($cleanup_score !== null) {
            $components['cleanup'] = array('label' => __('Cleanup & Scan', 'arn-smart-cleanup-and-recovery'), 'score' => $cleanup_score);
        }

        $components['backup'] = array('label' => __('Backup', 'arn-smart-cleanup-and-recovery'), 'score' => self::backup_score());
        $components['security'] = array('label' => __('Security & Hardening', 'arn-smart-cleanup-and-recovery'), 'score' => self::hardening_score());
        $components['runtime'] = array('label' => __('Runtime', 'arn-smart-cleanup-and-recovery'), 'score' => self::runtime_score());

        $scores = array_column($components, 'score');
        $overall = !empty($scores) ? (int) round(array_sum($scores) / count($scores)) : null;

        return array(
            'overall' => $overall,
            'components' => $components,
        );
    }

    /**
     * 100, minus real points per real severity found in that scope's latest
     * stored scan. null (not 0) when the scope has never been scanned -
     * "unknown" is not "perfect" and is not "failing".
     *
     * 'critical'/'high'/'medium' are uncapped (genuine WordPress-core
     * structural findings should weigh real for a site with many of them).
     * 'warning' and 'low'/'info' are each capped, so a large pile of minor
     * findings visibly moves the score without a single scope's item count
     * being able to zero it out on its own - and so a scanner that only
     * ever emits 'info'/'low' isn't structurally incapable of scoring below
     * 100 no matter how many findings it has.
     */
    private static function scope_severity_score($scope) {
        $flow = ARNSMTCLARC_State_Manager::get_flow($scope);

        if ($flow['scan_id'] === '') {
            return null;
        }

        $severity = ARNSMTCLARC_Result_Repository::count_by_scan_and_severity($flow['scan_id']);

        $critical = (int) ($severity['critical'] ?? 0);
        $high = (int) ($severity['high'] ?? 0);
        $medium = (int) ($severity['medium'] ?? 0);
        $warning = (int) ($severity['warning'] ?? 0);
        $low = (int) ($severity['low'] ?? 0);
        $info = (int) ($severity['info'] ?? 0);

        $penalty = $critical * 15
            + $high * 8
            + $medium * 3
            + min(30, $warning * 1)
            + min(25, $low * 0.5)
            + min(10, $info * 0.1);

        return max(0, 100 - (int) round($penalty));
    }

    private static function backup_score() {
        $health = ARNSMTCLARC_Backup_Health_Analyzer::analyze();
        return max(0, min(100, (int) ($health['score'] ?? 0)));
    }

    private static function hardening_score() {
        $audit = ARNSMTCLARC_Hardening_Auditor::audit();
        $summary = $audit['summary'];
        $score = 100 - ((int) ($summary['failed'] ?? 0) * 20 + (int) ($summary['warning'] ?? 0) * 8);
        return max(0, min(100, $score));
    }

    private static function runtime_score() {
        $report = ARNSMTCLARC_Runtime_Health::report();
        $checks = array('schema_ok', 'state_ok', 'asset_guard', 'module_isolation', 'cleanup_guard');

        $passed = 0;
        foreach ($checks as $check) {
            if (!empty($report[$check])) {
                $passed++;
            }
        }

        return (int) round(($passed / count($checks)) * 100);
    }
}
