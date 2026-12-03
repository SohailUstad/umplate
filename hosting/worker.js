import { PhpCloudflare } from './php8.4-cloudflare.mjs';
import {phpFiles,assets,html,schema} from './bundle-data.js';
const mime={js:'text/javascript',css:'text/css',jpg:'image/jpeg',png:'image/png',svg:'image/svg+xml',webp:'image/webp',woff2:'font/woff2'};
const headers={'X-Content-Type-Options':'nosniff','Referrer-Policy':'same-origin','X-Frame-Options':'SAMEORIGIN','Content-Security-Policy':"default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; font-src 'self' data: blob:; frame-ancestors 'self'; base-uri 'self'"};
let initialized=false,busyUntil=0;
function bytes(s){return Uint8Array.from(atob(s),x=>x.charCodeAt(0));}
async function init(env){if(initialized)return;await env.DB.batch([...schema,'CREATE TABLE IF NOT EXISTS cloud_sessions (id TEXT PRIMARY KEY, data TEXT NOT NULL, expires INTEGER NOT NULL)'].map(sql=>env.DB.prepare(sql)));initialized=true;}
function response(data,status=200,cookie){return new Response(JSON.stringify(data),{status,headers:{...headers,'Content-Type':'application/json','Cache-Control':'no-store',...(cookie?{'Set-Cookie':cookie}:{})}});}
export default {async fetch(request,env){
 const u=new URL(request.url),path=u.pathname;
 if(assets[path])return new Response(bytes(assets[path]),{headers:{...headers,'Content-Type':mime[path.split('.').pop()]||'application/octet-stream','Cache-Control':'public,max-age=3600'}});
 if(path!=='/api.php')return new Response(html,{headers:{...headers,'Content-Type':'text/html; charset=utf-8','Cache-Control':'no-store'}});
  if(u.searchParams.get('action')==='font'){try{const id=u.searchParams.get('id')||'';if(!/^font_[a-f0-9]{20}$/.test(id))return response({error:'Font not found.'},404);const row=await env.DB.prepare('SELECT data FROM font_library WHERE id=?').bind(id).first();if(!row)return response({error:'Font not found.'},404);const obj=await env.BUCKET.get('fonts/'+id);if(!obj)return response({error:'Font not found.'},404);return new Response(obj.body,{headers:{...headers,'Content-Type':obj.httpMetadata?.contentType||'font/ttf','Cache-Control':'public,max-age=31536000,immutable'}});}catch{return response({error:'Font not found.'},404);}}
 // Never share request-owned promises across Worker invocations.
 if(busyUntil>Date.now())return new Response(JSON.stringify({error:'The store is busy. Please try again in a moment.'}),{status:503,headers:{...headers,'Content-Type':'application/json','Cache-Control':'no-store','Retry-After':'1'}});
 busyUntil=Date.now()+30000;
 try{
  await init(env);
  let sid=/(?:^|;\s*)um_session=([a-f0-9]{64})(?:;|$)/.exec(request.headers.get('Cookie')||'')?.[1]||crypto.randomUUID().replaceAll('-','')+crypto.randomUUID().replaceAll('-','');
  const row=await env.DB.prepare('SELECT data FROM cloud_sessions WHERE id=? AND expires>?').bind(sid,Math.floor(Date.now()/1000)).first();let session=row?JSON.parse(row.data):{};
  const action=u.searchParams.get('action')||'bootstrap';let body='';if(request.method==='POST'){const ceiling=action==='admin-font-upload'?4*1024*1024:action==='design-media'?16*1024*1024:action==='upload'?8*1024*1024:1024*1024;if(Number(request.headers.get('Content-Length')||0)>ceiling)return response({error:'Request is too large.'},413);const reader=request.body?.getReader(),decoder=new TextDecoder();let count=0;if(reader){for(;;){const part=await reader.read();if(part.done)break;count+=part.value.byteLength;if(count>ceiling){await reader.cancel();return response({error:'Request is too large.'},413);}body+=decoder.decode(part.value,{stream:true});}body+=decoder.decode();}}
  const cookie=()=>`um_session=${sid}; Path=/; HttpOnly; Secure; SameSite=Lax; Max-Age=86400`;

  if(action==='admin-font-upload'){const who=session.uid?await env.DB.prepare('SELECT role FROM users WHERE id=?').bind(session.uid).first():null;if(who?.role!=='admin'||!session.csrf||session.csrf!==request.headers.get('X-CSRF-Token'))return response({error:'Administrator access required.'},403);let d;try{d=JSON.parse(body);}catch{return response({error:'Invalid request.'},422);}if(!d.licensed||typeof d.name!=='string'||!d.name.trim()||d.name.length>80||typeof d.file!=='string'||!/^[a-zA-Z0-9+/=]+$/.test(d.file))return response({error:'Enter a font name and confirm font usage permission.'},422);const raw=bytes(d.file),sig=String.fromCharCode(...raw.slice(0,4)),ext=raw[0]===0&&raw[1]===1&&raw[2]===0&&raw[3]===0?'ttf':sig==='OTTO'?'otf':sig==='wOFF'?'woff':null;if(!ext||raw.length<44||raw.length>2097152)return response({error:'Upload a valid TTF, OTF or WOFF font smaller than 2 MB.'},422);const id='font_'+crypto.randomUUID().replaceAll('-','').slice(0,20),meta={name:d.name.trim(),url:'/api.php?action=font&id='+id,format:ext,licensed:true,created:new Date().toISOString()};await env.BUCKET.put('fonts/'+id,raw,{httpMetadata:{contentType:'font/'+ext}});await env.DB.prepare('INSERT INTO font_library VALUES(?,?,1)').bind(id,JSON.stringify(meta)).run();await env.DB.prepare('INSERT INTO audit(actor,action) VALUES(?,?)').bind('admin','Uploaded font '+id).run();return response({id,...meta},200,cookie());}
  // R2 keeps customer uploads separate from structured order data.
  if(action==='image'){
   const id=u.searchParams.get('id')||'';if(!/^[a-f0-9]{40}$/.test(id))return response({error:'Image not found.'},404);
   const privateMedia=await env.DB.prepare('SELECT id FROM media WHERE original_id=?').bind(id).first();if(privateMedia){const who=session.uid?await env.DB.prepare('SELECT role FROM users WHERE id=?').bind(session.uid).first():null;if(who?.role!=='admin')return response({error:'Administrator access required.'},403);}
   const obj=await env.BUCKET.get('images/'+id);if(!obj)return response({error:'Image not found.'},404);
   return new Response(obj.body,{headers:{...headers,'Content-Type':obj.httpMetadata?.contentType||'image/jpeg','Cache-Control':privateMedia?'private,no-store':'private,max-age=3600'}});
  }
  if(action==='design-media'){
   const who=session.uid?await env.DB.prepare('SELECT role FROM users WHERE id=?').bind(session.uid).first():null;
   if(who?.role!=='admin'||session.csrf!==request.headers.get('X-CSRF-Token'))return response({error:'Administrator access required.'},403);
   let d;try{d=JSON.parse(body);}catch{return response({error:'Invalid request.'},422);}
   const result={};for(const kind of ['original','preview']){
    const m=/^data:image\/(jpeg|png|webp);base64,([a-zA-Z0-9+/=]+)$/.exec(d[kind]||'');if(!m)return response({error:'Choose a valid design image.'},422);
    const raw=bytes(m[2]);if(raw.length>(kind==='original'?8:2)*1024*1024)return response({error:'Design image is too large.'},422);
    const id=(crypto.randomUUID()+crypto.randomUUID()).replaceAll('-','').slice(0,40);await env.BUCKET.put('images/'+id,raw,{httpMetadata:{contentType:'image/'+m[1]}});result[kind]=id;
   }
   await env.DB.prepare('INSERT INTO media VALUES(?,?,?,?)').bind(result.preview,result.original,session.uid,JSON.stringify({watermark:true})).run();return response({image:'/api.php?action=image&id='+result.preview,original_id:result.original},200,cookie());
  }
  if(action==='upload'){
   if(!session.csrf||session.csrf!==request.headers.get('X-CSRF-Token'))return response({error:'Session expired. Refresh and try again.'},403);
   let d;try{d=JSON.parse(body);}catch{return response({error:'Invalid request.'},422);}
   const m=/^data:image\/(jpeg|png|webp);base64,([a-zA-Z0-9+/=]+)$/.exec(d.image||'');if(!m)return response({error:'Choose a JPG, PNG or WebP image.'},422);
   const raw=bytes(m[2]);if(raw.length>5*1024*1024)return response({error:'Image must be smaller than 5 MB.'},422);
   const valid=m[1]==='jpeg'?raw[0]===255&&raw[1]===216:m[1]==='png'?raw[0]===137&&raw[1]===80&&raw[2]===78&&raw[3]===71:raw[0]===82&&raw[1]===73&&raw[8]===87&&raw[9]===69;if(!valid)return response({error:'Invalid image.'},422);
   const now=Math.floor(Date.now()/1000),key='upload:'+(request.headers.get('CF-Connecting-IP')||'unknown');await env.DB.prepare('INSERT INTO rate_limits VALUES(?,1,?) ON CONFLICT(key) DO UPDATE SET attempts=CASE WHEN expires < ? THEN 1 ELSE attempts+1 END, expires=CASE WHEN expires < ? THEN ? ELSE expires END').bind(key,now+900,now,now,now+900).run();const rate=await env.DB.prepare('SELECT attempts FROM rate_limits WHERE key=?').bind(key).first();if(rate.attempts>50)return response({error:'Too many uploads. Try again in 15 minutes.'},429);
   const id=(crypto.randomUUID()+crypto.randomUUID()).replaceAll('-','').slice(0,40);await env.BUCKET.put('images/'+id,raw,{httpMetadata:{contentType:'image/'+m[1]}});return response({url:'/api.php?action=image&id='+id},200,cookie());
  }
  const php=new PhpCloudflare({cfd1:{mainDb:env.DB}});let output='';let error='';php.addEventListener('output',e=>{output+=e.detail.join('');});php.addEventListener('error',e=>{error+=e.detail?.join('')||'PHP error';});
  await php.mkdir('/shop');await php.mkdir('/shop/app');await php.mkdir('/shop/public');await php.mkdir('/shop/storage');
  for(const [name,source] of Object.entries(phpFiles))await php.writeFile(name,source);
  await php.writeFile('/session.json',JSON.stringify(session));await php.writeFile('/request-body.json',body);
  await php.writeFile('/context.json',JSON.stringify({query:Object.fromEntries(u.searchParams),server:{REQUEST_METHOD:request.method,REMOTE_ADDR:request.headers.get('CF-Connecting-IP')||'private-test',HTTP_X_CSRF_TOKEN:request.headers.get('X-CSRF-Token')||''},setup_key:env.SETUP_KEY||''}));
  await php.run("<?php require '/shop/public/api.php';");
  let result;try{result=JSON.parse(output);}catch{console.error('PHP transport error',error,output.slice(0,1800));return response({error:'The PHP backend could not complete this request. Please retry.'},500);}
  if(action==='auth'&&result.status===200){await env.DB.prepare('DELETE FROM cloud_sessions WHERE id=?').bind(sid).run();sid=crypto.randomUUID().replaceAll('-','')+crypto.randomUUID().replaceAll('-','');}
  await env.DB.prepare('INSERT INTO cloud_sessions VALUES(?,?,?) ON CONFLICT(id) DO UPDATE SET data=excluded.data, expires=excluded.expires').bind(sid,JSON.stringify(result.session||{}),Math.floor(Date.now()/1000)+86400).run();
  if(result.binary)return new Response(bytes(result.binary),{status:result.status,headers:{...headers,'Content-Type':result.mime,'Set-Cookie':cookie(),...(result.filename?{'Content-Disposition':`attachment; filename="${result.filename}"`}:{})}});
  return response(result.data,result.status,cookie());
 }catch(e){console.error('PHP hosting request failed',e?.stack||e);return response({error:'The test store is temporarily unavailable. Please try again.'},500);}finally{busyUntil=0;}
}};
