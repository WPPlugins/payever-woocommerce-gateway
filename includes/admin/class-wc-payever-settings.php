<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * payever Admin Global Settings Payment
 *
 * This file is used for creating the payever global configuration and payever
 * administration portal in shop backend.
 *
 * Copyright (c) payever
 *
 * This script is only free to the use for merchants of payever. If
 * you have found this script useful a small recommendation as well as a
 * comment on merchant form would be greatly appreciated.
 *
 * @class       payever_Settings
 * @package     payever/Classes
 * @category    Class
 * @author      payever
 * @located at  /includes/admin/
 */
class Payever_Settings
{

    public static $tab_name = 'payever_settings';
    public static $option_prefix = 'payever';
    public static $languages = array(
        '' => 'Default',
        'en' => 'English',
        'de' => 'Deutsch',
        'es' => 'Español',
        'no' => 'Norsk',
        'da' => 'Dansk',
        'sv' => 'Svenska'
    );

    public static function init()
    {
        $request = $_REQUEST;
        if (isset($request['page']) && 'wc-settings' == $request['page'] && isset($request['tab']) && 'payever_settings' == $request['tab']) {
            self::perform_global_validation();
        }
        if (isset($request['page']) && 'wc-settings' == $request['page'] && isset($request['tab']) && 'checkout' == $request['tab'] && isset($request['section'])) {
            self::perform_reference_validation();
        }
        add_filter('woocommerce_settings_tabs_array', array(__CLASS__, 'add_payever_settings_tab'), 50);
        add_action('woocommerce_settings_tabs_payever_settings', array(__CLASS__, 'payever_settings_page'));
        add_action('woocommerce_admin_field_check_payever_button', array(__CLASS__, 'check_payever_button'));
        add_action('woocommerce_admin_field_set_sandbox_mode', array(__CLASS__, 'set_sandbox_mode'));
        add_action('woocommerce_update_options_payever_settings', array(__CLASS__, 'update_payever_settings'));

        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_scripts'));
    }

    /**
     * Output check_payever_button settings.
     */
    public static function check_payever_button()
    { ?>
        <tr valign="top" class="">
            <th class="titledesc" scope="row"><?php echo __('Synchronization', 'payever-woocommerce-gateway') ?></th>
            <td class="forminp">
                <fieldset>
                    <label for="payever_enable_more_info_link">
                        <input type="button" class="button-primary"
                               onClick="location.href='<?php echo WC()->api_request_url('synchronization'); ?>'"
                               value="<?php echo __('Synchronize', 'payever-woocommerce-gateway') ?>"
                               name="payever_check_payever_button">
                        <span class="description">
                        <br>
                            <?php echo __('You need to save settings before synchronization', 'payever-woocommerce-gateway') ?>
                        </span>
                    </label>
                </fieldset>
            </td>
        </tr>
        <?php
    }

    /**
     * Output set_sandbox_mode settings.
     */
    public static function set_sandbox_mode()
    {
        $isset_live = get_option('payever_isset_live');
        if ($isset_live) :
            ?>
            <tr valign="top" class="">
                <th class="titledesc" scope="row"><?php echo __('Reset live API keys', 'payever-woocommerce-gateway') ?></th>
                <td class="forminp">
                    <fieldset>
                        <label for="payever_enable_more_info_link">
                            <input type="button" class="button-primary"
                                   onClick="location.href='<?php echo WC()->api_request_url('set_live_api_keys'); ?>'"
                                   value="<?php echo __('Reset live API keys', 'payever-woocommerce-gateway') ?>"
                                   name="payever_set_api_keys">
                        <span class="description">
                        <br>
                            <?php echo __('Reset live API keys', 'payever-woocommerce-gateway') ?>
                        </span>
                        </label>
                    </fieldset>
                </td>
            </tr>
        <?php else: ?>
            <tr valign="top" class="">
                <th class="titledesc" scope="row"><?php echo __('Set up sandbox API Keys', 'payever-woocommerce-gateway') ?></th>
                <td class="forminp">
                    <fieldset>
                        <label for="payever_enable_more_info_link">
                            <input type="button" class="button-primary"
                                   onClick="location.href='<?php echo WC()->api_request_url('set_sandbox_api_keys'); ?>'"
                                   value="<?php echo __('Set up sandbox API Keys', 'payever-woocommerce-gateway') ?>"
                                   name="payever_set_api_keys">
                    <span class="description">
                    <br>
                        <?php echo __('Set up sandbox API Keys', 'payever-woocommerce-gateway') ?>
                    </span>
                        </label>
                    </fieldset>
                </td>
            </tr>
            <?php
        endif;
    }

    /**
     * Redirects to the settings page based on error triggered
     *
     * @param none
     *
     * @return void
     */
    public static function perform_global_validation()
    {
        $request = $_REQUEST;
        if (isset($request['save'])) {
            $is_backend_error = self::validate_configuration($request);
            if ($is_backend_error != '') {
                $redirect = get_admin_url() . 'admin.php?' . http_build_query($_GET);
                $redirect = remove_query_arg('save');
                $redirect = add_query_arg('wc_error', urlencode(esc_attr($is_backend_error)), $redirect);
                self::manualSaveGlobalSettings($request);

                wp_safe_redirect($redirect);
                exit();
            }
        }
    }

    protected function manualSaveGlobalSettings($request)
    {

        $globalSettings = array(
            'payever_environment' => '',
            'payever_client_secrect' => '',
            'payever_client_id' => '',
            'payever_slug' => '',
            'payever_display_active_payments' => 'no',
            'payever_display_payment_name' => 'no',
            'payever_display_payment_icon' => 'no',
            'payever_display_payment_description' => 'no',
            'payever_shipped_status' => '',
            'payever_languages' => '',
            'payever_redirect_to_payever' => 'no',
            'payever_debug_log' => 'no',
            'payever_log' => 'no'
        );

        foreach ($request as $key => $value) {
            if ($value == 1) {
                $value = "yes";
            }
            $globalSettings[$key] = $value;
        }

        foreach ($globalSettings as $setkey => $setvalue) {
            if (get_option($setkey)) {
                update_option($setkey, $setvalue);
            } else {
                add_option($setkey, $setvalue, '', 'no');
            }
        }
    }

    /**
     * Validate the data for payever global configuration
     *
     * $param array $request
     * @return mixed
     */
    public static function validate_configuration($request)
    {
        return '';
    }

    /**
     * Enqueue the payever script and style files using in the shop admin
     * Calls from the hook "admin_enqueue_scripts"
     *
     * @param none
     *
     * @return void
     */
    public static function enqueue_scripts()
    {
        /*wp_register_script( 'payever_admin', PE_Fns()->pe_plugin_url() . '/assets/js/payever_admin.js', '', PE_VERSION );
        wp_enqueue_script( 'payever_admin' );*/

        wp_register_style('payever_admin', PE_Fns()->pe_plugin_url() . '/assets/css/payever_admin.css', '');
        wp_enqueue_style('payever_admin');
    }

    /**
     * Adds payever Tab to WooCommerce
     * Calls from the hook "woocommerce_settings_tabs_array"
     *
     * @param array $woocommerce_tab
     *
     * @return array $woocommerce_tab
     */
    public static function add_payever_settings_tab($woocommerce_tab)
    {
        $woocommerce_tab[self::$tab_name] = 'payever ' . __('Global Configuration', 'payever-woocommerce-gateway');

        return $woocommerce_tab;
    }

    /**
     * Adds setting fields for payever global configuration
     *
     * @param none
     *
     * @return void
     */
    public static function payever_settings_fields()
    {
        add_action('admin_footer', 'wc_payever_custom_admin_redirect');
        $admin_url = admin_url('admin.php?page=wc-settings-admin');
        $logpath = ((WOOCOMMERCE_VERSION >= '2.2.0') ? wc_get_log_file_path('payeverpayments') : "woocommerce/logs/payeverpayments-" . sanitize_file_name(wp_hash('payeverpayments')));
        $debugpath = ((WOOCOMMERCE_VERSION >= '2.2.0') ? wc_get_log_file_path('debugpayeverpayments') : "woocommerce/logs/debugpayeverpayments-" . sanitize_file_name(wp_hash('debugpayeverpayments')));
        $statuses = wc_get_order_statuses();
        array_unshift($statuses, __('-- Choose status --', 'payever-woocommerce-gateway'));
        $settings = apply_filters('woocommerce_' . self::$tab_name, array(
            array(
                'title' => 'payever ' . __('Global Configuration', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_global_settings',
                'desc' => '',
                'type' => 'title'
            ),
            array(
                'title' => __('Enable / Disable', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Enable payever payment gateway', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_enabled',
                'css' => 'width:25em;',
                'type' => 'checkbox',
                'default' => ''
            ),
            array(
                'title' => __('Mode', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Choose mode', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_environment',
                'css' => 'width:25em;',
                'type' => 'select',
                'options' => wc_payever_get_modes()
            ),
            array(
                'title' => __('Client ID *', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Client ID Key.', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_client_id',
                'css' => 'width:25em;',
                'type' => 'text'
            ),
            array(
                'title' => __('Client Secrect *', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Client Secrect Key.', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_client_secrect',
                'css' => 'width:25em;',
                'type' => 'text'
            ),
            array(
                'title' => __('Slug *', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Slug', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_slug',
                'css' => 'width:25em;',
                'type' => 'text',
                'default' => ''
            ),
            array(
                'title' => __('Set up sandbox API Keys', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Set up sandbox API Keys', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_set_sandbox_mode',
                'type' => 'set_sandbox_mode',
            ),
            array(
                'title' => __('Synchronization', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Synchronization', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_synchronization',
                'type' => 'check_payever_button',
            ),
            array(
                'title' => __('Display only active payment methods in settings', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Display only active payment methods in settings', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_display_active_payments',
                'css' => 'width:25em;',
                'type' => 'checkbox',
                'default' => 'yes'
            ),
            array(
                'title' => __('Display payment name', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Display payment name', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_display_payment_name',
                'css' => 'width:25em;',
                'type' => 'checkbox',
                'default' => 'yes'
            ),
            array(
                'title' => __('Display payment icon', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Display payment icon', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_display_payment_icon',
                'css' => 'width:25em;',
                'type' => 'checkbox'
            ),
            array(
                'title' => __('Display payment description', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Take description automatically', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_display_payment_description',
                'css' => 'width:25em;',
                'type' => 'checkbox'
            ),
            /*array(
                'title' => __('Enable more info link', 'payever-woocommerce-gateway'),
                'desc'  => '<br/>' . __('Enable more info link', 'payever-woocommerce-gateway'),
                'id'    => self::$option_prefix . '_enable_more_info_link',
                'css'   => 'width:25em;',
                'type'  => 'checkbox'
            ),*/
            array(
                'title' => __('Default language in checkout', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Choose default language in checkout', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_languages',
                'css' => 'width:25em;',
                'type' => 'select',
                'options' => self::$languages
            ),
            array(
                'title' => __('Shipped status', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Choose shipped status', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_shipped_status',
                'css' => 'width:25em;',
                'type' => 'select',
                'options' => $statuses
            ),
            array(
                'title' => __('Redirect to payever', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Check to get redirected to payever on a new page or leave blank to use an iframe.',
                        'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_redirect_to_payever',
                'css' => 'width:25em;',
                'type' => 'checkbox'
            ),
            array(
                'title' => __('Installment Overlay', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_active_overlay',
                'css' => 'width:25em;',
                'type' => 'checkbox',
                'desc' => '<br/>' . __('Enable Installment Overlay', 'payever-woocommerce-gateway')
            ),
            array(
                'title' => __('Shop ID', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Shop ID', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_shop_id',
                'css' => 'width:25em;',
                'type' => 'text',
                'default' => ''
            ),
            array(
                'title' => __('Installment Slug', 'payever-woocommerce-gateway'),
                'desc' => '<br/>' . __('Installment Slug', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_installment_slug',
                'css' => 'width:25em;',
                'type' => 'text',
                'default' => ''
            ),
            array(
                'title' => __('Debug', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_debug_log',
                'css' => 'width:25em;',
                'type' => 'checkbox',
                'desc' => '<br/>' . sprintf(__('payever payment events debug in the mentioned path <code>%s.txt</code>',
                        'payever-woocommerce-gateway'), $debugpath),
            ),
            array(
                'title' => __('Log', 'payever-woocommerce-gateway'),
                'id' => self::$option_prefix . '_log',
                'css' => 'width:25em;',
                'type' => 'checkbox',
                'desc' => '<br/>' . sprintf(__('payever payment events log in the mentioned path <code>%s.txt</code>',
                        'payever-woocommerce-gateway'), $logpath),
            )
        ));

        return apply_filters('woocommerce_' . self::$tab_name, $settings);
    }

    /**
     * Adds settings fields to the individual sections
     * Calls from the hook "woocommerce_settings_tabs_" {tab_name}
     *
     * @param none
     *
     * @return void
     */
    public static function payever_settings_page()
    {
        woocommerce_admin_fields(self::payever_settings_fields());
    }

    /**
     * Updates settings fields from individual sections
     * Calls from the hook "woocommerce_update_options_" {tab_name}
     *
     * @param none
     *
     * @return void
     */
    public static function update_payever_settings()
    {
        woocommerce_update_options(self::payever_settings_fields());
    }

    /**
     * Validate payment reference
     *
     * @param none
     *
     * @return void
     */
    public static function perform_reference_validation()
    {
        $request = $_REQUEST;
        if (isset($request['save']) && strpos($request['section'], 'wc_gateway_payever') !== false) {
            $is_backend_error = wc_payever_reference_validation($request) ? wc_payever_reference_validation($request) : '';

            if ($is_backend_error != '') {
                $redirect = get_admin_url() . 'admin.php?' . http_build_query($request);
                $redirect = remove_query_arg('save');
                $redirect = add_query_arg('wc_error', urlencode(esc_attr($is_backend_error[0])), $redirect);

                wp_safe_redirect($redirect);
                exit();
            } else {
                if (isset($_GET['wc_error'])) {
                    unset($_GET['wc_error']);
                }
            }
        }
    }
}

Payever_Settings::init();
?>
