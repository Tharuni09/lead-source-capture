<?php
define('ABSPATH', '/tmp/');
require __DIR__ . '/../includes/class-lsc-attribution.php';
function eq($a,$b,$m){ if($a!==$b){ fwrite(STDERR,"FAIL $m: ".var_export($a,true)."\n"); exit(1);} }
$C = 'LSC_Attribution';
eq($C::channel(['gclid'=>'x']), 'Google Ads','gclid');
eq($C::channel(['wbraid'=>'x']), 'Google Ads','wbraid');
eq($C::channel(['msclkid'=>'x','utm_source'=>'bing']), 'Microsoft Ads','ms');
eq($C::channel(['fbclid'=>'x']), 'Facebook / Instagram','fb organic');
eq($C::channel(['fbclid'=>'x','utm_medium'=>'paid_social']), 'Meta Ads','fb paid');
eq($C::channel(['utm_source'=>'reddit','utm_medium'=>'cpc']), 'Paid (reddit)','utm paid');
eq($C::channel(['utm_source'=>'mailchimp','utm_medium'=>'email']), 'Email','email');
eq($C::channel(['utm_source'=>'partner']), 'Campaign (partner)','campaign');
eq($C::channel(['referrer'=>'https://www.google.com/']), 'Organic search','org search');
eq($C::channel(['referrer'=>'https://l.facebook.com/']), 'Organic social','org social');
eq($C::channel(['referrer'=>'https://t.co/abc']), 'Organic social','tco');
eq($C::channel(['referrer'=>'https://yelp.com/biz']), 'Referral','referral');
eq($C::channel(['landing_page'=>'https://a.com/']), 'Direct','direct');
eq($C::channel([]), 'Direct / unknown','empty'); eq($C::channel(['utm_campaign'=>'x']), 'Campaign','camp only');
// cleaning
$c = $C::clean(['gclid'=>'<script>x</script>abc','evil'=>'1','landing_page'=>'javascript:alert(1)','utm_term'=>['arr'],'referrer'=>'https://g.com']);
eq($c, ['gclid'=>'xabc','referrer'=>'https://g.com'],'clean');
// request: POST wins, cookie fallback
$r = $C::from_request(['lsc_last'=>'{"gclid":"P"}','lsc_first'=>'{"utm_source":"s"}'], ['lsc_touch'=>'{"f":{"gclid":"C"},"l":{"gclid":"C"}}']);
eq($r['last']['gclid'],'P','post'); eq($r['first']['utm_source'],'s','post first');
$r = $C::from_request([], ['lsc_touch'=>'{"f":{"gclid":"C"},"l":{"msclkid":"M"}}']);
eq($r['last'],['msclkid'=>'M'],'cookie');
$r = $C::from_request(['lsc_last'=>'not json'], ['lsc_touch'=>'garbage']);
eq($r,['first'=>[],'last'=>[]],'bad input');
eq($C::find_email(['name'=>'Bo',['nested'=>' bo@x.com ']]),'bo@x.com','email');
eq($C::find_email(['a','b']),'','noemail');
$b = $C::email_block(['first'=>['referrer'=>'https://google.com/','ts'=>'2026-12-01'],'last'=>['gclid'=>'G','utm_campaign'=>'Spring','utm_term'=>'red shoes']]);
echo $b;
echo "php ok\n";
