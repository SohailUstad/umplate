import sharp from'sharp';import{createCanvas,loadImage,GlobalFonts}from'@napi-rs/canvas';import{readFileSync,writeFileSync,mkdirSync}from'node:fs';import vm from'node:vm';
GlobalFonts.registerFromPath('public/assets/allura.woff2','Allura');const scope=vm.createContext({});vm.runInContext(readFileSync('public/assets/plate-engine.js','utf8'),scope);const NS=scope.NameplateStudio,make=(w,h)=>createCanvas(w,h),source=JSON.parse(readFileSync('outputs/reference-sources/products.json')),paths=JSON.parse(readFileSync('outputs/reference-sources/blanks.json'));mkdirSync('app/reference-collection',{recursive:true});const wall=await loadImage('public/assets/catalogue-wall.webp'),products=[];
const gold='#d9b66b',black='#171919',silver='#c9d0d5',copper='#9c5b35',white='#f5e7c2';
// [name x,y,max width,size,font,colour; room x,y,width,size; additional rows; vertical room]
const configs=[
 [.29,.34,.40,110,'script',gold,.81,.69,.17,76,[[.29,.49,'Individual name 1'],[.29,.63,'Individual name 2'],[.29,.77,'Individual name 3']],true],
 [.50,.76,.82,100,'serif',black,.50,.91,.60,52,[],false],
 [.50,.38,.80,90,'serif',black,.50,.57,.42,38,[[.50,.76,'Building / address']],false],
 [.50,.48,.85,100,'script',gold,.50,.87,.60,42,[[.50,.70,'Individual names']],false],
 [.50,.45,.85,110,'script',silver,.50,.85,.45,30,[],false],
 [.50,.70,.80,100,'script',black,.67,.93,.50,45,[[.50,.83,'Individual names']],false],
 [.42,.43,.70,110,'script',black,.83,.87,.27,38,[[.44,.67,'Family / address line']],false],
 [.50,.53,.80,110,'serif',gold,.50,.77,.50,45,[[.50,.89,'Address']],false],
 [.50,.51,.72,80,'serif',gold,.50,.88,.55,32,[],false],
 [.50,.48,.80,110,'script',black,.50,.85,.55,35,[],false],
 [.50,.48,.80,110,'script',black,.50,.85,.55,35,[],false],
 [.50,.40,.65,100,'serif',gold,.50,.84,.55,46,[[.50,.65,'Individual names']],false],
 [.50,.45,.80,100,'serif',black,.50,.24,.60,45,[[.50,.65,'Second name']],false],
 [.50,.29,.62,100,'script',white,.50,.87,.60,44,[[.50,.46,'Name line 2'],[.50,.61,'Name line 3'],[.50,.73,'Name line 4']],false],
 [.50,.20,.86,100,'serif',gold,.50,.84,.60,65,[],false],
 [.50,.35,.84,90,'serif',black,.50,.75,.42,62,[],false],
 [.50,.33,.84,90,'serif',black,.50,.77,.42,62,[],false],
 [.42,.39,.76,110,'script',black,.84,.86,.30,40,[[.43,.67,'Individual names']],false],
 [.50,.23,.87,100,'serif',copper,.50,.88,.50,35,[],false],
 [.50,.34,.82,90,'serif',silver,.50,.76,.42,60,[],false],
 [.50,.48,.83,110,'script',silver,.50,.85,.50,36,[],false],
 [.50,.21,.88,100,'serif',gold,.50,.90,.45,32,[],false],
 [.50,.26,.66,82,'serif',black,.50,.85,.60,40,[[.50,.46,'Name line 2'],[.50,.65,'Name line 3']],false],
 [.43,.37,.72,110,'script',black,.84,.85,.27,45,[[.43,.65,'Title / address']],false],
 [.50,.64,.87,95,'script',gold,.83,.18,.25,40,[[.50,.82,'Second name']],false],
 [.48,.34,.72,100,'serif',white,.69,.80,.40,74,[[.48,.54,'Second name']],false],
 [.50,.23,.87,96,'serif',black,.50,.91,.50,32,[],false],
 [.50,.49,.72,86,'serif',silver,.50,.89,.55,30,[],false],
 [.50,.51,.74,85,'serif',black,.50,.85,.45,36,[[.50,.69,'Individual names']],false],
 [.50,.22,.85,110,'script',silver,.50,.90,.50,30,[],false],
 [.50,.39,.78,100,'serif',white,.50,.83,.55,55,[[.50,.60,'Second name']],false],
 [.50,.45,.80,105,'serif',gold,.60,.18,.50,42,[[.50,.69,'Second name']],false]
];
const only=process.argv[2]?new Set(process.argv[2].split(',').map(Number)):null,existing=only?JSON.parse(readFileSync('app/reference-collection.json')):[];
for(let i=0;i<32;i++){if(only&&!only.has(i+1)){products.push(existing[i]);continue;}const entry=paths.find(p=>p.index===i+1);if(!entry?.path)throw Error('Missing blank '+(i+1));const slug=String(i+1).padStart(2,'0'),raw=await sharp(entry.path).ensureAlpha().raw().toBuffer({resolveWithObject:true}),{data,info}=raw;let l=info.width,r=0,t=info.height,b=0,clear=0;for(let y=0;y<info.height;y++)for(let x=0;x<info.width;x++){const a=data[(y*info.width+x)*4+3];if(a>12){l=Math.min(l,x);r=Math.max(r,x);t=Math.min(t,y);b=Math.max(b,y);}if(a===0)clear++;}if(clear<info.width*info.height*.05)throw Error('No transparent background '+slug);const crop={left:Math.max(0,l-10),top:Math.max(0,t-10),width:Math.min(info.width-1,r+10)-Math.max(0,l-10)+1,height:Math.min(info.height-1,b+10)-Math.max(0,t-10)+1};let base=await sharp(entry.path).extract(crop).png().toBuffer();let meta=await sharp(base).metadata();const floatingAbove=[15,19,22,27,30].includes(i+1);if(floatingAbove){const pad=Math.round(meta.width*.36);base=await sharp(base).extend({top:pad,bottom:Math.round(meta.width*.14),left:0,right:0,background:{r:0,g:0,b:0,alpha:0}}).png().toBuffer();}if(i===4){const h=Math.max(meta.height,Math.round(meta.width*.42));base=await sharp(base).resize({width:meta.width,height:h,fit:'contain',background:{r:0,g:0,b:0,alpha:0}}).png().toBuffer();}
 await sharp(base).resize({width:1200,height:1400,fit:'inside',withoutEnlargement:true}).webp({quality:95}).toFile('app/reference-collection/'+slug+'-blank.webp');const im=await loadImage(base),c=make(im.width,im.height),ctx=c.getContext('2d');ctx.drawImage(im,0,0);ctx.save();ctx.globalCompositeOperation='source-atop';NS.stamp(ctx,c.width,c.height,.05);ctx.restore();await sharp(c.toBuffer('image/png')).resize({width:850,height:1000,fit:'inside',withoutEnlargement:true}).webp({quality:85,alphaQuality:90}).toFile('public/assets/reference-'+slug+'-template.webp');
 if(i===0)configs[i][10]=[[.29,.53,'Individual name 1'],[.29,.66,'Individual name 2'],[.29,.79,'Individual name 3']];
 if([4,21].includes(i+1))configs[i][3]=136;
 if([16,17,20].includes(i+1)){configs[i][1]=.42;configs[i][3]=80;}
 if(i+1===12){configs[i][1]=.40;configs[i][3]=90;}
 if(i+1===14){configs[i][1]=.35;configs[i][2]=.50;configs[i][3]=96;configs[i][10]=[[.50,.57,'Name line 2'],[.50,.70,'Name line 3'],[.50,.81,'Name line 4']];configs[i][7]=.93;}
 if(i+1===25){configs[i][1]=.72;configs[i][3]=100;configs[i][10]=[[.50,.89,'Second name']];}
 if(i+1===31){configs[i][1]=.26;configs[i][3]=86;configs[i][10]=[[.50,.57,'Second name']];}
 if(i+1===15)configs[i][7]=.78;
 if([19,22,27,30].includes(i+1))configs[i][7]=.96;
 const [nx,ny,nw,ns,font,col,hx,hy,hw,hs,extra,vertical]=configs[i],layers=[{key:'family',label:'Family / primary name',role:'name',x:nx,y:ny,size:ns,max_width:nw,max_lines:2,font,color:col},{key:'room',label:'Room / flat number',role:'house',x:hx,y:hy,size:hs,max_width:hw,max_height:.30,max_lines:1,font:'serif',color:col}];extra.forEach(([x,y,label],j)=>layers.push({key:'line'+(j+2),label,role:'extra',x,y,size:i===0?70:48,max_width:nw,max_lines:1,font:i===0?'script':'serif',color:col,default:''}));
 const template={image:'/assets/reference-'+slug+'-template.webp',blank_confirmed:true,name_x:nx,name_y:ny,house_x:hx,house_y:hy,name_size:ns,number_size:hs,text_color:col,number_color:i===0?black:col,font,number_font:'serif',letter_finish:'metallic',name_max_width:nw,number_max_width:hw,number_layout:vertical?'vertical':'horizontal',number_max_height:.30,default_name:'Unique Mirror',default_house:'00',aspect_ratio:c.height/c.width,text_layers:layers};
 if([9,16,17,20,25,28,29,31].includes(i+1))layers[0].max_lines=1;
 const s=source[i],prices=s.variants.map(v=>Number(v.price)),price=Math.min(...prices),sizes=[];for(const v of s.variants){const value=v.option1||v.title,match=value.match(/(\d+(?:\.\d+)?)\s*["”]?\s*[x×]\s*(\d+(?:\.\d+)?)/i);if(match&&!sizes.some(x=>x.width===Number(match[1])&&x.height===Number(match[2])))sizes.push({label:match[1]+' × '+match[2]+' inches',width:Number(match[1]),height:Number(match[2]),extra:Number(v.price)-price});}if(!sizes.length)sizes.push({label:'12 × '+Math.round(12*template.aspect_ratio*10)/10+' inches',width:12,height:Math.round(12*template.aspect_ratio*10)/10,extra:0});
 const title=s.title.split('|')[0].trim(),materials=/wood|woodgrain/i.test(title)?['Wood','Metal']:/acrylic/i.test(title)?['Glass','Metal']:['Metal'];const p={id:'UM-REFERENCE-'+slug,name:title,category:'Laser Cutting',description:'Personalise this '+title.toLowerCase()+' with your family name, room number and the additional name or address lines available for this design. Final artwork is approved before production.',image:'/assets/reference-'+slug+'-poster.webp',template,price,reference_price:true,stock:25,test_capacity:true,active:1,publication:'published',quote_only:false,source:'permitted-photo-reconstruction',source_product_id:s.id,source_handle:s.handle,source_collection:'https://kalakrutinameplate.in/collections/laser-cutting',colors:['As shown'],sizes,materials:materials.map(label=>({label,extra:0})),discovery_materials:materials,finishes:[{label:/led/i.test(title)?'LED finish':'As illustrated',extra:0}],finder_styles:[/ornate|ornamental|gold|ganesha/i.test(title)?'Royal':'Modern'],finder_colours:[/silver/i.test(title)?'Silver':/copper|rose gold/i.test(title)?'Copper':/black/i.test(title)?'Black':'Gold'],finder_keywords:['laser cutting',...title.split(/\s+/).filter(x=>x.length>3)],care:'Clean gently with a soft dry cloth. Avoid abrasive chemicals.',installation:'Confirm wall fixings and final dimensions with our team before installation.',design_status:'ready'};
 const poster=make(1100,1000),pc=poster.getContext('2d'),sc=Math.max(1100/wall.width,1000/wall.height);pc.drawImage(wall,(1100-wall.width*sc)/2,(1000-wall.height*sc)/2,wall.width*sc,wall.height*sc);const width=Math.min(990,900/template.aspect_ratio),height=width*template.aspect_ratio;NS.draw(pc,c,{x:(1100-width)/2,y:(1000-height)/2,width,height},NS.options(template),make);await sharp(poster.toBuffer('image/png')).resize(900,818).webp({quality:82}).toFile('public/assets/reference-'+slug+'-poster.webp');products.push(p);console.log('Prepared',slug,layers.length,'text fields');
}
writeFileSync('app/reference-collection.json',JSON.stringify(products,null,2));
