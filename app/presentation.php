<?php
function validate_home_sections(mixed $sections): array {
 if(!is_array($sections)||count($sections)>9)fail('Invalid homepage sections.');$allowed=['categories','styles','bestsellers','new','gallery','why','recent','continue','catalogue'];$out=[];
 foreach($sections as $s){if(!is_array($s)||!in_array($s['id']??'',$allowed,true)||isset($out[$s['id']]))fail('Use each homepage section once.');$ids=$s['products']??[];if(!is_array($ids)||count($ids)>30)fail('Choose up to thirty products per section.');$out[$s['id']]=['id'=>$s['id'],'title'=>clean($s['title']??'',100),'enabled'=>filter_var($s['enabled']??false,FILTER_VALIDATE_BOOLEAN),'products'=>array_values(array_unique(array_map(fn($id)=>clean(is_scalar($id)?$id:'',60),$ids)))];}return array_values($out);
}
function validate_product_walls(mixed $walls): array {
 if(!is_array($walls)||count($walls)>3000)fail('Invalid product backgrounds.');$out=[];foreach($walls as $id=>$w){if(!is_array($w)||!preg_match('/^[a-zA-Z0-9_-]{1,60}$/',(string)$id))fail('Invalid product background.');$url=$w['image']??'';if(!preg_match('#^/assets/wall-(stone|dark|light|room|(?:bright|entrance)-(?:0[1-9]|10))\.webp$#',$url)&&!preg_match('#^/api.php\?action=image&id=[a-f0-9]{40}$#',$url))fail('Select or upload a wall background.');$safe=['image'=>$url];foreach(['x'=>[.15,.85,.5],'y'=>[.15,.85,.5],'scale'=>[.25,.95,.8]] as $key=>$range){$v=$w[$key]??$range[2];if(!is_numeric($v)||!is_finite((float)$v)||$v<$range[0]||$v>$range[1])fail('Background framing is out of range.');$safe[$key]=(float)$v;}$out[$id]=$safe;}return $out;
}
