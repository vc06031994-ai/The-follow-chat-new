<?php
if (!defined('ABSPATH')) exit;
final class TFP_DI_Admin {
 private static $instance;
 public static function instance(){if(!self::$instance) self::$instance=new self(); return self::$instance;}
 private function __construct(){add_action('admin_menu',array($this,'menu')); add_action('admin_post_tfp_di_save',array($this,'save')); add_action('admin_post_tfp_di_test',array($this,'test')); add_action('admin_post_tfp_di_sync_linked',array($this,'sync_linked'));}
 private function settings(){ $s=get_option('tfp_di_settings',array()); return is_array($s)?$s:array(); }
 private function v($k,$d=''){ $s=$this->settings(); return isset($s[$k])?$s[$k]:$d; }
 public function menu(){add_menu_page('Discord Integration','Discord Integration','manage_options','tfp-discord-integration',array($this,'page'),'dashicons-format-chat',58);}
 public function save(){
  if(!current_user_can('manage_options')) wp_die('Not allowed'); check_admin_referer('tfp_di_save'); $old=$this->settings();
  $n=array(
   'client_id'=>sanitize_text_field(wp_unslash($_POST['client_id']??'')),
   'guild_id'=>sanitize_text_field(wp_unslash($_POST['guild_id']??'')),
   'invite_url'=>esc_url_raw(wp_unslash($_POST['invite_url']??'')),
   'disciple_role_id'=>sanitize_text_field(wp_unslash($_POST['disciple_role_id']??'')),
   'facilitator_role_id'=>sanitize_text_field(wp_unslash($_POST['facilitator_role_id']??'')),
   'alumni_role_id'=>sanitize_text_field(wp_unslash($_POST['alumni_role_id']??'')),
   'admin_role_id'=>sanitize_text_field(wp_unslash($_POST['admin_role_id']??'')),
   'cohort_role_ids'=>sanitize_textarea_field(wp_unslash($_POST['cohort_role_ids']??'')),
   'course_role_ids'=>sanitize_textarea_field(wp_unslash($_POST['course_role_ids']??'')),
   'enabled'=>isset($_POST['enabled'])?'1':'0',
   'client_secret'=>$old['client_secret']??'','bot_token'=>$old['bot_token']??''
  );
  foreach(array('client_secret','bot_token') as $k){
   $raw=trim((string)wp_unslash($_POST[$k]??''));
   if($raw!==''){ $enc=TFP_DI_Crypto::encrypt(sanitize_text_field($raw)); if(is_wp_error($enc)) wp_die(esc_html($enc->get_error_message())); $n[$k]=$enc; }
  }
  update_option('tfp_di_settings',$n,false);
  wp_safe_redirect(admin_url('admin.php?page=tfp-discord-integration&saved=1')); exit;
 }
 public function test(){
  if(!current_user_can('manage_options')) wp_die('Not allowed'); check_admin_referer('tfp_di_test');
  $token=TFP_DI_Crypto::decrypt($this->v('bot_token')); $msg='Bot Token missing. Save it first.';
  if($token!==''){
   $r=wp_remote_get('https://discord.com/api/v10/users/@me',array('timeout'=>20,'headers'=>array('Authorization'=>'Bot '.$token)));
   if(is_wp_error($r)) $msg='Connection error: '.$r->get_error_message();
   else {$code=wp_remote_retrieve_response_code($r); $b=json_decode(wp_remote_retrieve_body($r),true); $msg=($code===200&&!empty($b['username']))?'Bot token valid. Connected as '.$b['username'].'.':'Discord API returned HTTP '.$code.'. Check the token.';}
  }
  wp_safe_redirect(admin_url('admin.php?page=tfp-discord-integration&test='.rawurlencode($msg))); exit;
 }
 public function sync_linked(){
  if(!current_user_can('manage_options')) wp_die('Not allowed');
  check_admin_referer('tfp_di_sync_linked');
  if(!class_exists('TFP_DI_Roles')) wp_die('Discord role sync is unavailable.');
  $users=get_users(array('meta_key'=>'tfp_discord_user_id','meta_compare'=>'EXISTS','fields'=>'ID','number'=>500));
  $ok=0; $failed=0; $skipped=0;
  foreach($users as $user_id){
   $result=TFP_DI_Roles::sync_user($user_id,'admin_bulk_sync');
   if(is_wp_error($result)) $failed++;
   elseif(isset($result['status']) && $result['status']==='not_linked') $skipped++;
   else $ok++;
  }
  wp_safe_redirect(admin_url('admin.php?page=tfp-discord-integration&sync_ok='.$ok.'&sync_failed='.$failed.'&sync_skipped='.$skipped)); exit;
 }
 public function page(){
  if(!current_user_can('manage_options')) return;
  $cb=admin_url('admin-post.php?action=tfp_di_oauth_callback');
  ?>
  <div class="wrap"><h1>TFP Discord Integration</h1>
  <p>Version 0.3.0: Discord account linking, LMS course roles, cohort roles, private cohort channels and facilitator access synchronization.</p>
  <?php if(isset($_GET['saved'])): ?><div class="notice notice-success"><p>Settings saved.</p></div><?php endif; ?>
  <?php if(isset($_GET['test'])): ?><div class="notice notice-info"><p><?php echo esc_html(sanitize_text_field(wp_unslash($_GET['test']))); ?></p></div><?php endif; ?>
  <?php if(isset($_GET['sync_ok'])): ?><div class="notice notice-info"><p><?php echo esc_html(sprintf('Role sync finished: %d successful, %d failed, %d skipped.',absint($_GET['sync_ok']),absint($_GET['sync_failed']??0),absint($_GET['sync_skipped']??0))); ?></p></div><?php endif; ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="tfp_di_save"><?php wp_nonce_field('tfp_di_save'); ?>
  <h2>API Credentials</h2><table class="form-table">
  <tr><th>Client ID</th><td><input class="regular-text" name="client_id" value="<?php echo esc_attr($this->v('client_id')); ?>"></td></tr>
  <tr><th>Client Secret</th><td><input class="regular-text" type="password" name="client_secret" autocomplete="new-password" placeholder="<?php echo $this->v('client_secret')?'Saved — leave blank to keep':'Paste Client Secret'; ?>"><p class="description">Encrypted at rest; never displayed after saving.</p></td></tr>
  <tr><th>Bot Token</th><td><input class="regular-text" type="password" name="bot_token" autocomplete="new-password" placeholder="<?php echo $this->v('bot_token')?'Saved — leave blank to keep':'Paste Bot Token'; ?>"><p class="description">Encrypted at rest. Never share it in chat or screenshots.</p></td></tr>
  <tr><th>Guild ID</th><td><input class="regular-text" name="guild_id" value="<?php echo esc_attr($this->v('guild_id','1257549543927578667')); ?>"></td></tr>
  <tr><th>Permanent Invite URL</th><td><input class="regular-text" type="url" name="invite_url" value="<?php echo esc_attr($this->v('invite_url','https://discord.gg/7ws67J5b4Y')); ?>"></td></tr></table>
  <h2>OAuth Configuration</h2><table class="form-table"><tr><th>OAuth Redirect URL</th><td><code><?php echo esc_html($cb); ?></code><p class="description">Register this exact URL in Discord Developer Portal → OAuth2 → Redirects. OAuth callback is implemented in this version.</p></td></tr><tr><th>Scopes</th><td><code>identify</code> <code>guilds.join</code></td></tr></table>
  <h2>Role Mapping</h2><table class="form-table">
  <tr><th>Disciple Role ID</th><td><input class="regular-text" name="disciple_role_id" value="<?php echo esc_attr($this->v('disciple_role_id')); ?>"></td></tr>
  <tr><th>Facilitator Role ID</th><td><input class="regular-text" name="facilitator_role_id" value="<?php echo esc_attr($this->v('facilitator_role_id')); ?>"></td></tr>
  <tr><th>Alumni Role ID</th><td><input class="regular-text" name="alumni_role_id" value="<?php echo esc_attr($this->v('alumni_role_id')); ?>"></td></tr>
  <tr><th>Administrator Role ID (optional)</th><td><input class="regular-text" name="admin_role_id" value="<?php echo esc_attr($this->v('admin_role_id')); ?>"><p class="description">This Discord role receives explicit access to every cohort category and its channels. A server role with Discord Administrator permission can still bypass channel restrictions.</p></td></tr>
  <tr><th>Course Role IDs</th><td><textarea class="large-text code" rows="5" name="course_role_ids" placeholder="1659 = 123456789012345678"><?php echo esc_textarea($this->v('course_role_ids')); ?></textarea><p class="description">One mapping per line: WordPress LearnDash Course ID = Discord Role ID. Example: 1659 = 123456789012345678. These mappings are stored for course-specific role automation.</p></td></tr>
  <tr><th>Cohort Role IDs</th><td><textarea class="large-text code" rows="5" name="cohort_role_ids" placeholder="321 = 123456789012345678"><?php echo esc_textarea($this->v('cohort_role_ids')); ?></textarea><p class="description">Optional manual override: one mapping per line, WordPress Cohort Post ID = Discord Role ID. New cohorts normally receive an automatically created Discord role, stored against the cohort, plus a private category and three channels.</p></td></tr>
  <tr><th>Enable integration</th><td><label><input type="checkbox" name="enabled" value="1" <?php checked($this->v('enabled'),'1'); ?>> Enable OAuth connection and server join</label><p class="description">OAuth and join actions run only when enabled.</p></td></tr></table><?php submit_button('Save Discord Settings'); ?></form>
  <hr><h2>Connection Test</h2><p>Tests the saved bot token without changing server members, roles or channels.</p><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="tfp_di_test"><?php wp_nonce_field('tfp_di_test'); ?><?php submit_button('Test Bot Connection','secondary','submit',false); ?></form>
  <hr><h2>Synchronize linked accounts</h2><p>After saving the Disciple, Facilitator and Alumni role IDs and any course role mappings, use this to apply current LearnDash enrollment status to linked Discord accounts. Configured TFP lifecycle and mapped course roles are managed; unrelated server roles are left untouched.</p><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="tfp_di_sync_linked"><?php wp_nonce_field('tfp_di_sync_linked'); ?><?php submit_button('Sync Linked Discord Accounts','secondary','submit',false); ?></form>
  <h2>Connect button</h2><p>Add shortcode <code>[tfp_discord_connect]</code> to the logged-in user's profile page or another members-only page to show the Discord connect button.</p>
  <p class="description">This plugin does not modify tfp-dashboard or MEE6.</p></div><?php
 }
}
