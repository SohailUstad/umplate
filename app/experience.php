<?php
if($action==='share-design'){
 if($method!=='POST')fail('Use a sharing request.',405);limit('share-design',20);$d=body();$p=product(required($d,'id'));$input=$d['options']??[];if(!is_array($input))fail('Invalid design.');$safe=[];foreach(['text','house','font','size','material','finish','color','language','mounting','variant_id','variant_label','design','additional_text'] as $key){if(isset($input[$key])&&!is_scalar($input[$key]))fail('Invalid design field.');$safe[$key]=clean($input[$key]??'',in_array($key,['design','additional_text'],true)?200000:1000);}
 if($safe['variant_id']!==''){$variant=null;foreach($p['image_variants']??[] as $v)if($v['id']===$safe['variant_id'])$variant=$v;if(!$variant)fail('This variant is unavailable.');$p['template']=$variant['template'];$safe['variant_label']=$variant['label'];}
 $safe=personalisation_rules($p,$safe,false);$id=bin2hex(random_bytes(16));$expires=time()+30*86400;db()->prepare('DELETE FROM shared_designs WHERE expires<?')->execute([time()]);db()->prepare('INSERT INTO shared_designs VALUES(?,?,?,?)')->execute([$id,$p['id'],json_encode($safe),$expires]);respond(['id'=>$id,'product_id'=>$p['id'],'expires'=>$expires]);
}
if($action==='shared-design'){
 if($method!=='GET')fail('Use a view request.',405);$id=clean($_GET['id']??'',40);if(!preg_match('/^[a-f0-9]{32}$/',$id))fail('This shared design is unavailable.',404);$q=db()->prepare('SELECT product_id,data,expires FROM shared_designs WHERE id=? AND expires>?');$q->execute([$id,time()]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)fail('This shared design has expired or is unavailable.',404);$p=product($r['product_id']);respond(['product_id'=>$p['id'],'options'=>json_decode($r['data'],true),'expires'=>(int)$r['expires']]);
}
