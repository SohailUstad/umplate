<?php
declare(strict_types=1);
const ROOT = __DIR__ . '/..';
define('STORAGE', getenv('UM_STORAGE') ?: ROOT.'/storage');
if (!is_dir(STORAGE)) mkdir(STORAGE,0700,true);
if (!is_dir(STORAGE.'/sessions')) mkdir(STORAGE.'/sessions',0700,true);
session_save_path(STORAGE.'/sessions');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['httponly'=>true, 'samesite'=>'Lax', 'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; font-src 'self' data: blob:; media-src 'self' blob:; frame-ancestors 'self'; base-uri 'self'");
function db(): PDO {
 static $db;
 if ($db) return $db;
 $db=new PDO('sqlite:'.STORAGE.'/shop.sqlite');
 $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
 $db->exec('PRAGMA foreign_keys=ON; PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;');
 $db->exec('CREATE TABLE IF NOT EXISTS app_releases (id TEXT PRIMARY KEY);
 CREATE TABLE IF NOT EXISTS products (id TEXT PRIMARY KEY, data TEXT NOT NULL, active INTEGER DEFAULT 1);
 CREATE TABLE IF NOT EXISTS settings (id INTEGER PRIMARY KEY CHECK(id=1), data TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT UNIQUE NOT NULL, password TEXT NOT NULL, role TEXT DEFAULT "customer", created TEXT DEFAULT CURRENT_TIMESTAMP);
 CREATE TABLE IF NOT EXISTS orders (id TEXT PRIMARY KEY, token TEXT NOT NULL, email TEXT NOT NULL, user_id INTEGER, kind TEXT NOT NULL, status TEXT NOT NULL, data TEXT NOT NULL, created TEXT DEFAULT CURRENT_TIMESTAMP);
 CREATE TABLE IF NOT EXISTS uploads (id TEXT PRIMARY KEY, mime TEXT NOT NULL, data BLOB NOT NULL, created TEXT DEFAULT CURRENT_TIMESTAMP);
 CREATE TABLE IF NOT EXISTS audit (id INTEGER PRIMARY KEY, actor TEXT, action TEXT, created TEXT DEFAULT CURRENT_TIMESTAMP);
 CREATE TABLE IF NOT EXISTS notifications (id INTEGER PRIMARY KEY, email TEXT, subject TEXT, body TEXT, created TEXT DEFAULT CURRENT_TIMESTAMP);
 CREATE TABLE IF NOT EXISTS reviews (id INTEGER PRIMARY KEY, order_id TEXT, product_id TEXT, name TEXT, rating INTEGER, body TEXT, approved INTEGER DEFAULT 0, UNIQUE(order_id,product_id));
 CREATE TABLE IF NOT EXISTS saved (user_id INTEGER PRIMARY KEY, data TEXT);
 CREATE TABLE IF NOT EXISTS reset_tokens (token TEXT PRIMARY KEY, user_id INTEGER, expires INTEGER);
 CREATE TABLE IF NOT EXISTS review_photos (review_id INTEGER PRIMARY KEY, image TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS stock_levels (product_id TEXT PRIMARY KEY, available INTEGER NOT NULL CHECK(available >= 0));
 CREATE TABLE IF NOT EXISTS profiles (user_id INTEGER PRIMARY KEY, data TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS verification (token TEXT PRIMARY KEY, user_id INTEGER NOT NULL, expires INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS preferences (id INTEGER PRIMARY KEY CHECK(id=1), data TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS subscriptions (product_id TEXT, email TEXT, notified INTEGER DEFAULT 0, PRIMARY KEY(product_id,email));
 CREATE TABLE IF NOT EXISTS requests (id TEXT PRIMARY KEY, user_id INTEGER NOT NULL, order_id TEXT, type TEXT, status TEXT, data TEXT, created TEXT DEFAULT CURRENT_TIMESTAMP);
 CREATE TABLE IF NOT EXISTS media (id TEXT PRIMARY KEY, original_id TEXT NOT NULL, owner INTEGER NOT NULL, data TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS checkout_keys (key TEXT PRIMARY KEY, user_id INTEGER, hash TEXT, data TEXT);
 CREATE TABLE IF NOT EXISTS studio_media (id TEXT PRIMARY KEY,kind TEXT NOT NULL,mime TEXT NOT NULL,data BLOB,size INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS music_tracks (id TEXT PRIMARY KEY,data TEXT NOT NULL,active INTEGER DEFAULT 1);
 CREATE TABLE IF NOT EXISTS reel_config (product_id TEXT PRIMARY KEY,data TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS admin_work_actions (id TEXT PRIMARY KEY,actor INTEGER NOT NULL,kind TEXT NOT NULL,data TEXT NOT NULL,created INTEGER NOT NULL,applied INTEGER DEFAULT 0,undone INTEGER DEFAULT 0);
 CREATE TABLE IF NOT EXISTS shared_designs (id TEXT PRIMARY KEY,product_id TEXT NOT NULL,data TEXT NOT NULL,expires INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS font_library (id TEXT PRIMARY KEY,data TEXT NOT NULL,active INTEGER DEFAULT 1);
 CREATE TABLE IF NOT EXISTS font_files (id TEXT PRIMARY KEY,mime TEXT NOT NULL,data BLOB NOT NULL);
 CREATE TABLE IF NOT EXISTS rate_limits (key TEXT PRIMARY KEY, attempts INTEGER, expires INTEGER);');
 if (!$db->query('SELECT count(*) FROM settings')->fetchColumn()) {
  $s=['name'=>'Unique Mirror','tagline'=>'Nameplates · More than just a name','logo'=>'','hero_title'=>'A name. A story.\nA beautiful entrance.','hero_text'=>'Thoughtfully crafted nameplates, made personal. Find the one that feels like home.','announcement'=>'Made for your home. Crafted around your story.','whatsapp'=>'917666088587','email'=>'','theme'=>'original','visitor_themes'=>true,'shipping'=>0,'free_shipping_above'=>3000,'tax_percent'=>0,'lead_time'=>'7–12 working days after artwork approval','currency'=>'INR','sandbox'=>true,'cod'=>false,'categories'=>[],'coupons'=>[['code'=>'WELCOME10','percent'=>10,'active'=>true]],'about'=>'We believe every entrance deserves a little personality. Unique Mirror brings thoughtful design and personal craftsmanship to nameplates for homes and workspaces.','faq'=>[['q'=>'Can I personalise my nameplate?','a'=>'Yes. Choose a design, add your name and house number, then select your size, material and finish.'],['q'=>'Will I approve the design before production?','a'=>'Yes. We share final artwork for your approval before making your nameplate.'],['q'=>'How long does delivery take?','a'=>'Production usually takes 7–12 working days after artwork approval. Shipping time depends on your location.']],'policies'=>['Shipping'=>'Shipping charges are displayed at checkout. Production begins after artwork approval. Delivery dates are estimates.','Returns'=>'Personalised products cannot be returned for a change of mind. Contact us within 48 hours of delivery with photos if an item arrives damaged or incorrect.','Privacy'=>'We use your contact details and uploaded artwork to fulfil your order. Wall images are saved only when you choose to attach them. Contact us to request deletion.','Terms'=>'Please check spelling, dimensions and artwork before approval. Changes after production begins may incur additional charges.'],'seo_description'=>'Personalised nameplates for beautiful entrances. Explore Unique Mirror and customise your favourite design.'];
  $db->prepare('INSERT INTO settings VALUES(1,?)')->execute([json_encode($s)]);

 }
 $check=$db->query("SELECT id FROM app_releases WHERE id='admin-only-catalogue-v1'")->fetchColumn();
 if(!$check){
  $legacy=[];for($i=1;$i<=20;$i++)$legacy[]=sprintf('UM-%03d',$i);
  $db->beginTransaction();foreach($legacy as $id){$db->prepare('DELETE FROM products WHERE id=?')->execute([$id]);$db->prepare('DELETE FROM stock_levels WHERE product_id=?')->execute([$id]);$db->prepare('DELETE FROM subscriptions WHERE product_id=?')->execute([$id]);}
  $prefs=json_decode($db->query('SELECT data FROM preferences WHERE id=1')->fetchColumn()?:'{}',true);if(isset($prefs['featured'])){$prefs['featured']=array_values(array_diff($prefs['featured'],$legacy));$db->prepare('UPDATE preferences SET data=? WHERE id=1')->execute([json_encode($prefs)]);}
  $site=json_decode($db->query('SELECT data FROM settings WHERE id=1')->fetchColumn(),true);if(($site['categories']??[])===['Modern','Acrylic','Premium','Classic','Royal']){$site['categories']=[];$db->prepare('UPDATE settings SET data=? WHERE id=1')->execute([json_encode($site)]);}
  $db->prepare('INSERT INTO app_releases VALUES(?)')->execute(['admin-only-catalogue-v1']);$db->commit();
 }

 if(!$db->query("SELECT id FROM app_releases WHERE id='requested-eight-design-drafts-v1'")->fetchColumn()){
  $db->beginTransaction();foreach(json_decode(file_get_contents(__DIR__.'/requested-drafts.json'),true) as $draft)$db->prepare('INSERT INTO products(id,data,active) VALUES(?,?,0) ON CONFLICT(id) DO NOTHING')->execute([$draft['id'],json_encode($draft)]);$db->prepare('INSERT INTO app_releases VALUES(?)')->execute(['requested-eight-design-drafts-v1']);$db->commit();
 }

 if(!$db->query("SELECT id FROM app_releases WHERE id='original-twenty-designs-v1'")->fetchColumn()){
  $db->beginTransaction();foreach(json_decode(file_get_contents(__DIR__.'/original-designs.json'),true) as $concept)$db->prepare('INSERT INTO products(id,data,active) VALUES(?,?,1) ON CONFLICT(id) DO NOTHING')->execute([$concept['id'],json_encode($concept)]);$db->prepare('INSERT INTO app_releases VALUES(?)')->execute(['original-twenty-designs-v1']);$db->commit();
 }


 if(!$db->query("SELECT id FROM app_releases WHERE id='catalogue-prices-v2'")->fetchColumn()){
  $db->beginTransaction();foreach(json_decode(file_get_contents(__DIR__.'/original-designs.json'),true) as $seed){
   $q=$db->prepare('SELECT data FROM products WHERE id=?');$q->execute([$seed['id']]);$raw=$q->fetchColumn();if(!$raw)continue;$current=json_decode($raw,true);
   if(($current['source']??'')==='photoreal-original-mockup'&&!empty($current['quote_only'])&&(float)($current['price']??0)==0){foreach(['price','quote_only','stock','discovery_materials','temporary_price','materials'] as $key)$current[$key]=$seed[$key];$current['description']=str_replace('final materials, dimensions and price are confirmed before production.','final materials and dimensions are confirmed before production.',$current['description']??'');$db->prepare('UPDATE products SET data=? WHERE id=?')->execute([json_encode($current),$current['id']]);$db->prepare('INSERT INTO stock_levels VALUES(?,?) ON CONFLICT(product_id) DO UPDATE SET available=excluded.available')->execute([$current['id'],$current['stock']]);}
  }$db->prepare('INSERT INTO app_releases VALUES(?)')->execute(['catalogue-prices-v2']);$db->commit();
 }

 if(!$db->query("SELECT id FROM app_releases WHERE id='permitted-reference-collection-v1'")->fetchColumn()){
  $db->beginTransaction();foreach(json_decode(file_get_contents(__DIR__.'/reference-collection.json'),true) as $design)$db->prepare('INSERT INTO products(id,data,active) VALUES(?,?,1) ON CONFLICT(id) DO NOTHING')->execute([$design['id'],json_encode($design)]);$db->prepare('INSERT INTO app_releases VALUES(?)')->execute(['permitted-reference-collection-v1']);$db->commit();
 }


 if(!$db->query("SELECT id FROM app_releases WHERE id='customer-editable-references-v1'")->fetchColumn()){
  $db->beginTransaction();foreach(json_decode(file_get_contents(__DIR__.'/customer-references.json'),true,512,JSON_THROW_ON_ERROR) as $design)$db->prepare('INSERT INTO products(id,data,active) VALUES(?,?,1) ON CONFLICT(id) DO NOTHING')->execute([$design['id'],json_encode($design)]);$db->prepare('INSERT INTO app_releases VALUES(?)')->execute(['customer-editable-references-v1']);$db->commit();
 }


 if(!$db->query("SELECT id FROM app_releases WHERE id='premium-metal-concepts-v1'")->fetchColumn()){
  $db->beginTransaction();$prefs=json_decode($db->query('SELECT data FROM preferences WHERE id=1')->fetchColumn()?:'{}',true);$prefs['product_walls']=$prefs['product_walls']??[];
  foreach(json_decode(file_get_contents(__DIR__.'/premium-metals.json'),true,512,JSON_THROW_ON_ERROR) as $design){$db->prepare('INSERT INTO products(id,data,active) VALUES(?,?,1) ON CONFLICT(id) DO NOTHING')->execute([$design['id'],json_encode($design)]);if(!isset($prefs['product_walls'][$design['id']]))$prefs['product_walls'][$design['id']]=$design['presentation_wall'];}
  $db->prepare('INSERT INTO preferences VALUES(1,?) ON CONFLICT(id) DO UPDATE SET data=excluded.data')->execute([json_encode($prefs)]);$db->prepare('INSERT INTO app_releases VALUES(?)')->execute(['premium-metal-concepts-v1']);$db->commit();
 }
 if(!$db->query("SELECT id FROM app_releases WHERE id='catalogue-before-featured-v1'")->fetchColumn()){
  $prefs=json_decode($db->query('SELECT data FROM preferences WHERE id=1')->fetchColumn()?:'{}',true);$list=$prefs['homepage_sections']??null;if(is_array($list)){$at=array_search('catalogue',array_column($list,'id'),true);if($at!==false){$move=[];$keep=[];foreach($list as $i=>$section){if($i<$at&&in_array($section['id'],['styles','bestsellers'],true))$move[]=$section;else $keep[]=$section;}$at=array_search('catalogue',array_column($keep,'id'),true);array_splice($keep,$at+1,0,$move);$prefs['homepage_sections']=$keep;$db->prepare('INSERT INTO preferences VALUES(1,?) ON CONFLICT(id) DO UPDATE SET data=excluded.data')->execute([json_encode($prefs)]);}}$db->prepare('INSERT INTO app_releases VALUES(?)')->execute(['catalogue-before-featured-v1']);
 }

 if(!$db->query("SELECT id FROM app_releases WHERE id='bright-product-walls-v2'")->fetchColumn()){
  $db->beginTransaction();$prefs=json_decode($db->query('SELECT data FROM preferences WHERE id=1')->fetchColumn()?:'{}',true);$walls=$prefs['product_walls']??[];
  foreach($db->query('SELECT id FROM products')->fetchAll(PDO::FETCH_COLUMN) as $id){$index=hexdec(substr(hash('sha256',$id),0,6))%10+1;$frame=$walls[$id]??[];$defaultX=$index===9?.57:($index===4?.48:.5);$defaultScale=$index===9?.64:($index===4?.60:.66);$walls[$id]=['image'=>'/assets/wall-entrance-'.str_pad((string)$index,2,'0',STR_PAD_LEFT).'.webp','x'=>($frame['x']??.5)==.5?$defaultX:$frame['x'],'y'=>($frame['y']??.5)==.5?.46:$frame['y'],'scale'=>($frame['scale']??.8)==.8?$defaultScale:$frame['scale']];}
  $prefs['product_walls']=$walls;$db->prepare('INSERT INTO preferences VALUES(1,?) ON CONFLICT(id) DO UPDATE SET data=excluded.data')->execute([json_encode($prefs)]);$db->prepare('INSERT INTO app_releases VALUES(?)')->execute(['bright-product-walls-v2']);$db->commit();
 }

 if(!$db->query("SELECT id FROM app_releases WHERE id='signature-cutout-steel-v1'")->fetchColumn()){
  $db->beginTransaction();$prefs=json_decode($db->query('SELECT data FROM preferences WHERE id=1')->fetchColumn()?:'{}',true);
  foreach(json_decode(file_get_contents(__DIR__.'/khurana-reference.json'),true,512,JSON_THROW_ON_ERROR) as $design){$db->prepare('INSERT INTO products(id,data,active) VALUES(?,?,1) ON CONFLICT(id) DO NOTHING')->execute([$design['id'],json_encode($design)]);if(!isset($prefs['product_walls'][$design['id']]))$prefs['product_walls'][$design['id']]=$design['presentation_wall'];}
  $db->prepare('INSERT INTO preferences VALUES(1,?) ON CONFLICT(id) DO UPDATE SET data=excluded.data')->execute([json_encode($prefs)]);$db->prepare('INSERT INTO app_releases VALUES(?)')->execute(['signature-cutout-steel-v1']);$db->commit();
 }

 if(!$db->query("SELECT id FROM app_releases WHERE id='decorative-brass-collection-v1'")->fetchColumn()){
  $db->beginTransaction();$prefs=json_decode($db->query('SELECT data FROM preferences WHERE id=1')->fetchColumn()?:'{}',true);
  foreach(json_decode(file_get_contents(__DIR__.'/brass-fonts.json'),true) as $font)$db->prepare('INSERT INTO font_library VALUES(?,?,1) ON CONFLICT(id) DO NOTHING')->execute([$font['id'],json_encode($font)]);
  foreach(json_decode(file_get_contents(__DIR__.'/brass-collection.json'),true) as $design){$db->prepare('INSERT INTO products VALUES(?,?,1) ON CONFLICT(id) DO NOTHING')->execute([$design['id'],json_encode($design)]);if(!isset($prefs['product_walls'][$design['id']]))$prefs['product_walls'][$design['id']]=$design['presentation_wall'];}
  $db->prepare('INSERT INTO preferences VALUES(1,?) ON CONFLICT(id) DO UPDATE SET data=excluded.data')->execute([json_encode($prefs)]);$db->prepare('INSERT INTO app_releases VALUES(?)')->execute(['decorative-brass-collection-v1']);$db->commit();
 }

 return $db;
}
function settings(): array { $s=json_decode(db()->query('SELECT data FROM settings WHERE id=1')->fetchColumn(),true);$q=db()->query('SELECT data FROM preferences WHERE id=1')->fetchColumn();return array_replace($s,['featured'=>[], 'addons'=>[], 'blocked_pins'=>[], 'delivery_days'=>'3–7 business days after dispatch', 'state_delivery'=>[], 'chat_finder_enabled'=>true, 'homepage_sections'=>null, 'product_walls'=>[]],json_decode($q?:'{}',true)); }
function respond(mixed $data,int $code=200): never { http_response_code($code);header('Content-Type: application/json');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit; }
function fail(string $message,int $code=422): never { respond(['error'=>$message],$code); }
function body(): array { $a=json_decode(file_get_contents('php://input'),true);if(!is_array($a))fail('Invalid request.');return $a; }
function clean(mixed $v,int $max=2000): string {return substr(trim((string)$v),0,$max);}
function required(array $d,string $key,int $max=2000): string {$s=clean($d[$key]??'',$max);if($s==='')fail('Please provide '.str_replace('_',' ',$key).'.');return $s;}
function user(): ?array {if(empty($_SESSION['uid']))return null;$q=db()->prepare('SELECT id,name,email,role FROM users WHERE id=?');$q->execute([$_SESSION['uid']]);return $q->fetch(PDO::FETCH_ASSOC)?:null;}
function admin(): array {$u=user();if(!$u||!in_array($u['role'],['admin','staff'],true))fail('Admin sign-in required.',403);return $u;}
function csrf(): void {if(!hash_equals($_SESSION['csrf']??'',$_SERVER['HTTP_X_CSRF_TOKEN']??'')||empty($_SESSION['csrf']))fail('Session expired. Refresh and try again.',403);}
function audit(string $action): void {$u=user();db()->prepare('INSERT INTO audit(actor,action) VALUES(?,?)')->execute([$u['email']??'guest',$action]);}
function notify(string $email,string $subject,string $message): void {db()->prepare('INSERT INTO notifications(email,subject,body) VALUES(?,?,?)')->execute([$email,$subject,$message]);}
function limit(string $scope,int $max=10): void {
 $key=hash('sha256',$scope.($_SERVER['REMOTE_ADDR']??'local'));$now=time();
 db()->prepare('INSERT INTO rate_limits VALUES(?,1,?) ON CONFLICT(key) DO UPDATE SET attempts=CASE WHEN expires < ? THEN 1 ELSE attempts+1 END, expires=CASE WHEN expires < ? THEN ? ELSE expires END')->execute([$key,$now+900,$now,$now,$now+900]);
 $q=db()->prepare('SELECT attempts FROM rate_limits WHERE key=?');$q->execute([$key]);if($q->fetchColumn()>$max)fail('Too many attempts. Try again in 15 minutes.',429);
}
function product(string $id,bool $inactive=false): array {$q=db()->prepare('SELECT data,active FROM products WHERE id=?');$q->execute([$id]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r||(!$inactive&&!$r['active']))fail('Product unavailable.',404);$p=json_decode($r['data'],true);if(isset($p['template'])&&function_exists('normalise_legacy_layout'))$p['template']=normalise_legacy_layout($p['template']);$stock=db()->prepare('SELECT available FROM stock_levels WHERE product_id=?');$stock->execute([$id]);$level=$stock->fetchColumn();if($level!==false)$p['stock']=(int)$level;return $p;}
function email_field(array $d): string {$e=strtolower(required($d,'email',254));if(!filter_var($e,FILTER_VALIDATE_EMAIL))fail('Enter a valid email address.');return $e;}
function phone_field(array $d): string {$p=required($d,'phone',20);if(!preg_match('/^\+?[\d\s-]{10,18}$/',$p))fail('Enter a valid phone number.');return $p;}
function public_settings(): array {$s=settings();unset($s['coupons']);return $s;}

function profile(int $id): array {$q=db()->prepare('SELECT data FROM profiles WHERE user_id=?');$q->execute([$id]);return array_replace(['verified'=>false,'addresses'=>[]],json_decode($q->fetchColumn()?:'{}',true));}
function save_profile(int $id,array $data): void {db()->prepare('INSERT INTO profiles VALUES(?,?) ON CONFLICT(user_id) DO UPDATE SET data=excluded.data')->execute([$id,json_encode($data)]);}
function public_product(array $p): array {if(isset($p['template'])&&function_exists('normalise_legacy_layout'))$p['template']=normalise_legacy_layout($p['template']);$stock=db()->prepare('SELECT available FROM stock_levels WHERE product_id=?');$stock->execute([$p['id']]);$level=$stock->fetchColumn();if($level!==false)$p['stock']=(int)$level;if(preg_match('#^/assets/product-(\d+)\.jpg$#',$p['image']??'',$m))$p['image']='/assets/preview-'.$m[1].'.webp';if(function_exists('finder_meta'))$p['finder_meta']=finder_meta($p);unset($p['original_id']);if(isset($p['gallery']))foreach($p['gallery'] as &$photo)unset($photo['original_id']);unset($photo); if(isset($p['template']))unset($p['template']['original_id']);if(isset($p['image_variants']))foreach($p['image_variants'] as &$variant)unset($variant['template']['original_id']);unset($variant);return $p;}
function authenticated(): array {$u=user();if(!$u)fail('Please sign in before placing an order.',401);return $u;}
function verification_link(array $u): void {$token=bin2hex(random_bytes(32));db()->prepare('INSERT INTO verification VALUES(?,?,?)')->execute([hash('sha256',$token),$u['id'],time()+86400]);notify($u['email'],'Verify your email','Verify your email within 24 hours: /#/verify/'.$token);}
function public_profile(int $id): array {$p=profile($id);$p['two_step']=!empty($p['totp_secret']);unset($p['totp_secret']);return $p;}
function totp_code(string $secret,int $time): string {$alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits='';foreach(str_split($secret) as $c)$bits.=str_pad(decbin(strpos($alphabet,$c)),5,'0',STR_PAD_LEFT);$key='';foreach(str_split($bits,8) as $chunk)if(strlen($chunk)===8)$key.=chr(bindec($chunk));$hash=hash_hmac('sha1',pack('N2',0,(int)floor($time/30)),$key,true);$off=ord($hash[19])&15;$value=unpack('N',substr($hash,$off,4))[1]&0x7fffffff;return str_pad((string)($value%1000000),6,'0',STR_PAD_LEFT);}
function totp_valid(string $secret,string $code): bool {foreach([-30,0,30] as $offset)if(hash_equals(totp_code($secret,time()+$offset),$code))return true;return false;}

function india_states(): array {return ['Andaman and Nicobar Islands','Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chandigarh','Chhattisgarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Goa','Gujarat','Haryana','Himachal Pradesh','Jammu and Kashmir','Jharkhand','Karnataka','Kerala','Ladakh','Lakshadweep','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Puducherry','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal'];}
function delivery_for_pin(string $pin): array {
 if(!preg_match('/^[1-9][0-9]{5}$/',$pin))fail('Enter a valid six-digit Indian PIN code.');
 static $pins=null;$pins??=json_decode(file_get_contents(__DIR__.'/india-pins.json'),true);$region=$pins[$pin]??null;if(!$region)fail('PIN code not found. Please check your Indian postal PIN code.');
 $s=settings();$rule=$s['state_delivery'][$region]??null;$estimate=$s['delivery_days'];$dates=null;
 if($rule){$min=(int)$rule['min'];$max=(int)$rule['max'];$estimate=$min.'–'.$max.' calendar days after dispatch';$dates=['from'=>gmdate('Y-m-d',time()+$min*86400),'to'=>gmdate('Y-m-d',time()+$max*86400)];}
 return ['available'=>!in_array($pin,$s['blocked_pins'],true),'state'=>$region,'estimate'=>$estimate,'dates_if_dispatched_today'=>$dates,'shipping'=>$s['shipping'],'note'=>'Production time is additional. Arrival dates depend on actual dispatch.'];
}

function text_line(mixed $value,int $max=100): string {preg_match_all('/./us',trim((string)$value),$chars);return implode('',array_slice($chars[0]??[],0,$max));}
