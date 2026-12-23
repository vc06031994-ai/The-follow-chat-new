<?php
if (!defined('ABSPATH')) exit;
final class TFP_DI_Crypto {
 private static function key(){ return hash('sha256',wp_salt('auth'),true); }
 public static function encrypt($value){
  $value=(string)$value; if($value==='') return '';
  if(!function_exists('openssl_encrypt')) return new WP_Error('tfp_di_crypto_unavailable','OpenSSL is required to encrypt Discord credentials.');
  try { $iv=random_bytes(12); } catch(Exception $e){ return new WP_Error('tfp_di_random_failed','Secure random generation failed.'); }
  $tag=''; $cipher=openssl_encrypt($value,'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$iv,$tag,'',16);
  if(false===$cipher) return new WP_Error('tfp_di_encrypt_failed','Could not encrypt the supplied secret.');
  return 'encg:'.base64_encode($iv.$tag.$cipher);
 }
 public static function decrypt($value){
  $value=(string)$value;
  if(strpos($value,'encg:')===0){
   if(!function_exists('openssl_decrypt')) return '';
   $raw=base64_decode(substr($value,5),true);
   if(false===$raw || strlen($raw)<29) return '';
   $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));
   return false===$plain?'':$plain;
  }
  // Backward compatibility with v0.1.0 AES-256-CBC encrypted settings.
  if(strpos($value,'enc:')===0 && function_exists('openssl_decrypt')){
   $raw=base64_decode(substr($value,4),true);
   if(false===$raw || strlen($raw)<17) return '';
   $plain=openssl_decrypt(substr($raw,16),'aes-256-cbc',self::key(),OPENSSL_RAW_DATA,substr($raw,0,16));
   return false===$plain?'':$plain;
  }
  return '';
 }
}
