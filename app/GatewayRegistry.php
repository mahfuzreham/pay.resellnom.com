<?php
declare(strict_types=1);
final class GatewayRegistry {
 private const PROVIDERS=[
  'bkash_tokenized'=>['currencies'=>['BDT'],'countries'=>['BD'],'mode'=>['sandbox','live']],
  'stripe'=>['currencies'=>['USD','EUR','GBP','BDT'],'countries'=>['*'],'mode'=>['test','live']],
  'paypal'=>['currencies'=>['USD','EUR','GBP'],'countries'=>['*'],'mode'=>['sandbox','live']],
  'nagad'=>['currencies'=>['BDT'],'countries'=>['BD'],'mode'=>['sandbox','live']],
  'shurjopay'=>['currencies'=>['BDT'],'countries'=>['BD'],'mode'=>['sandbox','live']]
 ];
 public static function all():array{return self::PROVIDERS;}
 public static function supports(string $provider,string $country,string $currency,string $mode):bool{$p=self::PROVIDERS[$provider]??null;return $p!==null&&in_array($currency,$p['currencies'],true)&&(in_array('*',$p['countries'],true)||in_array($country,$p['countries'],true))&&in_array($mode,$p['mode'],true);}
 public static function status(string $provider):string{return $provider==='bkash_tokenized'?'adapter_present_merchant_test_required':'adapter_contract_pending';}
}
