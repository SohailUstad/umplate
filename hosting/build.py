from pathlib import Path
import json,base64,re,shutil,hashlib
root=Path(__file__).resolve().parents[1];out=root/'dist';out.mkdir(exist_ok=True);server=out/'server';server.mkdir(exist_ok=True)
package=root/'node_modules/php-cloud-wasm'
if not package.exists(): package=root/'hosting/runtime/package'
manifest=json.loads((package/'php8.4-cloudflare.manifest.json').read_text())
# Preserve only the selected PHP runtime, including its original matching Wasm.
names=['php8.4-cloudflare.mjs','php8.4-cloudflare-runtime.mjs','PhpCloudflare.mjs','PhpBase.mjs','OutputBuffer.mjs','_Event.mjs','fsOps.mjs','resolveDependencies.mjs','deb71e40613f78fd2604b467346dd585de473c2b.wasm','LICENSE','NOTICE']
for name in names:shutil.copy2(package/name,server/name)
# Sites enables Node compatibility globals; this Emscripten build must keep
# its Cloudflare execution profile even when that compatibility global exists.
runtime_path=server/'php8.4-cloudflare-runtime.mjs'
runtime=runtime_path.read_text().replace('async function PHP(moduleArg={}){','async function PHP(moduleArg={}){const process=undefined;',1).replace('globalThis.process?.versions?.node&&globalThis.process?.type!="renderer"','false')
runtime_path.write_text(runtime)

bootstrap=(root/'app/bootstrap.php').read_text()
# Replace the transport and database connection only for the hosting build.
bootstrap=bootstrap[bootstrap.index('function db()'):]
bootstrap=bootstrap.replace('function db(): PDO','function db(): mixed').replace("$db=new PDO('sqlite:'.STORAGE.'/shop.sqlite');","$db=new CloudDatabase();")
bootstrap=bootstrap.replace("$db->exec('PRAGMA foreign_keys=ON; PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;');",'')
start=bootstrap.index(" $db->exec('CREATE TABLE")
end=bootstrap.index(" if (!$db->query",start)
schema=bootstrap[start:end]
sql=schema.split("$db->exec('",1)[1].rsplit("');",1)[0]
# Schema is provisioned once by the Worker, before PHP receives the request.
bootstrap=bootstrap[:start]+bootstrap[end:]
bootstrap=re.sub(r'function respond\(.*?\nfunction fail',"function respond(mixed $data,int $code=200): never {cloud_response($data,$code);}\nfunction fail",bootstrap,flags=re.S)
bootstrap=bootstrap.replace("file_get_contents('php://input')","file_get_contents('/request-body.json')")
bootstrap="<?php\nconst ROOT='/shop'; const STORAGE='/shop/storage';\nrequire '/shop/app/cloud-db.php';\n$_SESSION=json_decode(file_get_contents('/session.json'),true);\n$ctx=json_decode(file_get_contents('/context.json'),true);\n$_GET=$ctx['query']; $_SERVER=$ctx['server'];\nputenv('SETUP_KEY='.$ctx['setup_key']);\nini_set('display_errors','0');\n"+bootstrap
api=(root/'public/api.php').read_text()
api=api.replace("header('Content-Type: '.$r['mime']);header('Cache-Control: private, no-store');echo $r['data'];exit;","cloud_response(null,200,base64_encode($r['data']),$r['mime']);")
design_system=(root/'app/design-system.php').read_text().replace("header('Content-Type: '.$r['mime']);header('Cache-Control: public,max-age=31536000,immutable');echo $r['data'];exit;","cloud_response(null,200,base64_encode($r['data']),$r['mime']);")
start=api.index("   audit('Downloaded database backup');")
end=api.index('\n  }',start)
api=api[:start]+"   audit('Downloaded database export');$dump=[];foreach(['products','settings','users','orders','audit','notifications','reviews','saved','profiles','preferences','subscriptions','requests','media','stock_levels','font_library','shared_designs','music_tracks','reel_config','admin_work_actions'] as $table)$dump[$table]=db()->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC);cloud_response(null,200,base64_encode(json_encode($dump,JSON_INVALID_UTF8_SUBSTITUTE)),'application/json','unique-mirror-backup.json');"+api[end:]
files={'/shop/app/brass-collection.json':(root/'app/brass-collection.json').read_text(),'/shop/app/brass-fonts.json':(root/'app/brass-fonts.json').read_text(),'/shop/app/khurana-reference.json':(root/'app/khurana-reference.json').read_text(),'/shop/app/starter-music.json':(root/'app/starter-music.json').read_text(),'/shop/app/studio-tools.php':(root/'app/studio-tools.php').read_text(),'/shop/app/admin-work.php':(root/'app/admin-work.php').read_text(),'/shop/app/premium-metals.json':(root/'app/premium-metals.json').read_text(),'/shop/app/experience.php':(root/'app/experience.php').read_text(),'/shop/app/presentation.php':(root/'app/presentation.php').read_text(),'/shop/app/customer-references.json':(root/'app/customer-references.json').read_text(),'/shop/app/design-system.php':design_system,'/shop/app/reference-collection.json':(root/'app/reference-collection.json').read_text(),'/shop/app/finder.php':(root/'app/finder.php').read_text(),'/shop/app/finder-seeds.json':(root/'app/finder-seeds.json').read_text(),'/shop/app/india-pins.json':(root/'app/india-pins.json').read_text(),'/shop/app/bootstrap.php':bootstrap,'/shop/app/cloud-db.php':(root/'hosting/cloud-db.php').read_text(),'/shop/app/original-designs.json':(root/'app/original-designs.json').read_text(),'/shop/app/requested-drafts.json':(root/'app/requested-drafts.json').read_text(),'/shop/app/features.php':(root/'app/features.php').read_text(),'/shop/public/api.php':api}
assets={}
for f in (root/'public/assets').iterdir():
 if f.is_file() and not re.match(r'product-\d+\.jpg$',f.name):assets['/assets/'+f.name]=base64.b64encode(f.read_bytes()).decode()
html='''<!doctype html><html lang="en" data-theme="original"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#111412"><meta name="description" content="Personalised nameplates for beautiful entrances. Explore Unique Mirror and customise your favourite design."><title>Unique Mirror | Personalised Nameplates</title><link rel="icon" href="/assets/favicon.svg"><link rel="stylesheet" href="/assets/style.css"><script src="/assets/app.js" defer></script><script src="/assets/features.js" defer></script><script src="/assets/layout-rules.js" defer></script><script src="/assets/plate-engine.js" defer></script><script src="/assets/studio.js" defer></script><script src="/assets/upgrades.js" defer></script><script src="/assets/reference-studio.js" defer></script><script src="/assets/opentype.min.js" defer></script><script src="/assets/design-system.js" defer></script><script src="/assets/storefront.js" defer></script><script src="/assets/experience.js" defer></script><script src="/assets/fuse.min.js" defer></script><script src="/assets/reels.js" defer></script><script src="/assets/admin-simple.js" defer></script><script src="/assets/brass-products.js" defer></script><script src="/assets/control-system.js" defer></script><script src="/assets/finder-language.js" defer></script><script src="/assets/finder.js" defer></script></head><body><div id="app"><div class="loading">UM <span>Preparing something personal…</span></div></div><div id="toast" role="status" aria-live="polite"></div><dialog id="modal"></dialog><noscript>Please enable JavaScript to browse this shop.</noscript></body></html>'''
release=hashlib.sha256(b''.join((root/'public/assets'/name).read_bytes() for name in ['app.js','features.js','layout-rules.js','plate-engine.js','studio.js','upgrades.js','reference-studio.js','opentype.min.js','design-system.js','storefront.js','experience.js','fuse.min.js','reels.js','admin-simple.js','brass-products.js','control-system.js','finder-language.js','finder.js','style.css'])).hexdigest()[:12]
for name in ['app.js','features.js','layout-rules.js','plate-engine.js','studio.js','upgrades.js','reference-studio.js','opentype.min.js','design-system.js','storefront.js','experience.js','fuse.min.js','reels.js','admin-simple.js','brass-products.js','control-system.js','finder-language.js','finder.js','style.css']: html=html.replace('/assets/'+name+'\"','/assets/'+name+'?v='+release+'\"')
(server/'bundle-data.js').write_text('export const phpFiles='+json.dumps(files)+';\nexport const assets='+json.dumps(assets)+';\nexport const html='+json.dumps(html)+';\nexport const schema='+json.dumps([q.strip() for q in sql.split(';') if q.strip()])+ ';\n')
shutil.copy2(root/'hosting/worker.js',server/'index.js')
(out/'.openai').mkdir(exist_ok=True);shutil.copy2(root/'.openai/hosting.json',out/'.openai/hosting.json')
(root/'drizzle').mkdir(exist_ok=True);# Applied SQL migrations are tracked separately and never rewritten during builds.
print('Built real PHP 8.4 Worker with',len(assets),'assets.')

(server/'wrangler.json').write_text(json.dumps({'name':'unique-mirror-test-store','main':'index.js','compatibility_date':'2026-11-14','compatibility_flags':['enable_weak_ref'],'no_bundle':True,'find_additional_modules':True,'rules':[{'type':'ESModule','globs':['**/*.mjs','**/*.js'],'fallthrough':True},{'type':'CompiledWasm','globs':['**/*.wasm'],'fallthrough':True}],'d1_databases':[{'binding':'DB','database_name':'unique-mirror','database_id':'00000000-0000-0000-0000-000000000000'}],'r2_buckets':[{'binding':'BUCKET','bucket_name':'unique-mirror'}]},indent=2))
