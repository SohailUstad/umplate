"""Run against an isolated SQLite database; leaves the preview store untouched."""
import base64,http.cookiejar,json,os,pathlib,socket,subprocess,tempfile,time,urllib.request,urllib.error
ROOT=pathlib.Path(__file__).resolve().parents[1]
PHP=os.environ.get('PHP_BIN','/tmp/php-runtime/root/usr/bin/php8.4')
EXT='/tmp/php-runtime/root/usr/lib/php/20240924'
cmd=[PHP,'-n','-d',f'extension={EXT}/pdo.so','-d',f'extension={EXT}/pdo_sqlite.so'] if '/tmp/' in PHP else [PHP]
checks=0
with tempfile.TemporaryDirectory() as storage:
 env=os.environ.copy();env.update(UM_STORAGE=storage,SETUP_KEY='isolated-test-setup-key',LD_LIBRARY_PATH='/tmp/php-runtime/root/usr/lib/x86_64-linux-gnu')
 server=subprocess.Popen(cmd+['-S','127.0.0.1:3099','-t','public','public/router.php'],cwd=ROOT,env=env,stdout=subprocess.DEVNULL,stderr=open(storage+'/server.log','w'))
 try:
  for _ in range(50):
   try:
    with socket.create_connection(('127.0.0.1',3099),timeout=.1):break
   except OSError:time.sleep(.1)
  def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
  guest=client();adm=client();customer=client()
  def req(c,action,data=None,csrf=None,expected=200):
   global checks
   r=urllib.request.Request('http://127.0.0.1:3099/api.php?action='+action,data=json.dumps(data).encode() if data is not None else None,headers={'Content-Type':'application/json',**({'X-CSRF-Token':csrf} if csrf else {})})
   try:
    with c.open(r) as resp:status=resp.status;raw=resp.read();mime=resp.headers.get('Content-Type','')
   except urllib.error.HTTPError as e:status=e.code;raw=e.read();mime=e.headers.get('Content-Type','')
   if status!=expected:print(pathlib.Path(storage+'/server.log').read_text()[-3500:])
   assert status==expected,(action,status,raw[:500])
   checks+=1
   return json.loads(raw) if 'json' in mime else raw
  g=req(guest,'bootstrap');assert len(g['products'])==60 and all(p['price']>0 and not p.get('quote_only') for p in g['products']);gc=g['csrf']
  first_page=req(guest,'finder',{'filters':{},'limit':10},gc);second_page=req(guest,'finder',{'filters':{},'limit':10,'offset':10},gc);assert first_page['total']==60 and len(first_page['products'])==10 and len(second_page['products'])==10;assert not set(p['id'] for p in first_page['products']).intersection(p['id'] for p in second_page['products'])
  import sqlite3
  fixture=json.loads((ROOT/'tests/fixtures/product.json').read_text());fixture['template']={'image':'/assets/favicon.svg','blank_confirmed':True}
  connection=sqlite3.connect(storage+'/shop.sqlite');connection.execute("DELETE FROM products WHERE id LIKE 'UM-ORIGINAL-%' OR id LIKE 'UM-REFERENCE-%' OR id LIKE 'UM-CUSTOMER-%' OR id LIKE 'UM-METAL-%'");connection.execute('INSERT INTO products VALUES(?,?,1)',[fixture['id'],json.dumps(fixture)]);concept={**g['products'][0],'id':'TEST-QUOTE','quote_only':True,'price':0};connection.execute('INSERT INTO products VALUES(?,?,1)',[concept['id'],json.dumps(concept)]);connection.commit();connection.close()
  p=req(guest,'bootstrap')['products'][0]
  req(guest,'admin-data',expected=403)
  req(guest,'auth',{'type':'login','email':'nobody@example.com','password':'bad'},expected=403)
  a=req(adm,'bootstrap');ac=a['csrf'];req(adm,'auth',{'type':'setup','setup_key':'isolated-test-setup-key','name':'Test Admin','email':'admin@example.test','password':'Testing-Admin-123'},ac)
  req(guest,'auth',{'type':'setup','setup_key':'isolated-test-setup-key','name':'Intruder','email':'i@example.test','password':'Testing-Intruder-123'},gc,403)
  cu=req(customer,'bootstrap');cc=cu['csrf'];req(customer,'auth',{'type':'register','name':'Test Customer','email':'customer@example.test','password':'Testing-Customer-123'},cc)
  req(customer,'admin-data',expected=403)
  opts={'spelling_confirmed':True,'text':'The Test Family','house':'102','size':p['sizes'][1]['label'],'material':p['materials'][1]['label'],'finish':p['finishes'][2]['label'],'color':p['colors'][0],'font':'serif','language':'English','mounting':'Wall screws'}
  item={'id':p['id'],'quantity':2,'price':1,'options':opts};q=req(customer,'quote',{'items':[item],'coupon':'WELCOME10'},cc)
  assert q['subtotal']==2*(p['price']+600+300+700);assert q['discount']==round(q['subtotal']*.1,2)
  req(customer,'quote',{'items':[item],'coupon':'INVALID'},cc,422)
  req(customer,'quote',{'items':[{**item,'options':{**opts,'size':'Invalid'}}]},cc,422)
  detail={'items':[item],'name':'Test Customer','email':'customer@example.test','phone':'9876543210','address':'102 Test Street','city':'Pune','state':'Maharashtra','pincode':'411001','consent':True,'payment':'test','idempotency_key':'integration-attempt-1'}
  req(customer,'checkout',{**detail,'pincode':'xyz'},cc,422)
  order=req(customer,'checkout',detail,cc);oid=order['id'];token=order['token'];assert order['data']['test'] is True
  assert req(customer,'checkout',detail,cc)['id']==oid
  req(customer,'checkout',{**detail,'name':'Changed customer'},cc,409)
  req(guest,'checkout',detail,gc,401)
  assert req(guest,'quote',{'items':[item]},gc)['total']>0
  address={k:detail[k] for k in ['name','phone','address','city','state','pincode']};address['label']='Home'
  req(customer,'addresses',{'addresses':[address]},cc);assert req(customer,'addresses')[0]['city']=='Pune'
  ticket=req(customer,'requests',{'order_id':oid,'type':'support','message':'Please check my mounting kit'},cc)
  req(adm,'admin-requests',{'id':ticket['id'],'status':'In review','reply':'We are checking this for you.'},ac)
  assert req(customer,'requests')[0]['status']=='In review'
  price_request=req(customer,'price-request',{'id':'TEST-QUOTE','quote_only':True,'price':0,'options':{'text':'Khan Family','house':'0503'}},cc);assert price_request['id'].startswith('PQ-')
  req(customer,'quote',{'items':[{'id':'TEST-QUOTE','quote_only':True,'price':0,'quantity':1,'options':{}}]},cc,422)
  req(guest,'requests',expected=401)
  assert req(guest,'delivery&pin=411001')['available'] is True
  req(guest,'restock',{'id':p['id'],'email':'alert@example.test'},gc)
  req(customer,'verify-send',{},cc);vdata=req(adm,'admin-data');verification=next(n for n in vdata['notifications'] if n['subject']=='Verify your email')['body'].split('/#/verify/')[1]
  req(guest,'verify',{'token':verification},gc);assert req(customer,'bootstrap')['profile']['verified'] is True

  req(guest,'order&id='+oid+'&token=bad',expected=404)
  view=req(guest,'order&id='+oid+'&token='+token);assert view['data']['customer']['name']=='Test Customer'
  req(adm,'admin-order',{'id':oid,'status':'In production'},ac,422)
  image='data:image/png;base64,'+base64.b64encode(base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')).decode()
  uploaded=req(adm,'upload',{'image':image},ac)['url'];raw=req(guest,uploaded.split('action=')[1]);assert raw[:8]==b'\x89PNG\r\n\x1a\n'
  media=req(adm,'design-media',{'original':image,'preview':image},ac)
  req(guest,'image&id='+media['original_id'],expected=403)
  assert req(guest,media['image'].split('action=')[1])[:8]==b'\x89PNG\r\n\x1a\n'

  req(guest,'upload',{'image':'data:image/svg+xml;base64,abc'},gc,422)
  personalised={**detail,'idempotency_key':'personalised-preview-attempt','items':[{**item,'options':{**opts,'text':'Khan Family','house':'0503','design_preview':uploaded,'design':json.dumps({'name':'Khan Family','house':'0503','textColor':'#ff0000','border':'double'})}}]}
  receipt=req(customer,'checkout',personalised,cc);assert receipt['data']['items'][0]['image']==uploaded;assert receipt['data']['items'][0]['options']['house']=='0503'
  req(customer,'quote',{'items':[{**item,'options':{**opts,'design_preview':'https://example.com/image.png'}}]},cc,422)

  req(adm,'admin-order',{'id':oid,'status':'Awaiting artwork approval','artwork':uploaded},ac)
  req(guest,'approve',{'id':oid,'token':token,'approved':False,'version':1,'note':'Adjust the spacing'},gc)
  req(adm,'admin-order',{'id':oid,'status':'Awaiting artwork approval','artwork':uploaded},ac)
  req(guest,'approve',{'id':oid,'token':token,'approved':True,'version':99,'spelling_confirmed':True},gc,409)
  req(guest,'approve',{'id':oid,'token':token,'approved':True,'version':1,'spelling_confirmed':True},gc)
  req(adm,'admin-order',{'id':oid,'status':'In production'},ac)
  req(adm,'admin-order',{'id':oid,'status':'Shipped','tracking':'Test Courier · TEST123','quality_checks':{'text':True,'finish':True,'mounting':True}},ac)
  req(adm,'admin-order',{'id':oid,'status':'Delivered'},ac)
  req(guest,'review',{'id':oid,'token':token,'product_id':p['id'],'rating':5,'body':'A lovely nameplate.'},gc)
  rs=req(guest,'reviews&id='+p['id']);assert rs==[]
  data=req(adm,'admin-data');rid=data['reviews'][0]['id'];req(adm,'admin-review',{'id':rid,'approved':True},ac);assert len(req(guest,'reviews&id='+p['id']))==1
  custom=req(guest,'custom',{'name':'Custom Customer','email':'custom@example.test','phone':'9876543210','text':'Our Home','idea':'A floral brass design','reference':uploaded},gc)
  assert 'wa.me/' in custom['whatsapp'];assert custom['id'] in custom['whatsapp'];custom_o=req(guest,'order&id='+custom['id']+'&token='+custom['token']);assert custom_o['status']=='Awaiting WhatsApp confirmation'
  req(adm,'admin-order',{'id':custom['id'],'status':'WhatsApp confirmed','agreed_price':3500},ac)
  req(adm,'admin-order',{'id':custom['id'],'status':'Quote sent','agreed_price':3500,'advance_due':1000},ac)
  req(guest,'quote-accept',{'id':custom['id'],'token':custom['token'],'consent':True},gc)
  assert req(guest,'order&id='+custom['id']+'&token='+custom['token'])['status']=='Quote accepted'
  req(guest,'quote-accept',{'id':custom['id'],'token':custom['token'],'consent':True},gc,422)
  req(customer,'quote',{'items':[{**item,'quantity':20}]*6},cc,422)
  req(adm,'admin-user',{'id':2,'role':'staff'},ac)
  staffdata=req(customer,'admin-data');assert staffdata['users']==[] and staffdata['notifications']==[]
  req(customer,'admin-settings',{'theme':'premium'},cc,403)
  req(adm,'admin-user',{'id':2,'role':'customer'},ac)
  secret=req(customer,'two-step',{'operation':'begin'},cc)['secret']
  import hmac,hashlib,struct
  def otp(secret):
   digest=hmac.new(base64.b32decode(secret+'='*((8-len(secret)%8)%8)),struct.pack('>Q',int(time.time())//30),hashlib.sha1).digest();offset=digest[-1]&15
   return str((struct.unpack('>I',digest[offset:offset+4])[0]&0x7fffffff)%1000000).zfill(6)
  req(customer,'two-step',{'operation':'enable','code':otp(secret)},cc)
  prof=req(customer,'bootstrap')['profile'];assert prof['two_step'] is True and 'totp_secret' not in prof
  req(customer,'two-step',{'operation':'disable','code':otp(secret)},cc)

  req(customer,'saved',{'wishlist':[p['id']],'designs':[{'key':'test','options':opts}]},cc);assert req(customer,'saved')['wishlist']==[p['id']]
  settings=data['settings'];settings['hero_title']='Updated heading';settings['logo']=uploaded;settings['theme']='light';settings['addons']=[{'id':'kit','name':'Mounting kit','price':150,'active':True}];settings['featured']=[p['id']];settings['shipping']=125;settings['free_shipping_above']=0;req(adm,'admin-settings',settings,ac)
  updated=req(guest,'bootstrap');assert updated['settings']['logo']==uploaded and updated['settings']['theme']=='light';assert req(customer,'quote',{'items':[item]},cc)['shipping']==125;assert req(customer,'quote',{'items':[item],'addons':['kit','kit']},cc)['subtotal']==q['subtotal']+150
  p2={**p,'id':'TEST-PRODUCT','name':'New test design','image':media['image'],'original_id':media['original_id'],'template':{**media,'blank_confirmed':True},'gallery':[media]};req(adm,'admin-product',p2,ac);new_public=next(x for x in req(guest,'bootstrap')['products'] if x['id']=='TEST-PRODUCT');assert 'original_id' not in json.dumps(new_public)
  req(adm,'admin-delete-product',{'id':p['id']},ac);assert not any(x['id']==p['id'] for x in req(guest,'bootstrap')['products']);assert req(guest,'order&id='+oid+'&token='+token)['data']['items'][0]['name']==p['name']
  req(customer,'reset-request',{'email':'customer@example.test'},cc);data=req(adm,'admin-data');reset=next(n for n in data['notifications'] if n['subject']=='Reset your password')['body'].split('/#/reset/')[1]
  req(guest,'reset',{'token':reset,'password':'Changed-Password-123'},gc);req(guest,'reset',{'token':reset,'password':'Changed-Password-123'},gc,422)
  req(customer,'auth',{'type':'logout'},cc);cc=req(customer,'bootstrap')['csrf'];req(customer,'auth',{'type':'login','email':'customer@example.test','password':'Changed-Password-123'},cc)
  orders=req(customer,'orders');assert any(o['id']==oid for o in orders)
  req(adm,'admin-user',{'id':1,'role':'customer'},ac,422)
  assert req(guest,'bootstrap')['settings']['chat_finder_enabled'] is True
  req(adm,'admin-settings',{'chat_finder_enabled':False},ac)
  req(guest,'finder',{'filters':{'materials':['Glass']}},gc,403)
  assert req(guest,'bootstrap')['settings']['chat_finder_enabled'] is False
  req(adm,'admin-settings',{'theme':'modern'},ac)
  assert req(guest,'bootstrap')['settings']['chat_finder_enabled'] is False
  req(adm,'admin-settings',{'chat_finder_enabled':True},ac)
  req(guest,'finder',{'filters':{'max':-5}},gc,422)
  # Postal validation and state-specific delivery ranges persist independently of other settings.
  rules={'Jammu and Kashmir':{'min':12,'max':15},'Uttar Pradesh':{'min':5,'max':8},'Ladakh':{'min':14,'max':18}}
  req(adm,'admin-settings',{'state_delivery':rules},ac)
  assert req(guest,'delivery&pin=190001')['estimate'].startswith('12–15')
  assert req(guest,'delivery&pin=194101')['state']=='Ladakh'
  assert req(guest,'delivery&pin=226001')['estimate'].startswith('5–8')
  assert req(guest,'delivery&pin=411001')['state']=='Maharashtra'
  req(guest,'delivery&pin=999999',expected=422)
  req(adm,'admin-settings',{'state_delivery':{'Jammu and Kashmir':{'min':15,'max':12}}},ac,422)
  assert req(adm,'admin-data')['settings']['state_delivery']==rules
  # Uploaded variants are validated, priced server-side, retained in orders, and stripped of private master IDs.
  variant={'id':'silver','label':'Silver metal','color':'#aabbcc','extra':500,'template':{**media,'blank_confirmed':True}}
  p2['image_variants']=[variant];p2['discovery_materials']=['Metal'];req(adm,'admin-product',p2,ac)
  public=next(x for x in req(guest,'bootstrap')['products'] if x['id']==p2['id']);assert 'original_id' not in json.dumps(public)
  vitem={'id':p2['id'],'quantity':1,'options':{**opts,'variant_id':'silver','variant_label':'forged','variant_extra':1}}
  vquote=req(customer,'quote',{'items':[vitem]},cc);assert vquote['items'][0]['unit_price']==p2['price']+600+300+700+500;assert vquote['items'][0]['options']['variant_label']=='Silver metal'
  req(customer,'quote',{'items':[{**vitem,'options':{**opts,'variant_id':'missing'}}]},cc,422)
  req(adm,'admin-product',{**p2,'image_variants':[{**variant,'template':{'image':'https://evil.example/image.png','blank_confirmed':True}}]},ac,422)
  vorder=req(customer,'checkout',{**detail,'items':[vitem],'idempotency_key':'variant-checkout','state':'Wrong state'},cc);assert vorder['data']['items'][0]['options']['variant_id']=='silver';assert vorder['data']['customer']['state']=='Maharashtra'
  p2.update(finder_styles=['Royal'],finder_colours=['Black'],finder_keywords=['peacock','feather'])
  req(adm,'admin-product',p2,ac)
  found=req(guest,'finder',{'filters':{'materials':['Metal'],'styles':['Royal'],'colours':['Silver']}},gc)
  assert found['mode']=='exact' and found['total']==1
  fp=found['products'][0];assert fp['id']==p2['id'] and fp['finder']['variant_id']=='silver' and fp['finder']['price']==p2['price']+500
  assert 'original_id' not in json.dumps(found)
  assert req(guest,'finder',{'filters':{'materials':['Metal'],'styles':['Royal'],'colours':['Silver'],'max':p2['price']+499}},gc)['total']==0
  close=req(guest,'finder',{'filters':{'materials':['Metal'],'styles':['Minimal']}},gc);assert close['mode']=='closest' and 'style' in close['products'][0]['finder']['missing']
  assert req(guest,'finder',{'filters':{'exclude_materials':['Metal']}},gc)['products']==[]
  assert req(guest,'finder',{'filters':{'query':'peacock'}},gc)['products'][0]['id']==p2['id']
  req(adm,'admin-order',{'id':vorder['id'],'status':'Shipped','courier':'Test courier','tracking':'AWB123','tracking_url':'javascript:alert(1)'},ac,422)
  req(adm,'admin-order',{'id':vorder['id'],'status':'Awaiting artwork approval','artwork':uploaded},ac)
  req(guest,'approve',{'id':vorder['id'],'token':vorder['token'],'approved':True,'version':1,'spelling_confirmed':True},gc)
  req(adm,'admin-order',{'id':vorder['id'],'status':'Shipped','quality_checks':{'text':True,'finish':True,'mounting':True},'courier':'Test courier','tracking':'AWB123','tracking_url':'https://example.test/track/AWB123'},ac)
  tracked=req(customer,'order&id='+vorder['id']);assert tracked['data']['tracking']=='AWB123';assert tracked['data']['courier']=='Test courier'
  p2['template']['text_layers']=[{'key':'family','role':'name','label':'Family','x':.5,'y':.3,'size':100,'max_width':.8},{'key':'room','role':'house','label':'Room','x':.5,'y':.8,'size':50,'max_width':.5},{'key':'line2','role':'extra','label':'Second name','x':.5,'y':.55,'size':60,'max_width':.8}]
  req(adm,'admin-product',p2,ac)
  multi_item={'id':p2['id'],'quantity':1,'options':{**opts,'additional_text':json.dumps({'line2':'Aarav Patel'})}}
  multi_order=req(customer,'checkout',{**detail,'items':[multi_item],'idempotency_key':'multi-text-order'},cc)
  assert json.loads(multi_order['data']['items'][0]['options']['additional_text'])=={'line2':'Aarav Patel'}
  req(customer,'quote',{'items':[{**multi_item,'options':{**opts,'additional_text':json.dumps({'unknown':'No'})}}]},cc,422)
  req(adm,'admin-product',{**p2,'template':{**p2['template'],'text_layers':[{'key':'bad','role':'extra','x':5,'y':.5,'size':60,'max_width':.8}]}},ac,422)
  # Font uploads, per-product permissions and server-side layout limits.
  font_bytes=(ROOT/'node_modules/@fontsource/allura/files/allura-latin-400-normal.woff').read_bytes()
  font_payload={'name':'Library Allura','file':base64.b64encode(font_bytes).decode(),'licensed':True}
  req(customer,'admin-font-upload',font_payload,cc,403)
  req(adm,'admin-font-upload',{**font_payload,'licensed':False},ac,422)
  req(adm,'admin-font-upload',{**font_payload,'file':base64.b64encode(b'bad font').decode()},ac,422)
  uploaded_font=req(adm,'admin-font-upload',font_payload,ac);fid=uploaded_font['id'];assert req(guest,'font&id='+fid)==font_bytes
  assert any(f['id']==fid and f['active'] for f in req(guest,'fonts'))
  def rule(key,role,y,required=False):
   return {'key':key,'role':role,'label':key,'x':.5,'y':y,'bounds':{'x':.1,'y':max(0,y-.1),'width':.8,'height':.2},'size':50,'min_size':20,'max_size':100,'max_chars':12,'max_lines':2,'font':fid,'allowed_fonts':[fid,'serif'],'required':required,'permissions':{'font':True,'color':False,'size':True,'position':True,'spacing':False},'max_width':.8}
  version2={**p2,'id':'V2-PRODUCT','template':{**p2['template'],'layout_version':2,'allowed_fonts':[fid,'serif'],'text_layers':[rule('family','name',.2,True),rule('room','house',.8),rule('line2','extra',.5,True)]}}
  req(adm,'admin-product',version2,ac)
  saved_v2=next(x for x in req(adm,'admin-data')['products'] if x['id']=='V2-PRODUCT');assert saved_v2['image_variants'][0]['template']['allowed_fonts']==[fid,'serif']
  v2opts={**opts,'text':'Patel','house':'124','additional_text':json.dumps({'line2':'Aarav'}),'design':json.dumps({'layerStyles':{'family':{'x':5,'y':-2}}})}
  v2item={'id':'V2-PRODUCT','quantity':1,'options':v2opts}
  v2quote=req(customer,'quote',{'items':[v2item]},cc);sanitized=json.loads(v2quote['items'][0]['options']['design']);assert 'original_id' not in json.dumps(sanitized); assert sanitized['layerStyles']['family']['x']<=.9 and sanitized['layerStyles']['family']['y']>=.1
  req(customer,'quote',{'items':[{**v2item,'options':{**v2opts,'text':'A name that is far too long'}}]},cc,422)
  req(customer,'quote',{'items':[{**v2item,'options':{**v2opts,'additional_text':'{}'}}]},cc,422)
  req(customer,'quote',{'items':[{**v2item,'options':{**v2opts,'design':json.dumps({'layerStyles':{'family':{'font':'script'}}})}}]},cc,422)
  req(customer,'checkout',{**detail,'items':[{**v2item,'options':{**v2opts,'spelling_confirmed':False}}],'idempotency_key':'v2-unconfirmed'},cc,422)
  confirmed=req(customer,'checkout',{**detail,'items':[{**v2item,'options':{**v2opts,'spelling_confirmed':True}}],'idempotency_key':'v2-confirmed'},cc);assert confirmed['data']['items'][0]['options']['spelling_confirmed']=='1';assert req(customer,'checkout',{**detail,'items':[{**v2item,'options':{**v2opts,'spelling_confirmed':True}}],'idempotency_key':'v2-confirmed'},cc)['id']==confirmed['id']
  assert any(p['id']=='V2-PRODUCT' for p in req(adm,'admin-font-usage&id='+fid))
  req(adm,'admin-font-delete',{'id':fid},ac,422)
  req(adm,'admin-font-delete',{'id':fid,'replacement':'serif'},ac)
  assert any(f['id']==fid and not f['active'] for f in req(guest,'fonts'))
  assert req(guest,'font&id='+fid)==font_bytes
  assert fid not in json.dumps(next(p for p in req(adm,'admin-data')['products'] if p['id']=='V2-PRODUCT')['template'])
  backup=req(adm,'admin-backup');assert backup.startswith(b'SQLite format 3')
  for path in ['/','/assets/app.js','/assets/style.css','/storage/shop.sqlite','/app/bootstrap.php']:
   with guest.open('http://127.0.0.1:3099'+path) as r:
    raw=r.read();assert not raw.startswith(b'SQLite format 3');assert b'<?php' not in raw
  print(f'PASS: {checks} API checks plus asset and private-file routing checks.')
 finally:
  server.terminate();server.wait(timeout=5)
