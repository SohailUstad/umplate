import sharp from 'sharp';
import {createCanvas,loadImage,GlobalFonts} from '@napi-rs/canvas';
import {readFileSync,writeFileSync} from 'node:fs';
import vm from 'node:vm';
const inputs=JSON.parse(process.argv[2]||'{}'),scope=vm.createContext({});
for(const file of ['layout-rules','plate-engine'])vm.runInContext(readFileSync(`public/assets/${file}.js`,'utf8'),scope);
GlobalFonts.registerFromPath('public/assets/allura.woff2','Allura');
const NS=scope.NameplateStudio,LR=scope.LayoutRules,make=(w,h)=>createCanvas(w,h);
// Safe text regions measured against the prepared blank artwork, never the photograph's wall.
const defs=[
 ['circle','Leaf Circle — Four Line',4499,18,18,[['family','name','Names',.10,.29,.79,.18,88,'script','#171919',32],['surname','extra','Surname',.20,.50,.60,.15,82,'script','#171919',24],['room','house','Room / flat number',.34,.175,.30,.10,45,'script','#eeeeea',10],['home','extra','Home name',.33,.74,.32,.08,38,'script','#eeeeea',20]]],
 ['leaf','Botanical Open Frame',3999,18,18,[['family','name','Family name',.22,.24,.56,.22,85,'script','#171919',30],['names','extra','Individual names',.20,.47,.60,.19,60,'script','#171919',36],['room','house','Room / flat number',.36,.70,.28,.13,48,'sans','#171919',10]]],
 ['flourish','Calligraphy Flourish',3499,18,6,[['family','name','Family name',.12,.28,.76,.25,115,'script','#171919',26],['room','house','Room / flat number',.34,.855,.29,.075,28,'serif','#dedbd2',12]]],
 ['rail','Signature Rail',2999,18,6,[['family','name','Family / home name',.06,.32,.88,.32,115,'script','#171919',32],['room','house','Room / flat number',.61,.79,.29,.11,34,'sans','#dedbd2',12]]]
];
const products=[],wall=await loadImage('public/assets/catalogue-wall.webp');
for(const [key,name,price,w,h,fields] of defs){
 const image=await loadImage(inputs[key]),c=make(image.width,image.height),ctx=c.getContext('2d');ctx.drawImage(image,0,0);ctx.save();ctx.globalCompositeOperation='source-atop';NS.stamp(ctx,c.width,c.height,.055);ctx.restore();
 const path=`/assets/customer-${key}-template.webp`;await sharp(c.toBuffer('image/png')).webp({quality:94}).toFile('public'+path);
 const layers=fields.map(([key,role,label,x,y,width,height,size,font,color,max_chars])=>({key,role,label,bounds:{x,y,width,height},x:x+width/2,y:y+height/2,size,min_size:14,max_size:140,max_chars,max_lines:1,font,color,default:'',required:role==='name',permissions:{font:true,color:true,size:true,position:false,spacing:false}}));
 const primary=layers.find(l=>l.role==='name'),room=layers.find(l=>l.role==='house');const template=LR.normalize({image:path,blank_confirmed:true,layout_version:2,aspect_ratio:c.height/c.width,allowed_fonts:['script','serif','sans','rounded'],text_layers:layers,font:primary.font,number_font:room.font,name_size:primary.size,number_size:room.size,text_color:primary.color,number_color:room.color,default_name:'Unique Mirror',default_house:'00',letter_finish:'raised'});
 const poster=make(1000,1000),pc=poster.getContext('2d'),sc=Math.max(1000/wall.width,1000/wall.height);pc.drawImage(wall,(1000-wall.width*sc)/2,(1000-wall.height*sc)/2,wall.width*sc,wall.height*sc);const width=Math.min(890,880/template.aspect_ratio),height=width*template.aspect_ratio;NS.draw(pc,c,{x:(1000-width)/2,y:(1000-height)/2,width,height},NS.options(template),make);const posterPath=`/assets/customer-${key}-poster.webp`;await sharp(poster.toBuffer('image/png')).webp({quality:90}).toFile('public'+posterPath);
 products.push({id:'UM-CUSTOMER-'+key.toUpperCase(),name,category:'Laser Cutting',description:'Personalise each available name and number line. Review your finished artwork before manufacture.',price,stock:25,active:1,publication:'published',quote_only:false,source:'customer-permitted-reference-reconstruction',image:posterPath,template,colors:['Black'],sizes:[{label:`${w} × ${h} inches`,width:w,height:h,extra:0}],materials:[{label:'Metal',extra:0}],discovery_materials:['Metal'],finishes:[{label:'Matte black',extra:0}],finder_styles:['Modern','Elegant'],finder_colours:['Black'],finder_keywords:['laser cut','calligraphy','metal',key],care:'Clean with a soft dry cloth.',installation:'Confirm the mounting surface and final artwork before manufacture.',design_status:'ready'});
 console.log(key,fields.length+' editable fields');
}
writeFileSync('app/customer-references.json',JSON.stringify(products,null,2));
