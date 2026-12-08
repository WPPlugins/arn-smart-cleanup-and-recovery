<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Ecosystem_Payload_Builder {

    public function build() {
        $ecosystem = array(
            'commerce'       => (new ARNSMTCLARC_Commerce_Detector())->detect(),
            'seo'            => (new ARNSMTCLARC_SEO_Detector())->detect(),
            'builders'       => (new ARNSMTCLARC_Builder_Detector())->detect(),
            'custom_fields'  => (new ARNSMTCLARC_Custom_Field_Detector())->detect(),
            'language'       => (new ARNSMTCLARC_Language_Detector())->detect(),
            'arn_ecosystem'  => (new ARNSMTCLARC_ARN_Detector())->detect(),
        );

        $ecosystem['ecosystem_profile'] = (new ARNSMTCLARC_Ecosystem_Classifier())->classify($ecosystem);

        return $ecosystem;
    }
}
