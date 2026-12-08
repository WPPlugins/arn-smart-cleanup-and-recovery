<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Environment_Intelligence_Builder {

    public function build($payload = array()) {
        $wp_intelligence = (new ARNSMTCLARC_WordPress_Intelligence())->analyze($payload);

        $signals = (new ARNSMTCLARC_Maintenance_Signals())->build($wp_intelligence);

        $ecosystem_detection = (new ARNSMTCLARC_Ecosystem_Payload_Builder())->build();

        $user_config_builder = new ARNSMTCLARC_User_Config_Builder();
        $user_configuration = $user_config_builder->build();
        $user_config_suggestions = $user_config_builder->suggest_from_environment(array(
            'ecosystem_detection' => $ecosystem_detection,
            'woocommerce' => isset($payload['woocommerce']) && is_array($payload['woocommerce']) ? $payload['woocommerce'] : array(),
        ));

        $policy_context = array(
            'ecosystem_detection' => $ecosystem_detection,
            'user_configuration' => $user_configuration,
            'wordpress_intelligence' => $wp_intelligence,
            'wordpress' => isset($payload['wordpress']) && is_array($payload['wordpress']) ? $payload['wordpress'] : array(),
            'server' => isset($payload['server']) && is_array($payload['server']) ? $payload['server'] : array(),
            'database' => isset($payload['database']) && is_array($payload['database']) ? $payload['database'] : array(),
            'uploads' => isset($payload['uploads']) && is_array($payload['uploads']) ? $payload['uploads'] : array(),
            'plugins' => isset($payload['plugins']) && is_array($payload['plugins']) ? $payload['plugins'] : array(),
            'theme' => isset($payload['theme']) && is_array($payload['theme']) ? $payload['theme'] : array(),
            'woocommerce' => isset($payload['woocommerce']) && is_array($payload['woocommerce']) ? $payload['woocommerce'] : array(),
        );

        $environment_policy = (new ARNSMTCLARC_Environment_Policy_Builder())->build($policy_context);

        $runtime_context = $policy_context;
        $runtime_context['environment_policy'] = $environment_policy;

        $environment_runtime = (new ARNSMTCLARC_Environment_Runtime_Builder())->build($runtime_context);

        $profile_context = $runtime_context;
        $profile_context['environment_runtime'] = $environment_runtime;

        $environment_profile = (new ARNSMTCLARC_Environment_Profile_Builder())->build($profile_context);

        return array(
            'schema_version' => '12.9',
            'generated_at' => current_time('mysql'),
            'raw_environment' => $payload,
            'wordpress_intelligence' => $wp_intelligence,
            'maintenance_signals' => $signals,
            'ecosystem_detection' => $ecosystem_detection,
            'user_configuration' => $user_configuration,
            'user_config_suggestions' => $user_config_suggestions,
            'environment_policy' => $environment_policy,
            'environment_runtime' => $environment_runtime,
            'environment_profile' => $environment_profile,
        );
    }
}
