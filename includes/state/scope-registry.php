<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Rule going forward: EVERY step of the pipeline (scan, preview, simulation,
 * cleanup, verify) takes a scope. There is no "unscoped scan". A request for
 * scope=all is a valid, explicit scope - not the absence of one.
 */
class ARNSMTCLARC_Scope_Registry {

    /**
     * The pipeline's default scope. Free ships a single scope, so "all" and
     * "WordPress cleanup" are the same thing; the alias below keeps any
     * scope=all request valid.
     */
    const ALL = 'wordpress-cleanup';

    /** @var array<string,string> canonical scope => human label */
    private static $scopes = array(
        'wordpress-cleanup' => 'WordPress Cleanup',
    );

    /** @var array<string,string> alias input => canonical scope */
    private static $aliases = array(
        'all'               => 'wordpress-cleanup',
        'dashboard'         => 'wordpress-cleanup',
        'universal-cleanup' => 'wordpress-cleanup',
    );

    public static function all() {
        return array_keys(self::$scopes);
    }

    public static function label($scope) {
        $scope = self::normalize($scope);
        return self::$scopes[$scope] ?? self::$scopes[self::ALL];
    }

    /**
     * Normalizes any incoming scope string (from JS, from a legacy data
     * attribute, from a stored old-plugin record) to a canonical scope.
     * There is no silent "return all" fallback hidden inside call sites
     * anymore - it happens exactly once, here.
     */
    public static function normalize($scope) {
        $scope = (string) $scope;

        if (isset(self::$scopes[$scope])) {
            return $scope;
        }

        if (isset(self::$aliases[$scope])) {
            return self::$aliases[$scope];
        }

        return self::ALL;
    }
}
