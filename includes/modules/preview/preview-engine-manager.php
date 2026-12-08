<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Preview_Engine_Manager {

    private $engines = array();

    public function __construct() {
        $this->engines = array(
            new ARNSMTCLARC_Preview_Engine_WordPress(),
        );
    }

    public function enrich(array $item, array $context) {
        foreach ($this->engines as $engine) {
            if ($engine->accept($item, $context)) {
                return $engine->enrich($item, $context);
            }
        }

        $item['phase13_engine'] = 'generic';
        $item['preview_explanation'] = __('Generic preview candidate. Review required until a module-specific engine handles this item.', 'arn-smart-cleanup-and-recovery');

        return $item;
    }
}
