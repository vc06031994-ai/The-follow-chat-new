<?php
/**
 * Plugin Name: TFP Discord Integration
 * Description: Discord OAuth account linking and server join integration for The Follow Project.
 * Version: 0.2.0
 * Author: The Follow Project
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: tfp-discord-integration
 */
if (!defined('ABSPATH')) exit;
define('TFP_DI_VERSION','0.2.0');
define('TFP_DI_DIR',plugin_dir_path(__FILE__));
require_once TFP_DI_DIR.'includes/class-tfp-di-crypto.php';
require_once TFP_DI_DIR.'includes/class-tfp-di-admin.php';
require_once TFP_DI_DIR.'includes/class-tfp-di-oauth.php';
add_action('plugins_loaded',array('TFP_DI_Admin','instance'));
add_action('plugins_loaded',array('TFP_DI_OAuth','instance'));
register_activation_hook(__FILE__,function(){
 if(false===get_option('tfp_di_settings',false)) add_option('tfp_di_settings',array(),'','no');
});
