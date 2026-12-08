<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Exact reads of the Command Bus fields that pick what a restore acts on (a
 * backup, a Safety Snapshot, a restore mode). Such a field is used only when
 * it already is the exact value: it is never trimmed, lowercased or stripped
 * into a different valid one. A field of the wrong type or with any other
 * value stops the command with HTTP 400 before anything is changed. A missing
 * field gets the command's default.
 */
class ARNSMTCLARC_Command_Input {

    /** An id: a non-empty string that sanitize_text_field() leaves as it is. */
    public static function text(array $input, $key, $default = '') {
        if (!array_key_exists($key, $input)) {
            return $default;
        }

        $value = $input[$key];
        if (!is_string($value) || $value === '' || sanitize_text_field($value) !== $value) {
            self::malformed($key);
        }

        return $value;
    }

    /** One of $allowed, compared exactly. */
    public static function choice(array $input, $key, array $allowed, $default) {
        if (!array_key_exists($key, $input)) {
            return $default;
        }

        $value = $input[$key];
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            self::malformed($key);
        }

        return $value;
    }

    private static function malformed($key) {
        throw new ARNSMTCLARC_Command_Exception(
            sprintf(
                /* translators: %s: request field name */
                esc_html__('The request field "%s" is not valid, so nothing was changed.', 'arn-smart-cleanup-and-recovery'),
                esc_html((string) $key)
            ),
            400
        );
    }
}
