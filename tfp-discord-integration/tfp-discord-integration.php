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
require_once TFP_DI_DIR.'includes/class-tfp-di-roles.php';
add_action('plugins_loaded',array('TFP_DI_Admin','instance'));
add_action('plugins_loaded',array('TFP_DI_OAuth','instance'));
add_action('plugins_loaded',array('TFP_DI_Roles','boot'));
// Return OAuth users to the actual TFP Dashboard Profile page when available.
add_filter('tfp_di_return_url',function($url){
 if(function_exists('tfp_dashboard_get_url')){
  $profile_url=tfp_dashboard_get_url('tfp-dashboard-profile');
  if(!empty($profile_url) && $profile_url!=='#') return $profile_url;
 }
 return $url;
});
register_activation_hook(__FILE__,function(){
 if(false===get_option('tfp_di_settings',false)) add_option('tfp_di_settings',array(),'','no');
});
