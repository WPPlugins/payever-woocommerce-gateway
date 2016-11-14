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
        add_action('woocommerce_update_options_payever_settings', array(__CLASS__, 'update_payever_settings'));
        //add_action( 'wp_ajax_contact-us', array(__CLASS__, 'contact_us_requested'));
        //add_action( 'wp_ajax_nopriv_contact-us', array(__CLASS__, 'contact_us_requested'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_scripts'));
    }

    public function contact_us_requested() {
        check_ajax_referer( 'contact-us', 'security' );
        echo 'TEST';
        die();
    }

    /**
     * Output check_payever_button settings.
     */
    public function check_payever_button()
    { ?>
        <tr valign="top" class="">
            <th class="titledesc" scope="row"><?php echo __('Get default data', 'wc-payever') ?></th>
            <td class="forminp">
                <fieldset>
                    <label for="payever_enable_more_info_link">
                        <input type="button" value="<?php echo __('Get default data', 'wc-payever') ?>" class="" id="payever_check_payever_button" name="payever_check_payever_button">
                    </label>
                </fieldset>
            </td>
        </tr>
    <?php
    }

    /**
     * Redirects to the settings page based on error triggered
     *
     * @param none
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
        //global $woocommerce;
        //$woocommerce->add_message("Add Message");
    }

    protected function manualSaveGlobalSettings($request) {

        $globalSettings = array(
            'payever_environment' => 'no',
            'payever_client_secrect' => '',
            'payever_client_id' => '',
            'payever_slug' =>  '',
            'payever_display_active_payments' => 'no',
            'payever_display_payment_name' => 'no',
            'payever_display_payment_icon' => 'no',
            'payever_display_payment_description' => 'no',
            'payever_redirect_to_payever' => 'no',
            'payever_debug_log' => 'no',
            'payever_log' => 'no'
        );

        foreach($request as $key => $value) {
            if($value == 1) $value = "yes";
            $globalSettings[$key] = $value;
        }

        foreach($globalSettings as $setkey => $setvalue) {
            if ( get_option($setkey) ) {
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
        foreach ($request as $k => $v) {
            $key = str_replace('payever_', '', $k);
            $options[$key] = $v;
        }

        $validation = wc_payever_global_validation($options);
        if ($validation) {
            $error_messages = '';
            for($i = 0; $i < count($validation); $i++) {
                if($i > 0) {
                    $error_messages .= ' and ';
                }
                $error_messages .= __($validation[$i], 'wc-payever');
            }
            return __($error_messages, 'wc-payever');
        }
            //return __('Please fill in all the mandatory fields', 'wc-payever');
        return '';
    }

    /**
     * Enqueue the payever script and style files using in the shop admin
     * Calls from the hook "admin_enqueue_scripts"
     *
     * @param none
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
     * @return array $woocommerce_tab
     */
    public static function add_payever_settings_tab($woocommerce_tab)
    {
        $woocommerce_tab[self::$tab_name] = 'payever ' . __('Global Configuration', 'wc-payever');
        return $woocommerce_tab;
    }

    /**
     * Adds setting fields for payever global configuration
     * @param none
     * @return void
     */
    public static function payever_settings_fields()
    {
        global $payever_payments;
        add_action('admin_footer', 'wc_payever_custom_admin_redirect');
        $admin_url = admin_url('admin.php?page=wc-settings-admin');
        $logpath = ((WOOCOMMERCE_VERSION > '2.2.0') ? wc_get_log_file_path('payeverpayments') : "woocommerce/logs/payeverpayments-" . sanitize_file_name(wp_hash('payeverpayments')));
        $debugpath = ((WOOCOMMERCE_VERSION > '2.2.0') ? wc_get_log_file_path('debugpayeverpayments') : "woocommerce/logs/debugpayeverpayments-" . sanitize_file_name(wp_hash('debugpayeverpayments')));
        $settings = apply_filters('woocommerce_' . self::$tab_name, array(
                array(
                    'title' => 'payever ' . __('Global Configuration', 'wc-payever'),
                    'id'    => self::$option_prefix . '_global_settings',
                    'desc'  => '',
                    'type'  => 'title'
                ),
                array(
                    'title' => __('Mode', 'wc-payever'),
                    'desc'  => '<br/>' . __('Choose mode', 'wc-payever'),
                    'id'    => self::$option_prefix . '_environment',
                    'css'   => 'width:25em;',
                    'type'  => 'select',
                    'options' => array(
                        '0' => __('Live', 'wc-payever'),
                        '1' => __('Sandbox', 'wc-payever')/*,
                        '2' => __('Stage', 'wc-payever')*/
                    )
                ),
                array(
                    'title' => __('Client Secrect *', 'wc-payever'),
                    'desc'  => '<br/>' . __('Client Secrect Key.', 'wc-payever'),
                    'id'    => self::$option_prefix . '_client_secrect',
                    'css'   => 'width:25em;',
                    'type'  => 'text'
                ),
                array(
                    'title' => __('Client ID *', 'wc-payever'),
                    'desc'  => '<br/>' . __('Client ID Key.', 'wc-payever'),
                    'id'    => self::$option_prefix . '_client_id',
                    'css'   => 'width:25em;',
                    'type'  => 'text'
                ),
                array(
                    'title' => __('Slug *', 'wc-payever'),
                    'desc'  => '<br/>' . __('Slug', 'wc-payever'),
                    'id'    => self::$option_prefix . '_slug',
                    'css'   => 'width:25em;',
                    'type'  => 'text',
                    'default' => 'payever-1'
                ),
                array(
                    'title'   => __('Display only active payment methods in settings', 'wc-payever'),
                    'desc'    => '<br/>' . __('Display only active payment methods in settings', 'wc-payever'),
                    'id'      => self::$option_prefix . '_display_active_payments',
                    'css'     => 'width:25em;',
                    'type'    => 'checkbox',
                    'default' => 'yes'
                ),
                array(
                    'title'   => __('Display payment name', 'wc-payever'),
                    'desc'    => '<br/>' . __('Display payment name', 'wc-payever'),
                    'id'      => self::$option_prefix . '_display_payment_name',
                    'css'     => 'width:25em;',
                    'type'    => 'checkbox',
                    'default' => 'yes'
                ),
                array(
                    'title' => __('Display payment icon', 'wc-payever'),
                    'desc'  => '<br/>' . __('Display payment icon', 'wc-payever'),
                    'id'    => self::$option_prefix . '_display_payment_icon',
                    'css'   => 'width:25em;',
                    'type'  => 'checkbox'
                ),
                array(
                    'title' => __('Display payment description', 'wc-payever'),
                    'desc'  => '<br/>' . __('Take description automatically', 'wc-payever'),
                    'id'    => self::$option_prefix . '_display_payment_description',
                    'css'   => 'width:25em;',
                    'type'  => 'checkbox'
                ),
                /*array(
                    'title' => __('Enable more info link', 'wc-payever'),
                    'desc'  => '<br/>' . __('Enable more info link', 'wc-payever'),
                    'id'    => self::$option_prefix . '_enable_more_info_link',
                    'css'   => 'width:25em;',
                    'type'  => 'checkbox'
                ),*/
                array(
                    'title' => __('Redirect to payever', 'wc-payever'),
                    'desc'  => '<br/>' . __('Check to get redirected to payever on a new page or leave blank to use an iframe.', 'wc-payever'),
                    'id'    => self::$option_prefix . '_redirect_to_payever',
                    'css'   => 'width:25em;',
                    'type'  => 'checkbox'
                ),
                array(
                    'title' => __('Installment Overlay', 'wc-payever'),
                    'id'    => self::$option_prefix . '_active_overlay',
                    'css'   => 'width:25em;',
                    'type'  => 'checkbox',
                    'desc'  => '<br/>' . __('Enable Installment Overlay', 'wc-payever')
                ),
                array(
                    'title' => __('Shop ID', 'wc-payever'),
                    'desc'  => '<br/>' . __('Shop ID', 'wc-payever'),
                    'id'    => self::$option_prefix . '_shop_id',
                    'css'   => 'width:25em;',
                    'type'  => 'text',
                    'default' => ''
                ),
                array(
                    'title' => __('Installment Slug', 'wc-payever'),
                    'desc'  => '<br/>' . __('Installment Slug', 'wc-payever'),
                    'id'    => self::$option_prefix . '_installment_slug',
                    'css'   => 'width:25em;',
                    'type'  => 'text',
                    'default' => ''
                ),
                array(
                    'title' => __('Debug', 'wc-payever'),
                    'id'    => self::$option_prefix . '_debug_log',
                    'css'   => 'width:25em;',
                    'type'  => 'checkbox',
                    'desc'  => '<br/>' . sprintf(__('payever payment events debug in the mentioned path <code>%s.txt</code>', 'wc-payever'), $debugpath),
                ),
                array(
                    'title' => __('Log', 'wc-payever'),
                    'id'    => self::$option_prefix . '_log',
                    'css'   => 'width:25em;',
                    'type'  => 'checkbox',
                    'desc'  => '<br/>' . sprintf(__('payever payment events log in the mentioned path <code>%s.txt</code>', 'wc-payever'), $logpath),
                )/*,
                array(
                    'title' => __('Choose UI Integration Mode', 'wc-payever'),
                    'desc'  => '<br/>' . __('UI Integration Mode', 'wc-payever'),
                    'id'    => self::$option_prefix . '_ui_mode',
                    'type'  => 'check_payever_button',
                )*/)
        );
        return apply_filters('woocommerce_' . self::$tab_name, $settings);
    }

    /**
     * Adds settings fields to the individual sections
     * Calls from the hook "woocommerce_settings_tabs_" {tab_name}
     *
     * @param none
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
     * @return void
     */
    public static function perform_reference_validation()
    {
        $request = $_REQUEST;
        if (isset($request['save']) && strpos($request['section'], 'wc_gateway_payever') !== false ) {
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
