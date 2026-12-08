<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Environment_Runtime_Builder {

    public function build($context = array()) {
        $risk_profile = (new ARNSMTCLARC_Risk_Profile_Builder())->build($context);
        $batch_profile = (new ARNSMTCLARC_Batch_Profile_Builder())->build($context, $risk_profile);
        $runtime_recommendations = (new ARNSMTCLARC_Runtime_Recommendation_Builder())->build(
            $risk_profile,
            $batch_profile,
            $context
        );

        return array(
            'risk_profile' => $risk_profile,
            'batch_profile' => $batch_profile,
            'runtime_recommendations' => $runtime_recommendations,
            'runtime_version' => '12.7.0',
        );
    }
}
