<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_ARN_Registry {

    private static $products = array(
        'webpix' => array(
            'id' => 'webpix',
            'label' => 'ARN WebPix',
            'adapter' => 'webpix',
            'plugin_files' => array(
                'arn-webpix/arn-webpix-converter.php',
                'arn-webpix/arn-webpix.php',
                'arn-smart-image-optimizer/arn-smart-image-optimizer.php',
                'arn-webp-converter-pro/arn-webp-converter-pro.php',
            ),
            'constants' => array('ARNWEBPIX_VERSION', 'ARN_WEBPIX_VERSION', 'ARN_SMART_IMAGE_OPTIMIZER_VERSION'),
            'upload_paths' => array('/uploads/arn-nextgen/', '/uploads/webpix/'),
            'signals' => array('webpix', 'arn-nextgen', 'arn_webpix', 'arnwebpix'),
        ),
        'linkix' => array(
            'id' => 'linkix',
            'label' => 'ARN Linkix',
            'adapter' => 'linkix',
            'plugin_files' => array(
                'arnsmart-url-manager/arnsmart-url-manager.php',
                'arn-linkix/arn-linkix.php',
                'arn-smart-url-manager/arn-smart-url-manager.php',
            ),
            'constants' => array('ARNLINKIX_VERSION', 'ARN_LINKIX_VERSION', 'ARNSMUM_VERSION', 'ARN_SMART_URL_MANAGER_VERSION'),
            'upload_paths' => array('/uploads/linkix-qr/', '/uploads/arn-linkix/'),
            'signals' => array('linkix', 'arnlinkix', 'arn_linkix', 'shortlink', 'qr'),
        ),
        'clonex' => array(
            'id' => 'clonex',
            'label' => 'ARN Clonex',
            'adapter' => 'clonex',
            'plugin_files' => array(
                'arn-smart-content-toolkit/arn-smart-content-toolkit.php',
                'arn-smart-content-duplicator/arn-smart-content-duplicator.php',
                'arn-clonex/arn-clonex.php',
            ),
            'constants' => array('ARNCLONEX_VERSION', 'ARN_CLONEX_VERSION', 'ARNSMCT_VERSION', 'ARN_SMART_CONTENT_TOOLKIT_VERSION', 'ARN_SMART_CONTENT_DUPLICATOR_VERSION'),
            'upload_paths' => array('/uploads/arn-clonex/', '/uploads/clonex/'),
            'signals' => array('clonex', 'arnclonex', 'arn_clonex', 'arnsmart_content_toolkit'),
        ),
        'vendix' => array(
            'id' => 'vendix',
            'label' => 'ARN Vendix',
            'adapter' => '',
            'plugin_files' => array('arn-vendix/arn-vendix.php'),
            'constants' => array('ARNVENDIX_VERSION', 'ARN_VENDIX_VERSION'),
            'upload_paths' => array('/uploads/arn-vendix/'),
            'signals' => array('vendix', 'arnvendix', 'arn_vendix'),
        ),
        'pagex' => array(
            'id' => 'pagex',
            'label' => 'ARN Pagex',
            'adapter' => '',
            'plugin_files' => array('arn-pagex/arn-pagex.php'),
            'constants' => array('ARNPAGEX_VERSION', 'ARN_PAGEX_VERSION'),
            'upload_paths' => array('/uploads/arn-pagex/'),
            'signals' => array('pagex', 'arnpagex', 'arn_pagex'),
        ),
    );

    public static function products() {
        return self::$products;
    }

    public static function product($id) {
        $id = sanitize_key($id);
        return isset(self::$products[$id]) ? self::$products[$id] : array();
    }

    public static function is_active($id) {
        $state = self::detect_product($id);
        return !empty($state['active']);
    }

    public static function detect() {
        $products = array();
        $active = array();
        $installed = array();
        $with_adapters = array();

        foreach (self::products() as $id => $definition) {
            $state = self::detect_product($id);
            $products[$id] = $state;

            if (!empty($state['active'])) {
                $active[] = $id;
            }

            if (!empty($state['installed'])) {
                $installed[] = $id;
            }

            if (!empty($definition['adapter'])) {
                $with_adapters[] = $id;
            }
        }

        return array(
            'arn_detected' => !empty($active) || !empty($installed),
            'active_products' => array_values(array_unique($active)),
            'installed_products' => array_values(array_unique($installed)),
            'adapter_products' => array_values(array_unique($with_adapters)),
            'products' => $products,
        );
    }

    public static function detect_product($id) {
        $definition = self::product($id);

        if (empty($definition)) {
            return array(
                'id' => sanitize_key($id),
                'label' => sanitize_text_field($id),
                'active' => false,
                'installed' => false,
                'adapter' => '',
                'signals' => array(),
            );
        }

        $active_signals = array();
        $installed_signals = array();

        foreach ($definition['constants'] as $constant) {
            if (defined($constant)) {
                $active_signals[] = 'constant:' . $constant;
            }
        }

        foreach ($definition['plugin_files'] as $plugin_file) {
            if (self::is_plugin_active($plugin_file)) {
                $active_signals[] = 'active_plugin:' . $plugin_file;
            }

            if (self::is_plugin_installed($plugin_file)) {
                $installed_signals[] = 'installed_plugin:' . $plugin_file;
            }
        }

        foreach ($definition['upload_paths'] as $path) {
            $absolute = self::absolute_upload_path($path);
            if ($absolute && is_dir($absolute)) {
                $installed_signals[] = 'folder:' . $path;
            }
        }

        $active_signals = array_values(array_unique($active_signals));
        $installed_signals = array_values(array_unique(array_merge($installed_signals, $active_signals)));

        return array(
            'id' => $definition['id'],
            'label' => $definition['label'],
            'active' => !empty($active_signals),
            'installed' => !empty($installed_signals),
            'adapter' => $definition['adapter'],
            'adapter_expected' => !empty($definition['adapter']),
            'signals' => array(
                'active' => $active_signals,
                'installed' => $installed_signals,
                'keywords' => $definition['signals'],
            ),
        );
    }

    public static function protected_paths() {
        $paths = array(
            'arn-nextgen/' => array(
                'id' => 'arn_nextgen',
                'label' => 'ARN NextGen generated media',
                'owner' => 'webpix',
                'path' => 'arn-nextgen/',
                'reason' => __('WebPix stores generated WebP/AVIF variants in this managed folder.', 'arn-smart-cleanup-and-recovery'),
            ),
            'webpix/' => array(
                'id' => 'webpix_uploads',
                'label' => 'ARN WebPix media storage',
                'owner' => 'webpix',
                'path' => 'webpix/',
                'reason' => __('WebPix may store cache, logs, generated previews, or conversion artifacts in this folder.', 'arn-smart-cleanup-and-recovery'),
            ),
            'linkix-qr/' => array(
                'id' => 'linkix_qr',
                'label' => 'ARN Linkix QR files',
                'owner' => 'linkix',
                'path' => 'linkix-qr/',
                'reason' => __('Linkix QR outputs are managed assets and must not be treated as orphan uploads.', 'arn-smart-cleanup-and-recovery'),
            ),
            'arn-linkix/' => array(
                'id' => 'arn_linkix',
                'label' => 'ARN Linkix storage',
                'owner' => 'linkix',
                'path' => 'arn-linkix/',
                'reason' => __('Linkix managed storage is protected by the ARN ecosystem registry.', 'arn-smart-cleanup-and-recovery'),
            ),
            'arn-clonex/' => array(
                'id' => 'arn_clonex',
                'label' => 'ARN Clonex storage',
                'owner' => 'clonex',
                'path' => 'arn-clonex/',
                'reason' => __('Clonex generated structures and support files are protected by the ARN ecosystem registry.', 'arn-smart-cleanup-and-recovery'),
            ),
            'clonex/' => array(
                'id' => 'clonex',
                'label' => 'Clonex storage',
                'owner' => 'clonex',
                'path' => 'clonex/',
                'reason' => __('Clonex generated structures and support files are protected by the ARN ecosystem registry.', 'arn-smart-cleanup-and-recovery'),
            ),
            'arn-vendix/' => array(
                'id' => 'arn_vendix',
                'label' => 'ARN Vendix storage',
                'owner' => 'vendix',
                'path' => 'arn-vendix/',
                'reason' => __('Future ARN Vendix storage is reserved and protected by the ARN ecosystem registry.', 'arn-smart-cleanup-and-recovery'),
            ),
            'arn-pagex/' => array(
                'id' => 'arn_pagex',
                'label' => 'ARN Pagex storage',
                'owner' => 'pagex',
                'path' => 'arn-pagex/',
                'reason' => __('Future ARN Pagex storage is reserved and protected by the ARN ecosystem registry.', 'arn-smart-cleanup-and-recovery'),
            ),
            'arnsmart/' => array(
                'id' => 'arnsmart_shared',
                'label' => 'ARN Smart shared storage',
                'owner' => 'arn',
                'path' => 'arnsmart/',
                'reason' => __('Shared ARN ecosystem storage is protected by default.', 'arn-smart-cleanup-and-recovery'),
            ),
        );

        return apply_filters('arnsmtclarc_arn_protected_paths', $paths);
    }

    public static function protected_path_match($relative_path) {
        $relative_path = ltrim(str_replace('\\', '/', (string) $relative_path), '/');

        foreach (self::protected_paths() as $definition) {
            $protected = isset($definition['path']) ? rtrim(ltrim(str_replace('\\', '/', (string) $definition['path']), '/'), '/') . '/' : '';

            if ($protected !== '' && strpos($relative_path, $protected) === 0) {
                return $definition;
            }
        }

        return array();
    }

    public static function match_protected_path($relative_path) {
        return self::protected_path_match($relative_path);
    }

    public static function protected_meta_keys() {
        $keys = array(
            'webpix' => array(
                '_arnwebpix_*', '_arn_webpix_*', '_webpix_*', '_arn_nextgen_*',
                '_arnwebpix_conversion_map', '_arn_webpix_conversion_map', '_arn_nextgen_variants', '_webpix_source_hash',
            ),
            'linkix' => array(
                '_arnlinkix_*', '_arn_linkix_*', '_linkix_*',
                '_arnlinkix_qr_id', '_arn_linkix_qr_id', '_arnlinkix_redirect_id', '_arn_linkix_redirect_id', '_linkix_bio_page_id',
            ),
            'clonex' => array(
                '_arnclonex_*', '_arn_clonex_*', '_clonex_*', '_arnsmart_content_toolkit_*',
                '_arnclonex_source_id', '_arn_clonex_source_id', '_arnclonex_template_id', '_arn_clonex_template_id',
                '_arnclonex_batch_id', '_arn_clonex_batch_id', '_arnclonex_dataset_id', '_arn_clonex_dataset_id',
            ),
            'shared' => array('_arnsmart_*', '_arn_smart_*', '_arn_license_*'),
        );

        return apply_filters('arnsmtclarc_arn_protected_meta_keys', $keys);
    }

    public static function protected_option_keys() {
        $keys = array(
            'webpix' => array('arnwebpix_*', 'arn_webpix_*', 'webpix_*', 'arn_nextgen_*'),
            'linkix' => array('arnlinkix_*', 'arn_linkix_*', 'linkix_*', 'arnsmart_url_manager_*'),
            'clonex' => array('arnclonex_*', 'arn_clonex_*', 'clonex_*', 'arnsmart_content_toolkit_*', 'arnsmart_content_duplicator_*'),
            'shared' => array('arnsmart_*', 'arn_smart_*', 'arn_license_*'),
        );

        return apply_filters('arnsmtclarc_arn_protected_option_keys', $keys);
    }

    public static function safe_cache_patterns() {
        $patterns = array(
            'webpix' => array('_transient_arnwebpix_*', '_transient_webpix_*', '_site_transient_arnwebpix_*', 'arnwebpix_runtime_cache_*'),
            'linkix' => array('_transient_arnlinkix_*', '_transient_linkix_*', '_site_transient_arnlinkix_*', 'arnlinkix_runtime_cache_*'),
            'clonex' => array('_transient_arnclonex_*', '_transient_clonex_*', '_site_transient_arnclonex_*', 'arnclonex_runtime_cache_*'),
            'shared' => array('_transient_arnsmart_*', '_site_transient_arnsmart_*'),
        );

        return apply_filters('arnsmtclarc_arn_safe_cache_patterns', $patterns);
    }

    public static function generated_markers() {
        $markers = array(
            'webpix' => array('arn_nextgen', 'webpix_generated', 'webpix_variant', 'arnwebpix_conversion'),
            'linkix' => array('linkix_qr', 'linkix_redirect', 'linkix_bio_page', 'arnlinkix_generated'),
            'clonex' => array('clonex_generated', 'clonex_template', 'clonex_variation', 'arnclonex_batch', 'arnclonex_dataset'),
            'shared' => array('arn_generated', 'arnsmart_generated'),
        );

        return apply_filters('arnsmtclarc_arn_generated_markers', $markers);
    }

    public static function custom_tables() {
        $tables = array();

        foreach (ARNSMTCLARC_ARN_Table_Awareness::definitions() as $product_id => $definition) {
            $tables[$product_id] = array_keys((array) ($definition['tables'] ?? array()));
        }

        return apply_filters('arnsmtclarc_arn_custom_tables', $tables);
    }

    public static function table_awareness_snapshot($active_only = false) {
        return ARNSMTCLARC_ARN_Table_Awareness::snapshot((bool) $active_only);
    }

    public static function table_match($table_name) {
        return ARNSMTCLARC_ARN_Table_Awareness::match($table_name);
    }

    public static function flatten_map(array $map, $active_only = true) {
        $values = array();

        foreach ($map as $product_id => $items) {
            if ($active_only && $product_id !== 'shared' && !self::is_active($product_id)) {
                continue;
            }

            if (!is_array($items)) {
                continue;
            }

            $values = array_merge($values, $items);
        }

        return array_values(array_unique(array_filter($values)));
    }

    public static function awareness_snapshot() {
        return array(
            'protected_meta_keys' => self::flatten_map(self::protected_meta_keys(), false),
            'protected_option_keys' => self::flatten_map(self::protected_option_keys(), false),
            'safe_cache_patterns' => self::flatten_map(self::safe_cache_patterns(), false),
            'generated_markers' => self::flatten_map(self::generated_markers(), false),
            'custom_tables' => self::flatten_map(self::custom_tables(), false),
            'table_awareness' => self::table_awareness_snapshot(false),
        );
    }

    private static function is_plugin_active($plugin_file) {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active($plugin_file);
    }

    private static function is_plugin_installed($plugin_file) {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugins = get_plugins();
        return isset($plugins[$plugin_file]);
    }

    private static function absolute_upload_path($path) {
        $path = trim((string) $path);

        if ($path === '') {
            return '';
        }

        $uploads = wp_upload_dir(null, false);
        if (!empty($uploads['error']) || empty($uploads['basedir'])) {
            return '';
        }

        $basedir = $uploads['basedir'];
        $relative = preg_replace('#^/uploads/?#', '', $path);

        return trailingslashit($basedir) . ltrim($relative, '/');
    }
}
