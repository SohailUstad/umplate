import {createCanvas,GlobalFonts} from '@napi-rs/canvas';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';
GlobalFonts.registerFromPath(new URL('../public/assets/allura.woff2',import.meta.url).pathname,'Allura');
const context=vm.createContext({});vm.runInContext(readFileSync(new URL('../public/assets/plate-engine.js',import.meta.url),'utf8'),context);const NS=context.NameplateStudio;
const blank=createCanvas(800,400),b=blank.getContext('2d');b.fillStyle='#f5f1e8';b.beginPath();b.roundRect(30,30,740,340,45);b.fill();b.fillStyle='#9d875f';b.fillRect(65,65,15,270);
const factory=(w,hh)=>createCanvas(w,hh);function render(changes={},box={x:120,y:170,width:700,height:350}){const c=createCanvas(1000,750),ctx=c.getContext('2d');ctx.fillStyle='#c5c3bc';ctx.fillRect(0,0,1000,750);NS.draw(ctx,blank,box,NS.options({},changes),factory);return {c,hash:createHash('sha256').update(c.toBuffer('image/png')).digest('hex')};}
const baseline=render();let cases=0;for(const change of [{name:'Khan Family'},{house:'0503'},{textColor:'#cc2222'},{numberColor:'#2222cc'},{nameSize:30},{numberSize:60},{nameX:.3},{nameY:.65},{houseX:.7},{houseY:.8},{font:'sans'},{font:'script'},{border:'single'},{border:'double'},{border:'single',borderColor:'#ee4444',borderWidth:12},{tintStrength:.6,plateTint:'#5599cc'},{rotation:15},{glow:true},{letterFinish:'metallic'},{letterFinish:'raised'},{nameMaxWidth:.3},{numberMaxWidth:.05},{numberLayout:'vertical'}]){assert.notEqual(render(change).hash,baseline.hash,JSON.stringify(change)+' must change rendered pixels');cases++;}
assert.notEqual(render({}, {x:200,y:240,width:560,height:224}).hash,baseline.hash);cases++;
const p={sizes:[{label:'12 × 8 inches',width:12,height:8},{label:'20 × 10 inches',width:20,height:10}]};assert.equal(NS.dimensions(p,p.sizes[1].label).ratio,.5);
for(const input of [{width:900,height:1600},{width:2400,height:800},{width:1200,height:1200},{width:4032,height:3024}]){const frame=NS.photoFrame(input);assert.ok(Math.abs(frame.width/frame.height-input.width/input.height)<.003);assert.ok(Math.max(frame.width,frame.height)<=1600);cases++;}
for(const [w,hh] of [[1600,450],[600,1400],[900,900]])for(const rotation of [-30,0,30]){const fit=NS.fitPlate(w,hh,.5,.85,rotation);assert.ok(fit.extentX*2<=w*.85+.001);assert.ok(fit.extentY*2<=hh*.85+.001);cases++;}
const defaults=NS.options({});assert.equal(defaults.name,'Unique Mirror');assert.equal(defaults.house,'00');console.log(`PASS: ${cases} actual-pixel controls and photo aspect-ratio checks; shared renderer preserves name/number defaults.`);
