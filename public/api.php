<?php
require __DIR__.'/../app/bootstrap.php';
try {
 db();$action=$_GET['action']??'bootstrap';$method=$_SERVER['REQUEST_METHOD'];
 if($method==='POST')csrf();
 require __DIR__.'/../app/features.php';
 if($action==='bootstrap'){
  $_SESSION['csrf']??=bin2hex(random_bytes(24));$p=db()->query('SELECT data FROM products WHERE active=1')->fetchAll(PDO::FETCH_COLUMN);
  respond(['csrf'=>$_SESSION['csrf'],'settings'=>public_settings(),'fonts'=>font_catalogue(true),'products'=>array_map(fn($r)=>public_product(json_decode($r,true)),$p),'user'=>user(),'profile'=>user()?public_profile((int)user()['id']):null,'setup_required'=>(int)db()->query("SELECT count(*) FROM users WHERE role='admin'")->fetchColumn()===0]);
 }
 if($action==='image'){
  $check=db()->prepare('SELECT id FROM media WHERE original_id=?');$check->execute([$_GET['id']??'']);if($check->fetchColumn()){if(admin()['role']!=='admin')fail('Administrator access required.',403);}
  $q=db()->prepare('SELECT mime,data FROM uploads WHERE id=?');$q->execute([$_GET['id']??'']);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)fail('Image not found.',404);
  header('Content-Type: '.$r['mime']);header('Cache-Control: private, no-store');echo $r['data'];exit;
 }
 if($action==='auth'){
  $d=body();$type=$d['type']??'login';limit('auth',30);
  if($type==='logout'){$_SESSION=[];session_regenerate_id(true);respond(['ok'=>true]);}
  if($type==='setup'){
   if(db()->query("SELECT count(*) FROM users WHERE role='admin'")->fetchColumn())fail('Setup already completed.',403);
   $expected=getenv('SETUP_KEY');if(!$expected||!hash_equals($expected,required($d,'setup_key')))fail('Invalid setup key.',403);
  }
  $email=email_field($d);$password=required($d,'password',200);
  if(in_array($type,['register','setup'],true)){
   if(strlen($password)<10)fail('Use a password of at least 10 characters.');
   $name=required($d,'name',100);$role=$type==='setup'?'admin':'customer';
   try{db()->prepare('INSERT INTO users(name,email,password,role) VALUES(?,?,?,?)')->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),$role]);}catch(PDOException $e){fail('An account with this email already exists.');}
   $_SESSION['uid']=(int)db()->lastInsertId();
  }else{
   $q=db()->prepare('SELECT * FROM users WHERE email=?');$q->execute([$email]);$u=$q->fetch(PDO::FETCH_ASSOC);
   if(!$u||!password_verify($password,$u['password']))fail('Email or password is incorrect.',401);$security=profile((int)$u['id']);if(!empty($security['totp_secret'])&&!totp_valid($security['totp_secret'],clean($d['otp']??'',6)))fail('Enter your six-digit authenticator code.');$_SESSION['uid']=$u['id'];
  }
  session_regenerate_id(true);audit('Signed in');if($type==='register')verification_link(user());respond(['user'=>user()]);
 }
 if($action==='reset-request'){
  limit('reset',5);$d=body();$email=email_field($d);$q=db()->prepare('SELECT id FROM users WHERE email=?');$q->execute([$email]);
  if($id=$q->fetchColumn()){$token=bin2hex(random_bytes(32));db()->prepare('INSERT INTO reset_tokens VALUES(?,?,?)')->execute([hash('sha256',$token),$id,time()+1800]);notify($email,'Reset your password','Use this reset link within 30 minutes: /#/reset/'.$token);}
  respond(['message'=>'If that account exists, reset instructions have been queued. In this test site, admin can view the notification outbox.']);
 }
 if($action==='reset'){
  limit('reset-use',10);$d=body();$q=db()->prepare('SELECT user_id FROM reset_tokens WHERE token=? AND expires>?');$hash=hash('sha256',required($d,'token'));$q->execute([$hash,time()]);$id=$q->fetchColumn();if(!$id)fail('Reset link is invalid or expired.');$password=required($d,'password',200);if(strlen($password)<10)fail('Use at least 10 characters.');
  db()->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);db()->prepare('DELETE FROM reset_tokens WHERE user_id=?')->execute([$id]);respond(['ok'=>true]);
 }
 if($action==='upload'){
  limit('upload',50);$d=body();$str=required($d,'image',8000000);if(!preg_match('#^data:image/(jpeg|png|webp);base64,(.+)$#s',$str,$m))fail('Use a JPG, PNG or WebP image.');
  $bytes=base64_decode($m[2],true);if(!$bytes||strlen($bytes)>5*1024*1024)fail('Image must be smaller than 5 MB.');$info=getimagesizefromstring($bytes);if(!$info||!in_array($info['mime'],['image/jpeg','image/png','image/webp'],true)||$info[0]*$info[1]>40000000)fail('Invalid or oversized image.');
  $id=bin2hex(random_bytes(20));db()->prepare('INSERT INTO uploads(id,mime,data) VALUES(?,?,?)')->execute([$id,$info['mime'],$bytes]);respond(['url'=>'/api.php?action=image&id='.$id]);
 }
 if($action==='quote'||$action==='checkout'){
  $d=body();$s=settings();if($action==='checkout'){$buyer=authenticated();$d['email']=$buyer['email'];$key=required($d,'idempotency_key',100);$q=db()->prepare('SELECT data,hash FROM checkout_keys WHERE key=? AND user_id=?');$q->execute([$key,$buyer['id']]);if($prev=$q->fetch(PDO::FETCH_ASSOC)){if(!hash_equals($prev['hash'],hash('sha256',json_encode($d))))fail('Checkout details changed. Start a fresh checkout attempt.',409);respond(json_decode($prev['data'],true));}}
  $lines=$d['items']??[];if(!$lines||count($lines)>30)fail('Add a product to your bag.');$items=[];$subtotal=0;
  foreach($lines as $line){
   $p=product(clean($line['id']??''));if(!empty($p['quote_only']))fail('A selling price must be confirmed for this design before checkout.');$qty=(int)($line['quantity']??1);if($qty<1||$qty>20||$qty>($p['stock']??100))fail('Requested quantity is unavailable.');
   $opts=$line['options']??[];$price=(float)$p['price'];$chosen=[];
   foreach(['sizes'=>'size','materials'=>'material','finishes'=>'finish'] as $list=>$field){$found=false;foreach($p[$list] as $v){if($v['label']===($opts[$field]??$p[$list][0]['label'])){$chosen[$field]=$v['label'];$price+=(float)$v['extra'];$found=true;break;}}if(!$found)fail('Select an available '.$field.'.');}
   if(!empty($opts['variant_id'])){$variant=null;foreach($p['image_variants']??[] as $candidate)if($candidate['id']===$opts['variant_id']){$variant=$candidate;break;}if(!$variant)fail('This product variant is unavailable. Please choose again.');$price+=(float)$variant['extra'];$chosen['variant_id']=$variant['id'];$chosen['variant_label']=$variant['label'];}
   $color=$opts['color']??$p['colors'][0];if(!in_array($color,$p['colors'],true))fail('Select an available colour.');$chosen['color']=$color;
   foreach(['text','house','font','language','mounting','instructions','wall_preview','design_preview','design','additional_text','spelling_confirmed'] as $field)$chosen[$field]=clean($opts[$field]??'', in_array($field,['design','additional_text'])?200000:2000);
   if($chosen['additional_text']!==''){$extra=json_decode($chosen['additional_text'],true);if(!is_array($extra))fail('Invalid additional text.');$allowed=array_column(array_filter($p['template']['text_layers']??[],fn($layer)=>($layer['role']??'')==='extra'),'key');$safe=[];foreach($extra as $extraKey=>$value){if(!in_array($extraKey,$allowed,true)||!is_scalar($value))fail('Choose a valid additional name field.');$safe[$extraKey]=text_line($value,2000);}$chosen['additional_text']=json_encode($safe,JSON_UNESCAPED_UNICODE);}
   $chosen=personalisation_rules($p,$chosen,$action==='checkout');
   foreach(['wall_preview','design_preview'] as $previewField)if($chosen[$previewField]!==''&&!preg_match('#^/api.php\?action=image&id=[a-f0-9]{40}$#',$chosen[$previewField]))fail('Invalid preview image.');
   if($action==='checkout'&&($p['template']['layout_version']??1)!==2&&$chosen['text']==='')fail('Enter the name for your nameplate.');
   $items[]=['id'=>$p['id'],'name'=>$p['name'],'image'=>($chosen['design_preview']?:$p['image']),'quantity'=>$qty,'unit_price'=>$price,'options'=>$chosen];$subtotal+=$price*$qty;
  }
  $quantities=[];foreach($items as $item)$quantities[$item['id']]=($quantities[$item['id']]??0)+$item['quantity'];foreach($quantities as $pid=>$amount)if($amount>(product($pid)['stock']??100))fail('Combined quantity exceeds available stock.');
  $coupon=strtoupper(clean($d['coupon']??'',40));$discount=0;
  if($coupon!==''){$found=false;foreach($s['coupons'] as $c)if($c['active']&&strtoupper($c['code'])===$coupon){$discount=round($subtotal*$c['percent']/100,2);$found=true;break;}if(!$found)fail('Coupon is invalid or inactive.');}
  $extras=[];foreach(array_unique($d['addons']??[]) as $aid){foreach($s['addons'] as $addon)if(($addon['id']??'')===$aid&&!empty($addon['active'])){$extras[]=$addon;$subtotal+=(float)$addon['price'];}}
  $shipping=($s['free_shipping_above']>0&&$subtotal>=$s['free_shipping_above'])?0:(float)$s['shipping'];$tax=round(($subtotal-$discount)*$s['tax_percent']/100,2);$total=round($subtotal-$discount+$shipping+$tax,2);$quote=compact('items','subtotal','discount','shipping','tax','total','coupon','extras');
  if($action==='quote')respond($quote);
  limit('checkout',30);$customer=['name'=>required($d,'name',100),'email'=>email_field($d),'phone'=>phone_field($d),'address'=>required($d,'address',500),'city'=>required($d,'city',100),'state'=>required($d,'state',100),'pincode'=>required($d,'pincode',6)];if(!preg_match('/^\d{6}$/',$customer['pincode']))fail('Enter a six-digit Indian PIN code.');$delivery=delivery_for_pin($customer['pincode']);if(!$delivery['available'])fail('Delivery is currently unavailable for this PIN code.');$customer['state']=$delivery['state'];if(empty($d['consent']))fail('Please accept the custom-order terms.');
  $payment=$d['payment']??'test';if($payment==='test'&&!$s['sandbox'])fail('Test payments are disabled.');if($payment==='cod'&&!$s['cod'])fail('Cash on delivery is disabled.');if(!in_array($payment,['test','cod']))fail('Payment method is not configured.');
  $id='UM-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));$token=bin2hex(random_bytes(24));$u=user();$data=$quote+['delivery'=>$delivery,'gift'=>['message'=>clean($d['gift_message']??'',300),'hide_price'=>!empty($d['hide_price'])],'customer'=>$customer,'payment'=>$payment==='test'?'Test payment — no money collected':'Cash on delivery','payment_status'=>$payment==='test'?'Test paid':'Pending','tracking'=>'','artwork'=>'','approval'=>'Pending artwork','history'=>[['status'=>'Order received','at'=>date(DATE_ATOM)]],'test'=>$payment==='test'];
  db()->beginTransaction();foreach($items as $i){$p=product($i['id']);db()->prepare('INSERT INTO stock_levels VALUES(?,?) ON CONFLICT(product_id) DO NOTHING')->execute([$i['id'],$p['stock']]);db()->prepare('UPDATE stock_levels SET available=available-? WHERE product_id=?')->execute([$i['quantity'],$i['id']]);$p['stock']-=$i['quantity'];db()->prepare('UPDATE products SET data=? WHERE id=?')->execute([json_encode($p),$i['id']]);}
  db()->prepare('INSERT INTO orders(id,token,email,user_id,kind,status,data) VALUES(?,?,?,?,?,?,?)')->execute([$id,$token,$customer['email'],$u['id']??null,'catalogue','Order received',json_encode($data)]);notify($customer['email'],'Order '.$id.' received','Your order has been received. Track it at /#/order/'.$id.'/'.$token);$receipt=['id'=>$id,'token'=>$token,'data'=>$data];db()->prepare('INSERT INTO checkout_keys VALUES(?,?,?,?)')->execute([$key,$buyer['id'],hash('sha256',json_encode($d)),json_encode($receipt)]);db()->commit();respond($receipt);
 }
 if($action==='custom'){
  limit('custom',15);$d=body();$customer=['name'=>required($d,'name',100),'email'=>email_field($d),'phone'=>phone_field($d)];$details=['idea'=>required($d,'idea',3000),'text'=>required($d,'text',120),'dimensions'=>clean($d['dimensions']??'',100),'material'=>clean($d['material']??'',100),'budget'=>clean($d['budget']??'',100),'reference'=>clean($d['reference']??'',200),'customer'=>$customer,'agreed_price'=>0,'artwork'=>'','approval'=>'Pending artwork','tracking'=>'','history'=>[['status'=>'Awaiting WhatsApp confirmation','at'=>date(DATE_ATOM)]]];
  $id='CU-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));$token=bin2hex(random_bytes(24));$u=user();db()->prepare('INSERT INTO orders(id,token,email,user_id,kind,status,data) VALUES(?,?,?,?,?,?,?)')->execute([$id,$token,$customer['email'],$u['id']??null,'custom','Awaiting WhatsApp confirmation',json_encode($details)]);
  $msg="Custom nameplate request $id\nName: {$customer['name']}\nNameplate text: {$details['text']}\nIdea: {$details['idea']}\nDimensions: {$details['dimensions']}\nMaterial: {$details['material']}\nBudget: {$details['budget']}";notify($customer['email'],'Custom request '.$id.' saved','Your request has been saved. Continue on WhatsApp to discuss your design.');respond(['id'=>$id,'token'=>$token,'whatsapp'=>'https://wa.me/'.preg_replace('/\D/','',settings()['whatsapp']).'?text='.rawurlencode($msg)]);
 }
 if($action==='orders'){
  $u=user();if(!$u)fail('Sign in to view your orders.',401);$q=db()->prepare('SELECT * FROM orders WHERE user_id=? OR (email=? AND ?=1) ORDER BY created DESC');$q->execute([$u['id'],$u['email'],profile((int)$u['id'])['verified']?1:0]);respond($q->fetchAll(PDO::FETCH_ASSOC));
 }
 if($action==='order'||$action==='approve'||$action==='review'){
  $d=$method==='POST'?body():$_GET;$q=db()->prepare('SELECT * FROM orders WHERE id=?');$q->execute([clean($d['id']??'')]);$o=$q->fetch(PDO::FETCH_ASSOC);$u=user();
  if(!$o||(!hash_equals($o['token'],(string)($d['token']??''))&&(!$u||($u['role']!=='admin'&&$u['id']!=$o['user_id']&&(!profile((int)$u['id'])['verified']||$u['email']!==$o['email'])))))fail('Order not found. Use your private tracking link or sign in.',404);
  $o['data']=json_decode($o['data'],true);
  if($action==='approve'){
   if((int)($d['version']??0)!==(int)($o['data']['artwork_version']??1))fail('Artwork changed. Refresh and review the latest version.',409);
   if(!empty($d['approved'])&&empty($d['spelling_confirmed']))fail('Confirm the exact spelling before approval.');
   if($o['status']!=='Awaiting artwork approval'||empty($o['data']['artwork']))fail('Artwork is not ready for approval.');
   if(!empty($d['approved']))$o['data']['approved_version']=$o['data']['artwork_version']??1;else unset($o['data']['approved_version']);$o['data']['spelling_confirmed']=!empty($d['spelling_confirmed']);
   $o['data']['approval']=!empty($d['approved'])?'Approved':'Changes requested';$o['data']['approval_note']=clean($d['note']??'');$status=!empty($d['approved'])?'Artwork approved':'Design revision requested';$o['data']['history'][]=['status'=>$status,'at'=>date(DATE_ATOM)];db()->prepare('UPDATE orders SET status=?,data=? WHERE id=?')->execute([$status,json_encode($o['data']),$o['id']]);notify($o['email'],'Artwork update for '.$o['id'],$status);respond(['ok'=>true]);
  }
  if($action==='review'){
   if($o['status']!=='Delivered')fail('Reviews are available after delivery.');$pid=required($d,'product_id');if(!in_array($pid,array_column($o['data']['items']??[],'id')))fail('Product not in this order.');$rating=(int)($d['rating']??0);if($rating<1||$rating>5)fail('Choose 1–5 stars.');
   try{db()->prepare('INSERT INTO reviews(order_id,product_id,name,rating,body) VALUES(?,?,?,?,?)')->execute([$o['id'],$pid,$o['data']['customer']['name'],$rating,required($d,'body',1500)]);}catch(PDOException $e){fail('You have already reviewed this item.');}if(!empty($d['photo']))db()->prepare('INSERT INTO review_photos VALUES(?,?)')->execute([(int)db()->lastInsertId(),clean($d['photo'],200)]);respond(['ok'=>true]);
  }
  if(!$u||!in_array($u['role'],['admin','staff'],true))unset($o['data']['admin_note']);
  respond($o);
 }
 if($action==='reviews'){ $q=db()->prepare('SELECT r.name,r.rating,r.body,p.image AS photo FROM reviews r LEFT JOIN review_photos p ON p.review_id=r.id WHERE approved=1 AND product_id=? ORDER BY r.id DESC');$q->execute([$_GET['id']??'']);respond($q->fetchAll(PDO::FETCH_ASSOC)); }
 if($action==='saved'){
  $u=user();if(!$u)fail('Sign in to sync your saved designs.',401);if($method==='POST'){$d=body();db()->prepare('INSERT INTO saved VALUES(?,?) ON CONFLICT(user_id) DO UPDATE SET data=excluded.data')->execute([$u['id'],json_encode($d)]);respond(['ok'=>true]);}$q=db()->prepare('SELECT data FROM saved WHERE user_id=?');$q->execute([$u['id']]);respond(json_decode($q->fetchColumn()?:'{}',true));
 }
 if(str_starts_with($action,'admin')){
  $adminUser=admin();
  if($adminUser['role']==='staff'&&!in_array($action,['admin-data','admin-order'],true))fail('This action requires an administrator.',403);
  if($action==='admin-data'){
   $result=['orders'=>db()->query('SELECT * FROM orders ORDER BY created DESC')->fetchAll(PDO::FETCH_ASSOC),'products'=>array_map(fn($r)=>product(json_decode($r,true)['id'],true),db()->query('SELECT data FROM products')->fetchAll(PDO::FETCH_COLUMN)),'settings'=>settings(),'audit'=>db()->query('SELECT * FROM audit ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC),'notifications'=>db()->query('SELECT * FROM notifications ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC),'reviews'=>db()->query('SELECT r.*,p.image AS photo FROM reviews r LEFT JOIN review_photos p ON p.review_id=r.id ORDER BY r.id DESC')->fetchAll(PDO::FETCH_ASSOC),'users'=>db()->query('SELECT id,name,email,role,created FROM users')->fetchAll(PDO::FETCH_ASSOC)];if($adminUser['role']==='staff'){$result['settings']=public_settings();$result['notifications']=[];$result['users']=[];$result['audit']=[];$result['reviews']=[];}respond($result);
  }
  if($action==='admin-backup'){
   audit('Downloaded database backup');$file=STORAGE.'/backup-'.bin2hex(random_bytes(5)).'.sqlite';db()->exec('VACUUM INTO '.db()->quote($file));header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="unique-mirror-backup.sqlite"');readfile($file);unlink($file);exit;
  }
  $d=body();
  if($action==='admin-product'){
   if(isset($d['presentation_wall']))$d['presentation_wall']=validate_product_walls(['product'=>$d['presentation_wall']])['product'];$threshold=$d['low_stock_threshold']??5;if(!is_numeric($threshold)||!is_finite((float)$threshold)||(float)$threshold!=(int)$threshold)fail('Enter a whole-number stock alert threshold.');$d['low_stock_threshold']=(int)$threshold;if($d['low_stock_threshold']<0||$d['low_stock_threshold']>1000)fail('Stock alert threshold must be between 0 and 1000.');$reelSettings=isset($d['reel_config'])?validate_reel_settings($d['reel_config']):null;unset($d['reel_config']);$p=$d;$p['id']=clean($d['id']??'',60)?:'UM-'.strtoupper(bin2hex(random_bytes(4)));$p['name']=required($d,'name',120);$p['description']=required($d,'description',4000);$p['category']=required($d,'category',60);$p['price']=round((float)($d['price']??0),2);$p['stock']=(int)($d['stock']??0);if($p['price']<0||$p['stock']<0||(!empty($d['active'])&&$p['price']==0&&empty($d['quote_only'])))fail('Set a selling price, or enable Price on request before publishing.');$p['quote_only']=$p['price']>0?false:!empty($d['quote_only']);
   if(!str_starts_with($p['image']??'','/assets/')&&!preg_match('#^/api.php\?action=image&id=[a-f0-9]{40}$#',$p['image']??''))fail('Upload a product image.');
   foreach(['sizes','materials','finishes'] as $field){if(empty($p[$field])||!is_array($p[$field]))fail('Add at least one '.$field.' option.');foreach($p[$field] as $v)if(empty($v['label'])||!isset($v['extra'])||!is_numeric($v['extra'])||$v['extra']<0)fail('Variant labels and nonnegative extra prices are required.');}
   if(empty($p['colors'])||!is_array($p['colors']))fail('Add a colour.');
   foreach(['finder_styles','finder_colours','finder_keywords'] as $field)if(isset($p[$field])){if(!is_array($p[$field])||count($p[$field])>30)fail('Use up to thirty finder tags per field.');$p[$field]=array_values(array_unique(array_filter(array_map(fn($v)=>clean(is_scalar($v)?$v:'',60),$p[$field]))));}
   $p['discovery_materials']=array_values(array_intersect(['Metal','Glass','Wood'],$d['discovery_materials']??[]));
   $p['image_variants']=$d['image_variants']??[];if(!is_array($p['image_variants'])||count($p['image_variants'])>52)fail('Add up to fifty-two image variants.');$seen=[];
   foreach($p['image_variants'] as &$variant){if(!is_array($variant))fail('Invalid variant.');$vid=required($variant,'id',60);if(!preg_match('/^[a-zA-Z0-9_-]+$/',$vid)||in_array($vid,$seen,true))fail('Variant IDs must be unique.');$seen[]=$vid;$variant['label']=required($variant,'label',80);$variant['extra']=(float)($variant['extra']??0);if(!is_finite($variant['extra'])||$variant['extra']<0||$variant['extra']>1000000)fail('Enter a valid variant extra price.');if(!preg_match('/^#[a-f0-9]{6}$/i',$variant['color']??''))fail('Choose a valid variant swatch colour.');$url=$variant['template']['image']??'';if(!preg_match('#^/assets/[a-zA-Z0-9_.-]+$#',$url)&&!preg_match('#^/api.php\?action=image&id=[a-f0-9]{40}$#',$url))fail('Upload a blank image for every variant.');if(empty($variant['template']['blank_confirmed']))fail('Confirm variant images contain no names.');}unset($variant);

   if(isset($p['template']))$p['template']=validate_layout($p['template']);
   if(($p['template']['layout_version']??1)===2)foreach($p['image_variants'] as &$variant){$media=array_intersect_key($variant['template'],array_flip(['image','original_id','blank_confirmed']));$variant['template']=array_replace($p['template'],$media);}unset($variant);
   if(isset($p['template']['text_layers'])&&($p['template']['layout_version']??1)!==2){if(!is_array($p['template']['text_layers'])||count($p['template']['text_layers'])>100)fail('Use up to one hundred text layers.');$keys=[];foreach($p['template']['text_layers'] as &$layer){if(!is_array($layer)||!preg_match('/^[a-zA-Z0-9_-]{1,60}$/',$layer['key']??'')||in_array($layer['key'],$keys,true))fail('Text field keys must be unique.');$keys[]=$layer['key'];if(!in_array($layer['role']??'',['name','house','extra'],true))fail('Invalid text field role.');foreach(['x','y'] as $axis)if(!isset($layer[$axis])||!is_numeric($layer[$axis])||$layer[$axis]<0||$layer[$axis]>1)fail('Text field positions must be inside the product image.');if(($layer['size']??0)<10||$layer['size']>200||($layer['max_width']??0)<.03||$layer['max_width']>1)fail('Set valid text size and width.');$layer['label']=text_line($layer['label']??'Additional text',60);$layer['default']=text_line($layer['default']??'',100);}unset($layer);}
   if(!empty($d['active'])&&(empty($p['template']['image'])||empty($p['template']['blank_confirmed'])))fail('Upload a blank nameplate template and confirm it has no names before publishing.');if(isset($p['template'])){$p['template']['default_name']='Unique Mirror';$p['template']['default_house']='00';foreach(['name_x','name_y','house_x','house_y'] as $key)if(isset($p['template'][$key])&&($p['template'][$key]<0||$p['template'][$key]>1))fail('Text positions must be inside the nameplate.');}foreach($p['sizes'] as &$size){if(preg_match('/([0-9]+(?:\.[0-9]+)?)\s*(?:×|x|X|by)\s*([0-9]+(?:\.[0-9]+)?)/u',$size['label'],$m)){$size['width']=(float)$m[1];$size['height']=(float)$m[2];}if(empty($p['character_product'])&&(empty($size['width'])||empty($size['height'])||$size['width']<=0||$size['height']<=0))fail('Size labels need width × height, for example 12 × 8 inches.');}unset($size);$p['active']=!empty($p['active'])?1:0;$p['publication']=$p['active']?'published':'draft';db()->prepare('INSERT INTO products VALUES(?,?,?) ON CONFLICT(id) DO UPDATE SET data=excluded.data,active=excluded.active')->execute([$p['id'],json_encode($p),$p['active']]);db()->prepare('INSERT INTO stock_levels VALUES(?,?) ON CONFLICT(product_id) DO UPDATE SET available=excluded.available')->execute([$p['id'],$p['stock']]);if($p['stock']>0&&$p['active']){ $q=db()->prepare('SELECT email FROM subscriptions WHERE product_id=? AND notified=0');$q->execute([$p['id']]);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $email)notify($email,'Back in stock: '.$p['name'],'Your selected design is available: /#/product/'.$p['id']);db()->prepare('UPDATE subscriptions SET notified=1 WHERE product_id=?')->execute([$p['id']]);}if($reelSettings!==null)db()->prepare('INSERT INTO reel_config VALUES(?,?) ON CONFLICT(product_id) DO UPDATE SET data=excluded.data')->execute([$p['id'],json_encode($reelSettings)]);audit('Saved product '.$p['id']);respond(['ok'=>true,'id'=>$p['id']]);
  }
  if($action==='admin-delete-product'){
   $p=product(required($d,'id'),true);$p['active']=0;$p['publication']='archived';db()->prepare('UPDATE products SET active=0,data=? WHERE id=?')->execute([json_encode($p),$p['id']]);audit('Archived product '.$p['id']);respond(['ok'=>true]);
  }
  if($action==='admin-settings'){
   $s=settings();foreach($s as $key=>$v)if(array_key_exists($key,$d))$s[$key]=$d[$key];
   if(!in_array($s['theme'],['original','modern','premium','light'],true))fail('Invalid theme.');if(!preg_match('/^\d{10,15}$/',$s['whatsapp']))fail('WhatsApp number must include country code, digits only.');
   foreach(['shipping','free_shipping_above','tax_percent'] as $f){$s[$f]=(float)$s[$f];if($s[$f]<0)fail('Amounts cannot be negative.');}if($s['tax_percent']>100)fail('Invalid tax percentage.');foreach($s['coupons'] as $c)if($c['percent']<0||$c['percent']>100)fail('Coupon percentage must be 0–100.');
   if($s['logo']!==''&&!preg_match('#^/api.php\?action=image&id=[a-f0-9]{40}$#',$s['logo']))fail('Upload a logo image.');if(!$s['sandbox']&&!$s['cod'])fail('Enable at least one supported payment method.');
   if(array_key_exists('homepage_sections',$d))$s['homepage_sections']=$d['homepage_sections']===null?null:validate_home_sections($d['homepage_sections']);if(array_key_exists('product_walls',$d))$s['product_walls']=validate_product_walls($d['product_walls']);
   $s['chat_finder_enabled']=filter_var($s['chat_finder_enabled'],FILTER_VALIDATE_BOOLEAN);
   if(!is_array($s['state_delivery'])||count($s['state_delivery'])>36)fail('Invalid state delivery settings.');foreach($s['state_delivery'] as $region=>$rule){if(!in_array($region,india_states(),true)||!is_array($rule)||!isset($rule['min'],$rule['max'])||!is_numeric($rule['min'])||!is_numeric($rule['max'])||(int)$rule['min']<1||(int)$rule['max']<(int)$rule['min']||(int)$rule['max']>120)fail('Each state needs a delivery range from 1 to 120 days.');$s['state_delivery'][$region]=['min'=>(int)$rule['min'],'max'=>(int)$rule['max']];}
   foreach($s['addons'] as $addon)if(empty($addon['id'])||empty($addon['name'])||!is_numeric($addon['price'])||$addon['price']<0)fail('Add-ons need a name, unique ID and nonnegative price.');db()->prepare('INSERT INTO preferences VALUES(1,?) ON CONFLICT(id) DO UPDATE SET data=excluded.data')->execute([json_encode(array_intersect_key($s,array_flip(['featured','addons','blocked_pins','delivery_days','state_delivery','chat_finder_enabled','homepage_sections','product_walls'])))]);db()->prepare('UPDATE settings SET data=? WHERE id=1')->execute([json_encode($s)]);audit('Updated site settings');respond(['ok'=>true]);
  }
  if($action==='admin-order'){
   $q=db()->prepare('SELECT * FROM orders WHERE id=?');$q->execute([required($d,'id')]);$o=$q->fetch(PDO::FETCH_ASSOC);if(!$o)fail('Order not found.',404);$data=json_decode($o['data'],true);$status=required($d,'status');
   $allowed=['Awaiting WhatsApp confirmation','WhatsApp confirmed','Quote sent','Quote accepted','Order received','Awaiting artwork approval','Artwork approved','Design revision requested','In production','Quality check','Shipped','Delivered','Cancelled','Refund requested','Refunded'];if(!in_array($status,$allowed,true))fail('Invalid order status.');
   if(in_array($status,['In production','Quality check','Shipped','Delivered'],true)&&!empty($d['artwork'])&&$d['artwork']!==($data['artwork']??''))fail('New artwork must be approved before production.');
   if(in_array($status,['In production','Quality check','Shipped','Delivered'],true)&&($o['status']!==$status||!empty($d['artwork']))&&(($data['approval']??'')!=='Approved'||empty($data['artwork'])||(int)($data['approved_version']??0)!==(int)($data['artwork_version']??1)))fail('Customer approval of the latest artwork is required before production or dispatch.');
   if(!empty($d['artwork'])&&($d['artwork']!==($data['artwork']??''))){$data['artwork_version']=($data['artwork_version']??0)+1;$data['artwork_versions'][]=['version'=>$data['artwork_version'],'image'=>$d['artwork'],'at'=>date(DATE_ATOM)];$data['approval']='Pending artwork';unset($data['approved_version']);}
   if(isset($d['quality_checks'])){if(!is_array($d['quality_checks']))fail('Invalid quality checklist.');$data['quality_checks']=[];foreach(['text','finish','mounting'] as $check)$data['quality_checks'][$check]=filter_var($d['quality_checks'][$check]??false,FILTER_VALIDATE_BOOLEAN);$data['quality_version']=$data['artwork_version']??0;if(!in_array(false,$data['quality_checks'],true))$data['quality_checked_at']=date(DATE_ATOM);else unset($data['quality_checked_at']);}
   if(in_array($status,['Shipped','Delivered'],true)&&$o['status']!==$status&&(empty($data['quality_checked_at'])||(int)($data['quality_version']??0)!==(int)($data['artwork_version']??1)))fail('Complete the quality checklist for the latest artwork before shipping.');
   foreach(['assigned_to','due_date','installation','tracking','courier','tracking_url','artwork','admin_note','payment_status'] as $f)if(isset($d[$f]))$data[$f]=clean($d[$f]);
   if(!empty($data['tracking_url'])&&(!filter_var($data['tracking_url'],FILTER_VALIDATE_URL)||strtolower(parse_url($data['tracking_url'],PHP_URL_SCHEME)??'')!=='https'))fail('Courier tracking links must use a valid HTTPS URL.');
   if(!empty($data['artwork'])&&!preg_match('#^/api.php\?action=image&id=[a-f0-9]{40}$#',$data['artwork']))fail('Upload valid artwork.');
   if($status==='Awaiting artwork approval'&&empty($data['artwork']))fail('Upload artwork before requesting approval.');
   foreach(['advance_due','advance_received'] as $amount)if(isset($d[$amount]))$data[$amount]=max(0,(float)$d[$amount]);
   if(isset($d['agreed_price']))$data['agreed_price']=max(0,(float)$d['agreed_price']);
   if($o['status']!==$status)$data['history'][]=['status'=>$status,'at'=>date(DATE_ATOM)];db()->prepare('UPDATE orders SET status=?,data=? WHERE id=?')->execute([$status,json_encode($data),$o['id']]);notify($o['email'],'Order '.$o['id'].' updated',$status.' — /#/order/'.$o['id'].'/'.$o['token']);audit('Updated order '.$o['id'].' to '.$status);respond(['ok'=>true]);
  }
  if($action==='admin-review'){db()->prepare('UPDATE reviews SET approved=? WHERE id=?')->execute([!empty($d['approved'])?1:0,(int)$d['id']]);audit('Moderated review '.$d['id']);respond(['ok'=>true]);}
  if($action==='admin-user'){
   if(!in_array($d['role']??'',['admin','staff','customer'],true))fail('Invalid role.');$q=db()->prepare('SELECT role FROM users WHERE id=?');$q->execute([(int)$d['id']]);$old=$q->fetchColumn();if($old==='admin'&&$d['role']!=='admin'&&db()->query("SELECT count(*) FROM users WHERE role='admin'")->fetchColumn()<=1)fail('Keep at least one admin.');db()->prepare('UPDATE users SET role=? WHERE id=?')->execute([$d['role'],(int)$d['id']]);audit('Changed role for user '.$d['id']);respond(['ok'=>true]);
  }
 }
 fail('Unknown endpoint.',404);
} catch(Throwable $e) {if(isset($e)&&db()->inTransaction())db()->rollBack();error_log((string)$e);fail('Something went wrong. Please try again.',500);}
