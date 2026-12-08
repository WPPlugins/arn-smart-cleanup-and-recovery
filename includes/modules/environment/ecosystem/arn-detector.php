<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_ARN_Detector {

    public function detect() {
        $registry = ARNSMTCLARC_ARN_Registry::detect();
        $products = isset($registry['products']) && is_array($registry['products']) ? $registry['products'] : array();

        return array_merge(
            array(
                'webpix'       => !empty($products['webpix']['active']),
                'linkix'       => !empty($products['linkix']['active']),
                'clonex'       => !empty($products['clonex']['active']),
                'vendix'       => !empty($products['vendix']['active']),
                'pagex'        => !empty($products['pagex']['active']),
                'arn_detected' => !empty($registry['arn_detected']),
                'arn_awareness' => ARNSMTCLARC_ARN_Registry::awareness_snapshot(),
            ),
            $registry
        );
    }
}
