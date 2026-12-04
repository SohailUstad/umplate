<?php
// Additional application endpoints, shared by conventional PHP and hosted PHP.
require_once __DIR__.'/finder.php';
require __DIR__.'/design-system.php';
require __DIR__.'/presentation.php';
require __DIR__.'/experience.php';
require __DIR__.'/studio-tools.php';
require __DIR__.'/admin-work.php';
if($action==='finder'){if(empty(settings()['chat_finder_enabled']))fail('The product finder is currently switched off.',403);if($method!=='POST')fail('Use a search request.',405);limit('finder',120);respond(finder_search(body()));}
if($action==='verify'){
 $d=body();$q=db()->prepare('SELECT user_id FROM verification WHERE token=? AND expires>?');$q->execute([hash('sha256',required($d,'token')),time()]);$id=$q->fetchColumn();if(!$id)fail('Verification link is invalid or expired.');$p=profile((int)$id);$p['verified']=true;save_profile((int)$id,$p);db()->prepare('DELETE FROM verification WHERE user_id=?')->execute([$id]);respond(['ok'=>true]);
}
if($action==='verify-send'){$u=authenticated();limit('verify',5);verification_link($u);respond(['message'=>'Verification instructions are in the notification outbox until email delivery is connected.']);}
if($action==='addresses'){
 $u=authenticated();$p=profile((int)$u['id']);if($method==='POST'){$d=body();$addresses=$d['addresses']??[];if(count($addresses)>10)fail('Save up to ten addresses.');$p['addresses']=[];foreach($addresses as $a)$p['addresses'][]=['label'=>clean($a['label']??'Home',40),'name'=>required($a,'name',100),'phone'=>phone_field($a),'address'=>required($a,'address',500),'city'=>required($a,'city',100),'state'=>required($a,'state',100),'pincode'=>required($a,'pincode',6)];save_profile((int)$u['id'],$p);}respond($p['addresses']);
}
if($action==='delivery'){respond(delivery_for_pin(clean($_GET['pin']??'')));}
if($action==='restock'){$d=body();$p=product(required($d,'id'));$email=email_field($d);limit('restock',10);db()->prepare('INSERT INTO subscriptions VALUES(?,?,0) ON CONFLICT(product_id,email) DO UPDATE SET notified=0')->execute([$p['id'],$email]);respond(['ok'=>true]);}
if($action==='requests'){
 $u=authenticated();if($method==='POST'){
  $d=body();limit('support',20);$type=required($d,'type');if(!in_array($type,['support','cancellation','damage'],true))fail('Choose a valid request type.');$oid=required($d,'order_id');$q=db()->prepare('SELECT * FROM orders WHERE id=? AND (user_id=? OR (email=? AND ?=1))');$q->execute([$oid,$u['id'],$u['email'],profile((int)$u['id'])['verified']?1:0]);$o=$q->fetch(PDO::FETCH_ASSOC);if(!$o)fail('Order not found.',404);if($type==='cancellation'&&in_array($o['status'],['In production','Quality check','Shipped','Delivered','Cancelled'],true))fail('Online cancellation requests close when production starts. Contact support for help.');if($type==='damage'&&$o['status']!=='Delivered')fail('Damage claims are available after delivery.');
  $data=['message'=>required($d,'message',3000),'image'=>clean($d['image']??'',200),'replies'=>[]];$id='RQ-'.strtoupper(bin2hex(random_bytes(5)));db()->prepare('INSERT INTO requests(id,user_id,order_id,type,status,data) VALUES(?,?,?,?,?,?)')->execute([$id,$u['id'],$oid,$type,'Open',json_encode($data)]);respond(['id'=>$id]);
 }
 $q=db()->prepare('SELECT * FROM requests WHERE user_id=? ORDER BY created DESC');$q->execute([$u['id']]);respond($q->fetchAll(PDO::FETCH_ASSOC));
}
if($action==='admin-requests'){
 admin();if($method==='POST'){$d=body();$q=db()->prepare('SELECT * FROM requests WHERE id=?');$q->execute([required($d,'id')]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)fail('Request not found.',404);$data=json_decode($r['data'],true);if(!empty($d['reply']))$data['replies'][]=['text'=>clean($d['reply'],3000),'at'=>date(DATE_ATOM)];$status=$d['status']??'Open';if(!in_array($status,['Open','In review','Resolved','Declined'],true))fail('Invalid status.');db()->prepare('UPDATE requests SET status=?,data=? WHERE id=?')->execute([$status,json_encode($data),$r['id']]);audit('Updated request '.$r['id']);respond(['ok'=>true]);}respond(db()->query('SELECT * FROM requests ORDER BY created DESC')->fetchAll(PDO::FETCH_ASSOC));
}
if($action==='design-media'){
 $u=admin();if($u['role']!=='admin')fail('Administrator required.',403);$d=body();$original=required($d,'original',12000000);$preview=required($d,'preview',3000000);$ids=[];
 foreach(['original'=>$original,'preview'=>$preview] as $kind=>$value){if(!preg_match('#^data:image/(png|jpeg|webp);base64,(.+)$#s',$value,$m))fail('Choose a valid image.');$bytes=base64_decode($m[2],true);$info=$bytes?getimagesizefromstring($bytes):false;if(!$info||strlen($bytes)>8*1024*1024)fail('Invalid or oversized image.');if($kind==='preview'&&max($info[0],$info[1])>900)fail('Public preview must be at most 900 pixels.');$id=bin2hex(random_bytes(20));db()->prepare('INSERT INTO uploads(id,mime,data) VALUES(?,?,?)')->execute([$id,$info['mime'],$bytes]);$ids[$kind]=$id;}
 db()->prepare('INSERT INTO media VALUES(?,?,?,?)')->execute([$ids['preview'],$ids['original'],$u['id'],json_encode(['watermark'=>true])]);respond(['image'=>'/api.php?action=image&id='.$ids['preview'],'original_id'=>$ids['original']]);
}
if($action==='two-step'){
 $u=authenticated();limit('two-step',10);$d=body();$p=profile((int)$u['id']);
 if(($d['operation']??'')==='begin'){$alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$secret='';foreach(str_split(random_bytes(20)) as $c)$secret.=$alphabet[ord($c)%32];$_SESSION['totp_pending']=$secret;respond(['secret'=>$secret,'uri'=>'otpauth://totp/UniqueMirror:'.rawurlencode($u['email']).'?secret='.$secret.'&issuer=UniqueMirror']);}
 $secret=($d['operation']??'')==='disable'?($p['totp_secret']??''):($_SESSION['totp_pending']??'');if(!$secret||!totp_valid($secret,required($d,'code',6)))fail('Enter the current six-digit authenticator code.');
 if(($d['operation']??'')==='disable')unset($p['totp_secret']);else $p['totp_secret']=$secret;unset($_SESSION['totp_pending']);save_profile((int)$u['id'],$p);respond(['ok'=>true]);
}

if($action==='quote-accept'){
 $d=body();$q=db()->prepare('SELECT * FROM orders WHERE id=? AND kind=?');$q->execute([required($d,'id'),'custom']);$o=$q->fetch(PDO::FETCH_ASSOC);if(!$o||!hash_equals($o['token'],required($d,'token')))fail('Request not found.',404);if($o['status']!=='Quote sent')fail('There is no quote awaiting acceptance.');$data=json_decode($o['data'],true);if(empty($data['agreed_price'])||empty($d['consent']))fail('Review the quote and confirm acceptance.');$data['quote_accepted_at']=date(DATE_ATOM);$data['history'][]=['status'=>'Quote accepted','at'=>date(DATE_ATOM)];db()->prepare('UPDATE orders SET status=?,data=? WHERE id=?')->execute(['Quote accepted',json_encode($data),$o['id']]);respond(['ok'=>true]);
}

if($action==='price-request'){
 $u=authenticated();limit('price-request',15);$d=body();$p=product(required($d,'id'));if(empty($p['quote_only']))fail('This product already has a selling price. Use website checkout.');$opts=$d['options']??[];$safe=[];foreach(['text','house','font','size','material','finish','color','language','mounting','instructions','design','design_preview','additional_text'] as $field)$safe[$field]=clean($opts[$field]??'', in_array($field,['design','additional_text'])?200000:1000);$safe=personalisation_rules($p,$safe,false);if(($p['template']['layout_version']??1)!==2&&$safe['text']==='')fail('Enter the name for your nameplate.');$snapshot=$safe['design_preview'];if($snapshot!==''&&!preg_match('#^/api.php\?action=image&id=[a-f0-9]{40}$#',$snapshot))fail('Invalid preview.');$id='PQ-'.strtoupper(bin2hex(random_bytes(5)));$data=['message'=>'Price request: '.$p['name'].' — '.$safe['text'].' / '.$safe['house'].' · '.$safe['size'],'product_id'=>$p['id'],'options'=>$safe,'image'=>$snapshot,'replies'=>[]];db()->prepare('INSERT INTO requests(id,user_id,order_id,type,status,data) VALUES(?,?,?,?,?,?)')->execute([$id,$u['id'],$p['id'],'Price enquiry','Open',json_encode($data)]);respond(['id'=>$id]);
}
