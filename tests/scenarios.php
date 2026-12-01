<?php
/**
 * Behavioural scenarios for WP Cron Doctor. Run on a throwaway test site:
 *
 *     wp eval-file wp-content/plugins/wp-cron-doctor/tests/scenarios.php
 *
 * WARNING: this rewrites the cron array and plugin settings. Never run it on production.
 * It stubs wp_mail() through the pre_wp_mail filter, so no email is sent.
 */
$mails = array();
add_filter( 'pre_wp_mail', function ( $r, $a ) use ( &$mails ) { $mails[] = $a['subject']; return true; }, 10, 2 );
update_option( 'wp_cron_doctor_settings', array_merge( WP_Cron_Doctor_Config::defaults(), array( 'alerts_enabled' => true, 'cooldown' => 24 ) ) );
delete_option('wp_cron_doctor_alert_state');
// start from a clean cron array
$keep = array(); foreach (_get_cron_array() as $ts=>$h) foreach ($h as $hook=>$evs) if (strpos($hook,'wp_cron_doctor')===0 || in_array($hook,array('wp_version_check','wp_update_plugins','wp_update_themes'))) foreach($evs as $sig=>$e) $keep[$ts][$hook][$sig]=$e;
_set_cron_array($keep); update_option('wp_cron_doctor_last_event', time());
$r = new WP_Cron_Doctor_Recorder();
function codes(){ return implode(',', array_column(array_filter(WP_Cron_Doctor_State::get_state()['findings'], function($f){return in_array($f['severity'],array('critical','warning'));}),'code')) ?: '-'; }
function t($label,$mails){ echo str_pad($label,46), ' status=', str_pad(WP_Cron_Doctor_State::get_state()['status'],9), ' problems=', str_pad(codes(),32), ' mails=', count($mails), "\n"; }

$r->record('auto'); t('1 healthy baseline', $mails);
// introduce an invalid schedule problem
$c=_get_cron_array(); $c[time()+5000]['bad_hook'][md5('a')]=array('schedule'=>'nope','args'=>array(),'interval'=>9); ksort($c); _set_cron_array($c);
$r->record('auto'); t('2 problem appears -> alert', $mails);
$r->record('auto'); t('3 unchanged -> no new mail (cooldown)', $mails);
$r->record('manual'); t('4 manual refresh -> never mails', $mails);
// add a second, new problem
$c=_get_cron_array(); $c[time()-7200]['late_hook'][md5('b')]=array('schedule'=>false,'args'=>array()); ksort($c); _set_cron_array($c);
$r->record('auto'); t('5 NEW problem inside cooldown -> immediate', $mails);
// fix everything
$c=_get_cron_array(); foreach($c as $ts=>$h){ unset($c[$ts]['bad_hook'],$c[$ts]['late_hook']); if(!$c[$ts]) unset($c[$ts]); } _set_cron_array($c);
$r->record('auto'); t('6 all fixed -> recovery mail', $mails);
print_r($mails);

echo "\n--- cron-dead scenarios (diagnoser)\n";
$cron = (new WP_Cron_Doctor_Cron_Inspector())->inspect();
$d = new WP_Cron_Doctor_Diagnoser();
foreach (array('visitor cron, last event 10h ago'=>array(false, 10*HOUR_IN_SECONDS), 'DISABLE_WP_CRON, last event 10h ago'=>array(true,10*HOUR_IN_SECONDS), 'DISABLE_WP_CRON, event 5 min ago'=>array(true,300)) as $label=>$p) {
  $c2=$cron; $c2['disabled']=$p[0]; $c2['heartbeat_event']=time()-$p[1]; $c2['loopback']=array('ok'=>true);
  $f=$d->diagnose($c2, array('available'=>false));
  echo str_pad($label,40), implode(' | ', array_map(function($x){return $x['severity'].':'.$x['code'];}, $f)), "\n";
}
echo "\n--- loopback failure kinds\n";
foreach (array(array('status'=>401,'kind'=>'auth'), array('status'=>403,'kind'=>'blocked'), array('status'=>0,'kind'=>'timeout')) as $lb) {
  $c2=$cron; $c2['loopback']=array_merge(array('ok'=>false),$lb); $c2['heartbeat_event']=time()-60;
  foreach ($d->diagnose($c2, array('available'=>false)) as $x) if ($x['code']==='LOOPBACK_FAILURE') echo $x['severity'],': ',$x['symptom'],"\n";
}
