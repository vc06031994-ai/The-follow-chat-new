<?php
if (!defined('ABSPATH')) exit;
final class TFP_DI_OAuth {
 private static $instance;
 public static function instance(){if(!self::$instance) self::$instance=new self(); return self::$instance;}
 private function __construct(){
  add_shortcode('tfp_discord_connect',array($this,'shortcode'));
  add_action('admin_post_tfp_di_oauth_start',array($this,'start'));
  add_action('admin_post_tfp_di_oauth_disconnect',array($this,'disconnect'));
  add_action('admin_post_nopriv_tfp_di_oauth_callback',array($this,'callback'));
  add_action('admin_post_tfp_di_oauth_callback',array($this,'callback'));
 }
 private function settings(){ $s=get_option('tfp_di_settings',array()); return is_array($s)?$s:array(); }
 private function redirect_uri(){ return admin_url('admin-post.php?action=tfp_di_oauth_callback'); }
 private function return_url(){ return apply_filters('tfp_di_return_url',home_url('/profile/')); }
 private function enabled(){ $s=$this->settings(); return !empty($s['enabled']); }
 public function shortcode(){
  if(!is_user_logged_in()) return '<p class="tfp-di-message">Please log in to your Follow Project account before connecting Discord.</p>';
  if(!$this->enabled()) return '<p class="tfp-di-message">Discord connection is temporarily unavailable. Please contact the site administrator.</p>';
  $uid=get_current_user_id(); $did=(string)get_user_meta($uid,'tfp_discord_user_id',true); $name=(string)get_user_meta($uid,'tfp_discord_username',true);
  $notice='';
  $notice_key=isset($_GET['discord'])?sanitize_key(wp_unslash($_GET['discord'])):'';
  if($notice_key==='disconnected') $notice='<p class="tfp-di-connection__notice is-success" role="status">Discord has been disconnected from your profile.</p>';
  elseif($notice_key==='disconnect_failed') $notice='<p class="tfp-di-connection__notice is-error" role="alert">Discord could not be disconnected completely. Your account is still linked. Please try again or contact support.</p>';
  elseif($notice_key==='connected') $notice='<p class="tfp-di-connection__notice is-success" role="status">Discord account connected successfully.</p>';
  if($did!=='') {
   $disconnect_url=admin_url('admin-post.php');
   $nonce=wp_nonce_field('tfp_di_oauth_disconnect','tfp_di_disconnect_nonce',false,false);
   return '<div class="tfp-di-connection tfp-di-connection--connected">'.$notice
    .'<p class="tfp-di-connection__status"><span class="tfp-di-connection__indicator" aria-hidden="true"></span>Discord connected as <strong>'.esc_html($name?:$did).'</strong>.</p>'
    .'<form class="tfp-di-connection__actions" method="post" action="'.esc_url($disconnect_url).'" data-tfp-discord-disconnect-form>'
    .'<input type="hidden" name="action" value="tfp_di_oauth_disconnect">'.$nonce
    .'<button type="button" class="tfp-dash-btn tfp-dash-btn--primary" data-tfp-discord-modal-open>Disconnect Discord</button>'
    .'<div class="tfp-di-modal" data-tfp-discord-modal hidden>'
    .'<div class="tfp-di-modal__backdrop" data-tfp-discord-modal-close></div>'
    .'<section class="tfp-di-modal__panel" role="dialog" aria-modal="true" aria-labelledby="tfp-di-modal-title" aria-describedby="tfp-di-modal-description" tabindex="-1">'
    .'<span class="tfp-di-modal__eyebrow">Discord account</span>'
    .'<h3 id="tfp-di-modal-title">Disconnect Discord?</h3>'
    .'<p id="tfp-di-modal-description">Your Discord account will be unlinked from your Follow Project profile. TFP-managed roles and private facilitator access will be removed. You can reconnect later.</p>'
    .'<div class="tfp-di-modal__actions">'
    .'<button type="button" class="tfp-dash-btn tfp-dash-btn--outline" data-tfp-discord-modal-close>Cancel</button>'
    .'<button type="submit" class="tfp-dash-btn tfp-dash-btn--primary" data-tfp-discord-modal-confirm>Disconnect</button>'
    .'</div></section></div></form>'
    .'<script>(function(){var root=document.currentScript&&document.currentScript.previousElementSibling;if(!root||!root.matches("[data-tfp-discord-disconnect-form]"))return;var modal=root.querySelector("[data-tfp-discord-modal]"),panel=modal&&modal.querySelector(".tfp-di-modal__panel"),opener=root.querySelector("[data-tfp-discord-modal-open]"),closers=root.querySelectorAll("[data-tfp-discord-modal-close]");if(!modal||!opener)return;function close(){modal.hidden=true;opener.focus();}opener.addEventListener("click",function(){modal.hidden=false;panel&&panel.focus();});closers.forEach(function(btn){btn.addEventListener("click",close);});document.addEventListener("keydown",function(e){if(e.key==="Escape"&&!modal.hidden)close();});})();</script>'
     .'</div>';
  }
  $url=wp_nonce_url(admin_url('admin-post.php?action=tfp_di_oauth_start'),'tfp_di_oauth_start');
  return '<div class="tfp-di-connection tfp-di-connection--disconnected">'.$notice
   .'<p class="tfp-di-connection__help">Connect your Discord account to access your TFP community roles and cohort channels.</p>'
   .'<a class="tfp-dash-btn tfp-dash-btn--primary" href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer">Connect Discord</a></div>';
 }
 public function start(){
  if(!is_user_logged_in()) auth_redirect();
  check_admin_referer('tfp_di_oauth_start');
  $s=$this->settings();
  if(!$this->enabled() || empty($s['client_id']) || empty($s['client_secret'])) wp_die('Discord integration is not fully configured. Please contact the site administrator.','Discord connection',array('response'=>503));
  $state=bin2hex(random_bytes(32)); $key='tfp_di_oauth_'.hash('sha256',$state);
  $return=wp_get_referer();
  $return=wp_validate_redirect($return?:$this->return_url(),$this->return_url());
  set_transient($key,array('user_id'=>get_current_user_id(),'return_url'=>$return),10*MINUTE_IN_SECONDS);
  $params=array('client_id'=>$s['client_id'],'redirect_uri'=>$this->redirect_uri(),'response_type'=>'code','scope'=>'identify guilds.join','state'=>$state,'prompt'=>'consent');
  wp_redirect('https://discord.com/oauth2/authorize?'.http_build_query($params,'','&',PHP_QUERY_RFC3986)); exit;
 }
 private function fail($message,$status=400){ wp_die(esc_html($message),'Discord connection',array('response'=>$status)); }
 public function callback(){
  if(isset($_GET['error'])) $this->fail('Discord authorization was cancelled or denied. Please return to your profile and try again.');
  $code=isset($_GET['code'])?sanitize_text_field(wp_unslash($_GET['code'])):'';
  $state=isset($_GET['state'])?sanitize_text_field(wp_unslash($_GET['state'])):'';
  if($code===''||$state==='') $this->fail('Discord did not return the required authorization code and state.');
  $key='tfp_di_oauth_'.hash('sha256',$state); $st=get_transient($key); delete_transient($key);
  if(!is_array($st)||empty($st['user_id'])) $this->fail('Your Discord connection request expired or failed its security check. Please try again.',403);
  $uid=absint($st['user_id']); if(!$uid||!get_user_by('id',$uid)) $this->fail('The WordPress account for this connection could not be found.',404);
  $return=!empty($st['return_url'])?wp_validate_redirect($st['return_url'],$this->return_url()):$this->return_url();
  $s=$this->settings(); $secret=TFP_DI_Crypto::decrypt($s['client_secret']??'');
  if(empty($s['client_id'])||$secret==='') $this->fail('Discord OAuth credentials are missing. Please contact the site administrator.',503);
  $token=wp_remote_post('https://discord.com/api/v10/oauth2/token',array(
   'timeout'=>25,'headers'=>array('Content-Type'=>'application/x-www-form-urlencoded'),
   'body'=>array('client_id'=>$s['client_id'],'client_secret'=>$secret,'grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>$this->redirect_uri())
  ));
  if(is_wp_error($token)) $this->fail('Could not contact Discord to complete authorization: '.$token->get_error_message(),502);
  if(wp_remote_retrieve_response_code($token)!==200) $this->fail('Discord rejected the OAuth token exchange. Verify the registered Redirect URL and Client Secret.',502);
  $tokens=json_decode(wp_remote_retrieve_body($token),true);
  if(empty($tokens['access_token'])) $this->fail('Discord did not return an access token.',502);
  $me=wp_remote_get('https://discord.com/api/v10/users/@me',array('timeout'=>20,'headers'=>array('Authorization'=>'Bearer '.$tokens['access_token'])));
  if(is_wp_error($me)||wp_remote_retrieve_response_code($me)!==200) $this->fail('Discord account verification failed.',502);
  $discord=json_decode(wp_remote_retrieve_body($me),true);
  if(empty($discord['id'])||empty($discord['username'])) $this->fail('Discord returned incomplete account information.',502);
  $did=sanitize_text_field($discord['id']);
  $existing_did=(string)get_user_meta($uid,'tfp_discord_user_id',true);
  if($existing_did!=='' && $existing_did!==$did) $this->fail('Disconnect your currently linked Discord account from your profile before connecting a different account.',409);
  $owners=get_users(array('meta_key'=>'tfp_discord_user_id','meta_value'=>$did,'number'=>2,'fields'=>'ID'));
  foreach($owners as $owner){ if((int)$owner!==$uid) $this->fail('This Discord account is already linked to another Follow Project account. Please contact support.',409); }
  update_user_meta($uid,'tfp_discord_user_id',$did);
  update_user_meta($uid,'tfp_discord_username',sanitize_text_field($discord['username']));
  update_user_meta($uid,'tfp_discord_avatar',sanitize_text_field($discord['avatar']??''));
  $access_enc=TFP_DI_Crypto::encrypt($tokens['access_token']);
  if(is_wp_error($access_enc)) $this->fail('Could not securely store the Discord connection.',500);
  update_user_meta($uid,'tfp_discord_access_token_enc',$access_enc);
  if(!empty($tokens['refresh_token'])) { $refresh_enc=TFP_DI_Crypto::encrypt($tokens['refresh_token']); if(!is_wp_error($refresh_enc)) update_user_meta($uid,'tfp_discord_refresh_token_enc',$refresh_enc); }
  update_user_meta($uid,'tfp_discord_token_expires',time()+absint($tokens['expires_in']??0));
  $join=$this->join_guild($s,$did,$tokens['access_token']);
  $role_sync = class_exists('TFP_DI_Roles') ? TFP_DI_Roles::sync_user($uid, 'oauth_connected') : array('status'=>'not_loaded');
  $role_status = is_wp_error($role_sync) ? 'pending' : ($role_sync['role'] ?? $role_sync['status'] ?? 'pending');
  $target=add_query_arg(array('discord'=>'connected','discord_join'=>$join['status'],'discord_role_sync'=>$role_status),$return);
  wp_safe_redirect($target); exit;
 }
 public function disconnect(){
  if(!is_user_logged_in()) auth_redirect();
  check_admin_referer('tfp_di_oauth_disconnect','tfp_di_disconnect_nonce');
  $uid=get_current_user_id();
  $return=wp_get_referer();
  $return=wp_validate_redirect($return?:$this->return_url(),$this->return_url());
  $did=(string)get_user_meta($uid,'tfp_discord_user_id',true);
  if($did===''){
   wp_safe_redirect(add_query_arg('discord','not_connected',$return)); exit;
  }

  // Remove only roles managed by this integration before unlinking the account.
  // If Discord rejects cleanup, keep the connection intact so the user can retry.
  if(class_exists('TFP_DI_Roles') && method_exists('TFP_DI_Roles','remove_managed_roles_for_discord_member')){
   $cleanup=TFP_DI_Roles::remove_managed_roles_for_discord_member($did);
   if(is_wp_error($cleanup)){
    wp_safe_redirect(add_query_arg('discord','disconnect_failed',$return)); exit;
   }
  }

  $settings=$this->settings();
  $access_enc=(string)get_user_meta($uid,'tfp_discord_access_token_enc',true);
  $access=$access_enc!==''?TFP_DI_Crypto::decrypt($access_enc):'';
  $secret=TFP_DI_Crypto::decrypt($settings['client_secret']??'');
  if($access!=='' && !empty($settings['client_id']) && $secret!==''){
   $revoke=wp_remote_post('https://discord.com/api/v10/oauth2/token/revoke',array(
    'timeout'=>20,
    'headers'=>array('Content-Type'=>'application/x-www-form-urlencoded'),
    'body'=>array('client_id'=>$settings['client_id'],'client_secret'=>$secret,'token'=>$access,'token_type_hint'=>'access_token')
   ));
   if(is_wp_error($revoke) || !in_array((int)wp_remote_retrieve_response_code($revoke),array(200,204),true)){
    wp_safe_redirect(add_query_arg('discord','disconnect_failed',$this->return_url())); exit;
   }
  }

  // Remove the linked identity and encrypted credentials from this WP user only.
  foreach(array('tfp_discord_user_id','tfp_discord_username','tfp_discord_avatar','tfp_discord_access_token_enc','tfp_discord_refresh_token_enc','tfp_discord_token_expires') as $key){
   delete_user_meta($uid,$key);
  }

  // Rebuild private cohort overwrites so a disconnected facilitator loses
  // their individual access while other assigned facilitators remain untouched.
  if(class_exists('TFP_DI_Roles') && method_exists('TFP_DI_Roles','sync_user_cohort_permissions')){
   TFP_DI_Roles::sync_user_cohort_permissions($uid);
  }
  wp_safe_redirect(add_query_arg('discord','disconnected',$return)); exit;
 }
 private function join_guild($s,$discord_id,$access_token){
  $bot=TFP_DI_Crypto::decrypt($s['bot_token']??''); $guild=sanitize_text_field($s['guild_id']??'');
  if($bot===''||$guild==='') return array('status'=>'not_configured');
  $url='https://discord.com/api/v10/guilds/'.rawurlencode($guild).'/members/'.rawurlencode($discord_id);
  $r=wp_remote_request($url,array('method'=>'PUT','timeout'=>25,'headers'=>array('Authorization'=>'Bot '.$bot,'Content-Type'=>'application/json'),'body'=>wp_json_encode(array('access_token'=>$access_token))));
  if(is_wp_error($r)){
   error_log('[TFP Discord] guild_join transport_error '.wp_json_encode(array(
    'error_code'=>$r->get_error_code(),
    'error_message'=>sanitize_text_field($r->get_error_message())
   )));
   return array('status'=>'pending');
  }
  $code=(int)wp_remote_retrieve_response_code($r);
  if($code===201||$code===204) return array('status'=>'joined');
  $body=(string)wp_remote_retrieve_body($r);
  $decoded=json_decode($body,true);
  $discord_error=is_array($decoded)?array(
   'code'=>isset($decoded['code'])?(int)$decoded['code']:null,
   'message'=>isset($decoded['message'])?sanitize_text_field($decoded['message']):'',
   'errors'=>isset($decoded['errors'])?$decoded['errors']:null
  ):array('body_excerpt'=>substr(sanitize_text_field($body),0,1000));
  error_log('[TFP Discord] guild_join api_error '.wp_json_encode(array(
   'http_status'=>$code,
   'discord_response'=>$discord_error
  )));
  if($code===400) return array('status'=>'already_or_invalid');
  return array('status'=>'pending');
 }
}
