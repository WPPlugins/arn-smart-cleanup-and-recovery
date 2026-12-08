<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Ecosystem_Classifier {

    public function classify($ecosystem = array()) {
        $profile = array();

        if (!empty($ecosystem['commerce']['woocommerce'])) {
            $profile[] = 'commerce';
        }

        if (!empty($ecosystem['commerce']['marketplace'])) {
            $profile[] = 'marketplace';
        }

        if (!empty($ecosystem['seo']['seo_detected'])) {
            $profile[] = 'seo-managed';
        }

        if (!empty($ecosystem['builders']['builder_detected'])) {
            $profile[] = 'builder-managed';
        }

        if (!empty($ecosystem['custom_fields']['custom_fields_detected'])) {
            $profile[] = 'custom-field-managed';
        }

        if (!empty($ecosystem['language']['multilingual_detected'])) {
            $profile[] = 'multilingual';
        }

        if (!empty($ecosystem['arn_ecosystem']['arn_detected'])) {
            $profile[] = 'arn-managed';
        }

        return array_values(array_unique($profile));
    }
}
