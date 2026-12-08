<?php
if (!defined('ABSPATH')) {
    exit;
}

interface ARNSMTCLARC_Command_Interface {

    /**
     * @param array $input Already-unslashed, still-unsanitized raw request data.
     *                      Sanitization is the command's job, not the bus's -
     *                      each command knows its own field shapes.
     * @return array{message:string, data?:array} On success.
     * @throws ARNSMTCLARC_Command_Exception On failure (caught by the bus).
     */
    public function handle(array $input);
}
