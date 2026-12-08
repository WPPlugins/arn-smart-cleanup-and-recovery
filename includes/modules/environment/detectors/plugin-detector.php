<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Plugin_Detector {
    public function detect() {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugins = get_plugins();
        $active = (array) get_option('active_plugins', array());
        $detected = array();
        $known = $this->known_plugins();

        foreach ($known as $key => $candidates) {
            $detected[$key] = array(
                'active' => false,
                'installed' => false,
                'plugin_file' => '',
                'version' => '',
            );

            foreach ($candidates as $candidate) {
                if (!isset($plugins[$candidate])) {
                    continue;
                }

                $detected[$key]['installed'] = true;
                $detected[$key]['plugin_file'] = sanitize_text_field($candidate);
                $detected[$key]['version'] = sanitize_text_field($plugins[$candidate]['Version'] ?? '');
                $detected[$key]['active'] = is_plugin_active($candidate) || in_array($candidate, $active, true);
                break;
            }
        }

        return array(
            'total_plugins' => count($plugins),
            'active_plugins' => count($active),
            'detected' => $detected,
        );
    }

    private function known_plugins() {
        return array(
            'woocommerce' => array('woocommerce/woocommerce.php'),
            'elementor' => array('elementor/elementor.php'),
            'divi_builder' => array('divi-builder/divi-builder.php'),
            'wpbakery' => array('js_composer/js_composer.php'),
            'acf' => array('advanced-custom-fields/acf.php', 'advanced-custom-fields-pro/acf.php'),
            'pods' => array('pods/init.php'),
            'meta_box' => array('meta-box/meta-box.php'),
            'yoast' => array('wordpress-seo/wp-seo.php'),
            'rank_math' => array('seo-by-rank-math/rank-math.php'),
            'wpml' => array('sitepress-multilingual-cms/sitepress.php'),
            'polylang' => array('polylang/polylang.php', 'polylang-pro/polylang.php'),
            'webpix' => array('arn-smart-image-optimizer/arn-smart-image-optimizer.php', 'arn-webpix/arn-webpix-converter.php', 'arn-webpix/arn-webpix.php'),
            'linkix' => array('arn-smart-url-manager/arn-smart-url-manager.php', 'arn-linkix/arn-linkix.php'),
            'clonex' => array('arn-smart-content-duplicator/arn-smart-content-duplicator.php', 'arn-clonex/arn-clonex.php'),
        );
    }
}
