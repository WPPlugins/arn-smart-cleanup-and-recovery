<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Command_Exception extends RuntimeException {

    private $status;

    public function __construct($message, $status = 409) {
        parent::__construct($message);
        $this->status = $status;
    }

    public function status() {
        return $this->status;
    }
}
