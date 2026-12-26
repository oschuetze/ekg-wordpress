<?php
// Aufruf: php tests/ekg-social-test.php wp-content/plugins  (Kurztests ohne WordPress)
define('ABSPATH', '/tmp/');
function wp_salt($s){return 'testsalt';}
function apply_filters($n,$v){return $v;}
function add_action(...$a){} function register_post_meta(...$a){}
function absint($v){return abs((int)$v);}
function sanitize_textarea_field($s){return trim(strip_tags($s));}
function sanitize_text_field($s){return trim(preg_replace('/\s+/',' ',strip_tags($s)));}
function wp_timezone(){return new DateTimeZone('Europe/Berlin');}
class WP_Error{function __construct(public $c='',public $m=''){}} function is_wp_error($x){return $x instanceof WP_Error;}
$d=$argv[1];
require "$d/ekg-social/includes/class-crypt.php";
require "$d/ekg-social/includes/class-images.php";
require "$d/ekg-social/includes/class-instagram-bild.php";
require "$d/ekg-social/includes/class-share.php";
require "$d/ekg-social/includes/class-google.php";
$fail=0; function ok($c,$m){global $fail; echo ($c?'OK   ':'FAIL ').$m."\n"; if(!$c)$fail++;}

$e=EKG_Social_Crypt::encrypt('geheim-token-123');
ok(EKG_Social_Crypt::decrypt($e)==='geheim-token-123','Verschlüsselung Hin und Zurück');
ok(!str_contains($e,'geheim'),'Klartext nicht im gespeicherten Wert');
ok(EKG_Social_Crypt::decrypt('v1:'.base64_encode(str_repeat('x',60)))==='','Manipulierter Wert ergibt leer');

// 4000x3000 Querformat
[$x,$y,$w,$h]=EKG_Social_Images::crop_rect(4000,3000,1080/1350,0.5,0.5);
ok($w==2400&&$h==3000&&$x==800&&$y==0,"4:5 mittig: $x,$y,$w,$h");
[$x,$y,$w,$h]=EKG_Social_Images::crop_rect(4000,3000,1080/1350,0.05,0.5);
ok($x==0,"4:5 Fokus ganz links bleibt im Bild: x=$x");
[$x,$y,$w,$h]=EKG_Social_Images::crop_rect(4000,3000,1080/1350,0.9,0.5);
ok($x==1600,"4:5 Fokus rechts: x=$x");
[$x,$y,$w,$h]=EKG_Social_Images::crop_rect(4000,3000,1200/630,0.5,0.2);
ok($w==4000&&$h==2100&&$y==0,"1,91:1 Fokus oben: $x,$y,$w,$h");
[$x,$y,$w,$h]=EKG_Social_Images::crop_rect(4000,3000,1200/630,0.5,0.8);
ok($y==900,"1,91:1 Fokus unten: y=$y");
[$x,$y,$w,$h]=EKG_Social_Images::crop_rect(3000,4000,1,0.5,0.3);
ok($w==3000&&$h==3000&&$y==0,"Hochformat-Bild 1:1 Fokus oben: y=$y");

$s=EKG_Social_Share::sanitize(['bild_id'=>'7','facebook'=>['aktiv'=>1,'text'=>'<b>Hallo</b>'],'instagram'=>['format'=>'evil','text'=>str_repeat('a',3000)],'google'=>['typ'=>'EVENT','beginn'=>'2026-12-24T16:30','ende'=>'kaputt','button'=>'HACK','event_titel'=>str_repeat('T',80)]]);
ok($s['bild_id']===7 && $s['facebook']['text']==='Hallo','Sanitize Facebook');
ok($s['instagram']['format']==='ig_hoch' && mb_strlen($s['instagram']['text'])==2200 && !$s['instagram']['aktiv'],'Sanitize Instagram');
ok($s['instagram']['overlay']===true && $s['instagram']['stil']==='aubergine','Instagram: Text im Bild standardmäßig an');
ok(EKG_Social_Share::sanitize(['instagram'=>['overlay'=>false,'stil'=>'hell']])['instagram']['overlay']===false,'Instagram: Text im Bild abschaltbar');
ok($s['google']['ende']==='' && $s['google']['button']==='LEARN_MORE' && mb_strlen($s['google']['event_titel'])==58,'Sanitize Google');

$p=EKG_Social_Google::build_post(['text'=>'Krippenspiel','typ'=>'EVENT','event_titel'=>'Krippenspiel','beginn'=>'2026-12-24T16:30','ende'=>'','button'=>'LEARN_MORE','link'=>'https://x.de/k'],'https://x.de/b.jpg');
ok($p['topicType']==='EVENT' && $p['event']['schedule']['startDate']==['year'=>2026,'month'=>12,'day'=>24] && $p['event']['schedule']['startTime']==['hours'=>16,'minutes'=>30],'Google Event-Zeitplan');
ok($p['event']['schedule']['endTime']==['hours'=>16,'minutes'=>30],'Ohne Ende = Beginn');
ok($p['media'][0]['sourceUrl']==='https://x.de/b.jpg' && $p['callToAction']['actionType']==='LEARN_MORE','Google Bild und Button');
$p=EKG_Social_Google::build_post(['text'=>'News','typ'=>'STANDARD','event_titel'=>'','beginn'=>'','ende'=>'','button'=>'KEINER','link'=>'x'],null);
ok(!isset($p['event'])&&!isset($p['callToAction'])&&!isset($p['media']),'Google Neuigkeit ohne Bild/Button');

// Canva: JWT der Rückkehr prüfen (RS256 über JWKS)
function get_transient($k){ return $GLOBALS['jwks'] ?? false; } function set_transient(...$a){}
function add_query_arg(...$a){return '';} function rest_url($p=''){return 'https://x.de/wp-json/'.$p;}
class EKG_Social_Settings { static $absender = ''; static function get($k){ return 'absender' === $k ? self::$absender : ( 'ig_hintergrund' === $k ? 0 : 'CLIENT123' ); } }
class EKG_Social_Http {}
require "$d/ekg-social/includes/class-canva.php";
$key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
$det=openssl_pkey_get_details($key);
$b64=fn($x)=>rtrim(strtr(base64_encode($x),'+/','-_'),'=');
$GLOBALS['jwks']=[['kid'=>'k1','kty'=>'RSA','n'=>$b64($det['rsa']['n']),'e'=>$b64($det['rsa']['e'])]];
ok(trim(EKG_Social_Canva::jwk_to_pem($b64($det['rsa']['n']),$b64($det['rsa']['e'])))===trim($det['key']),'JWK wird zum richtigen PEM-Schlüssel');
$mk=function($claims,$kid='k1') use($key,$b64){ $h=$b64(json_encode(['alg'=>'RS256','kid'=>$kid])); $c=$b64(json_encode($claims)); openssl_sign("$h.$c",$sig,$key,OPENSSL_ALGO_SHA256); return "$h.$c.".$b64($sig); };
$good=['aud'=>'CLIENT123','exp'=>time()+3600,'type'=>'rti','design_id'=>'DAF1','correlation_state'=>'f12.abc'];
$r=EKG_Social_Canva::verify_jwt($mk($good));
ok(is_array($r)&&$r['correlation_state']==='f12.abc','Gültiges Canva-JWT akzeptiert');
ok(is_wp_error(EKG_Social_Canva::verify_jwt($mk(['aud'=>'ANDERE']+$good))),'Fremde App abgelehnt');
ok(is_wp_error(EKG_Social_Canva::verify_jwt($mk(['exp'=>time()-5]+$good))),'Abgelaufenes JWT abgelehnt');
$t=$mk($good); $parts=explode('.',$t); $parts[1]=$b64(json_encode(['correlation_state'=>'f99.x']+$good));
ok(is_wp_error(EKG_Social_Canva::verify_jwt(implode('.',$parts))),'Manipuliertes JWT abgelehnt');


// Formatfilter: Einordnung nach Seitenverhältnis
require "$d/ekg-social/includes/class-formatfilter.php";
foreach ([[1080,1350,'ig_hoch'],[1000,1000,'ig_quadrat'],[1200,630,'facebook'],[4000,3000,'google'],[1920,1080,'quer'],[1080,1920,'hoch'],[1088,1350,'ig_hoch']] as [$w,$h,$e])
  ok(EKG_Social_Formatfilter::classify($w,$h)===$e, "Format $w x $h = $e");

// Instagram-Bild: Der Absender darf nicht in die Seitenscheiben ragen
define('EKG_SOCIAL_DIR', "$d/ekg-social/"); define('EKG_SOCIAL_VERSION', 'test'); define('HOUR_IN_SECONDS', 3600);
class WP_Post { public $ID = 1; }
function get_post_thumbnail_id($p){return 0;} function wp_json_encode($x){return json_encode($x);}
function wp_mkdir_p($o){return is_dir($o)||mkdir($o,0777,true);} function wp_delete_file($f){unlink($f);}
$tmp=sys_get_temp_dir().'/ekg-social-test-'.getmypid();
function wp_upload_dir(){return ['basedir'=>$GLOBALS['tmp'],'baseurl'=>'https://example.org'];}
foreach (['Kirchengemeinde','Evangelische Kirchengemeinde Neuhausen auf den Fildern','Evangelische Gesamtkirchengemeinde Musterhausen-Beispielstadt'] as $name)
  foreach (['ig_hoch','ig_quadrat'] as $format) foreach (['aubergine','hell'] as $stil) {
    EKG_Social_Settings::$absender=$name;
    $r=EKG_Social_Instagram_Bild::erzeugen(new WP_Post,EKG_Social_Share::sanitize(['instagram'=>['format'=>$format,'stil'=>$stil,'bild_titel'=>'Test: Geplante Nachricht']]));
    $img=imagecreatefromjpeg($r['path']); $max=0;
    // Bleisteg zwischen Text und Seitenscheiben (x 922 bis 929): muss durchgehend dunkel sein
    for ($y=$r['hoehe']-200;$y<$r['hoehe'];$y++) { $c=imagecolorat($img,926,$y); $max=max($max,($c>>16)&255,($c>>8)&255,$c&255); }
    // Rechter Innenrand der Textfläche (x 866 bis 912): einfarbig
    $abw=0; $f=imagecolorat($img,890,$r['hoehe']-5);
    for ($y=$r['hoehe']-200;$y<$r['hoehe'];$y++) for ($x=866;$x<912;$x+=2) { $c=imagecolorat($img,$x,$y); $abw=max($abw,abs((($c>>8)&255)-(($f>>8)&255))); }
    ok($max<70&&$abw<25,"Absender bleibt in der Textfläche: $name, $format, $stil ($max, $abw)");
  }
if (!getenv('BILDER_BEHALTEN')) { array_map('unlink',glob("$tmp/ekg-social/*")); rmdir("$tmp/ekg-social"); rmdir($tmp); } else echo "$tmp\n";

echo json_encode($p)."\n";
exit($fail?1:0);
