import {readFileSync} from 'node:fs';
import {createCanvas,loadImage,GlobalFonts} from '@napi-rs/canvas';
import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';
import vm from 'node:vm';
GlobalFonts.registerFromPath('public/assets/allura.woff2','Allura');
const scope=vm.createContext({});for(const f of ['layout-rules','plate-engine'])vm.runInContext(readFileSync(`public/assets/${f}.js`,'utf8'),scope);
const NS=scope.NameplateStudio,LR=scope.LayoutRules,make=(w,h)=>createCanvas(w,h),products=JSON.parse(readFileSync('app/customer-references.json'));
assert.equal(products.length,4);assert.deepEqual(products.map(p=>p.template.text_layers.length),[4,3,2,2]);
for(const p of products){const t=p.template,im=await loadImage('public'+t.image),c=make(im.width,im.height),ctx=c.getContext('2d');ctx.drawImage(im,0,0);const data=ctx.getImageData(0,0,c.width,c.height).data;let clear=0;for(let i=3;i<data.length;i+=4)if(!data[i])clear++;assert.ok(clear>c.width*c.height*.1,p.name+' real alpha');assert.ok(p.price>0&&p.stock>0&&!p.quote_only);assert.equal(t.layout_version,2);
 const render=changes=>{const c=make(1000,1000);NS.draw(c.getContext('2d'),im,{x:50,y:50,width:900,height:900*t.aspect_ratio},NS.options(t,changes),make);return createHash('sha256').update(c.toBuffer('image/png')).digest('hex');};
 const normal=render({});assert.notEqual(normal,render({name:'Patel Family'}),p.name+' live name');assert.notEqual(normal,render({house:'0503'}),p.name+' live number');
 for(const l of t.text_layers){assert.ok(l.bounds.x+l.bounds.width<=1&&l.bounds.y+l.bounds.height<=1);const value=l.role==='name'?'Unique Mirror':l.role==='house'?'00':'Aarav';const o=NS.options(t,{customTexts:{[l.key]:value}});assert.equal(LR.plan(ctx,l,value,LR.effective(l,o),{x:0,y:0,width:700,height:700*t.aspect_ratio},NS.fonts[l.font]).overflow,false,p.name+' readable '+l.label);if(l.role==='extra')assert.notEqual(normal,render({customTexts:{[l.key]:'Aarav'}}));}
}
console.log('PASS: 4 transparent templates, 11 bounded editable layers, readable defaults, independent text changes and sellable catalogue data.');
