<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plugin::run() registers scanners by class name and owning scope only
 * (register_class()), so no scanner file is loaded and no scanner object is
 * built on a normal request. The object is built the first time a scan,
 * preview or Auto Mode run asks for() its scope.
 */
class ARNSMTCLARC_Module_Registry {

    /**
     * Registration order is kept (scope=all returns modules in this order).
     *
     * @var array<int,array{module:?ARNSMTCLARC_Scannable_Module_Interface,class:string,scope:string}>
     */
    private static $entries = array();

    /**
     * Lazy registration: the class is loaded and instantiated only when its
     * scope is requested. $owning_scope must equal the module's own
     * owning_scope(); a mismatch fails loudly when the module is built.
     */
    public static function register_class($class_name, $owning_scope) {
        self::$entries[] = array(
            'module' => null,
            'class'  => (string) $class_name,
            'scope'  => (string) $owning_scope,
        );
    }

    /**
     * @return ARNSMTCLARC_Scannable_Module_Interface[] modules relevant to
     *         the given scope. scope=all returns every registered module.
     */
    public static function for_scope($scope) {
        $scope = ARNSMTCLARC_Scope_Registry::normalize($scope);
        $modules = array();

        foreach (self::$entries as $index => $entry) {
            if ($scope !== ARNSMTCLARC_Scope_Registry::ALL && $entry['scope'] !== $scope) {
                continue;
            }
            $modules[] = self::module_at($index);
        }

        return $modules;
    }

    private static function module_at($index) {
        if (self::$entries[$index]['module'] !== null) {
            return self::$entries[$index]['module'];
        }

        $class_name = self::$entries[$index]['class'];
        $module = new $class_name();

        if (!$module instanceof ARNSMTCLARC_Scannable_Module_Interface) {
            throw new LogicException(esc_html($class_name . ' is not a scannable module.'));
        }
        if ($module->owning_scope() !== self::$entries[$index]['scope']) {
            throw new LogicException(esc_html($class_name . ' was registered for scope ' . self::$entries[$index]['scope'] . ' but owns ' . $module->owning_scope() . '.'));
        }

        self::$entries[$index]['module'] = $module;
        return $module;
    }

    /** For tests / re-registration during a single request lifecycle. */
    public static function reset() {
        self::$entries = array();
    }
}
