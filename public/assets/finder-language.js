'use strict';
(function(global){
 const groups={materials:{Metal:['metal','brass','steel','copper metal','dhatu','धातु','मेटल'],Glass:['glass','acrylic','sheesha','shisha','kaanch','kanch','ग्लास','कांच','शीशा'],Wood:['wood','wooden','timber','oak','walnut','lakdi','lakdi ka','लकड़ी','वुड']},styles:{Royal:['royal','regal','shahi','luxury','luxurious','premium','रॉयल','शाही'],Modern:['modern','contemporary','मॉडर्न'],Classic:['classic','traditional','heritage','क्लासिक','पारंपरिक'],Minimal:['minimal','minimalist','simple','clean','plain','सिंपल','सादा'],Botanical:['botanical','floral','flowers','flower','leaves','leaf','phool','फूल'],Rustic:['rustic','natural','रस्टिक']},colours:{'Rose Gold':['rose gold','rosegold','रोज गोल्ड'],Gold:['gold','golden','sunehra','sunahra','sunehri','गोल्ड','गोल्डन','सुनहरा'],Silver:['silver','silvery','chandi','सिल्वर','चांदी'],Brown:['brown','bhura','bhuri','ब्राउन','भूरा'],Black:['black','kala','kaala','काला','ब्लैक'],White:['white','ivory','pearl','safed','सफेद','व्हाइट'],Copper:['copper','tamba','कॉपर','तांबा'],Green:['green','emerald','hara','हरा','ग्रीन'],Blue:['blue','neela','नीला','ब्लू']}};
 function normal(text){return String(text).normalize('NFKC').toLowerCase().replace(/[०-९]/g,c=>String(c.charCodeAt(0)-2406)).replace(/[০-৯]/g,c=>String(c.charCodeAt(0)-2534)).replace(/[’']/g,'').trim();}
 function escape(text){return text.replace(/[.*+?^${}()|[\]\\]/g,'\\$&');}
 function find(text,word){return [...text.matchAll(new RegExp('(^|[^\\p{L}\\p{N}])('+escape(word)+')(?=$|[^\\p{L}\\p{N}])','gu'))].map(m=>({at:m.index+m[1].length,end:m.index+m[0].length}));}
 function parse(message,previous={},context={}){
  let text=normal(message);text=text.replace(/([\p{L}]+)\s+(?:ki jagah|ke bajay|ke badle|की जगह|के बजाय)\s+([\p{L}]+)/gu,'not $1 $2').replace(/([\p{L}]+)\s+instead of\s+([\p{L}]+)/gu,'$1 not $2').replace(/replace\s+([\p{L}]+)\s+with\s+([\p{L}]+)/gu,'not $1 $2');const filters={materials:[],styles:[],colours:[],exclude_materials:[],exclude_colours:[],exclude_styles:[],min:null,max:null,sort:'match',query:'',...previous};for(const key of ['materials','styles','colours','exclude_materials','exclude_colours','exclude_styles'])filters[key]=[...(filters[key]||[])];let recognized=false;
  if(/^(reset|start over|new search|clear|clear all|show all(?: designs| products)?|sab dikhao|sabhi dikhao|सब दिखाओ|सभी दिखाओ)[.! ]*$/.test(text))return {filters:{materials:[],styles:[],colours:[],exclude_materials:[],exclude_colours:[],exclude_styles:[],min:null,max:null,sort:'match',query:''},recognized:true,reset:true};
  if(/^(more|show more|next|next page|aur dikhao|और दिखाओ)[.! ]*$/.test(text))return {filters,recognized:true,more:true};
  if(/\b(any material|all materials|remove material|koi bhi material)\b|कोई भी सामग्री/u.test(text)){filters.materials=[];filters.exclude_materials=[];recognized=true;}
  if(/\b(any colo[u]?r|all colo[u]?rs|remove colo[u]?r|koi bhi rang)\b|कोई भी रंग/u.test(text)){filters.colours=[];filters.exclude_colours=[];recognized=true;}
  if(/\b(no budget|any price|remove budget|ignore budget)\b|बजट हटाओ/u.test(text)){filters.min=filters.max=null;recognized=true;}
  for(const [group,entries]of Object.entries(groups)){const positive=[],negative=[];let scan=text;if(group==='colours'&&find(scan,'rose gold').length)scan=scan.replace(/rose gold/g,'rosegold');
   for(const [label,aliases]of Object.entries(entries))for(const alias of aliases)for(const match of find(scan,alias)){const before=scan.slice(Math.max(0,match.at-25),match.at),after=scan.slice(match.end,match.end+18);const neg=/(?:\b(?:not|no|without|except|avoid|exclude)|नहीं|बिना)\s*(?:in\s+)?$/u.test(before)||/^\s*(?:nahi|nahin|nhi|नहीं)(?:\s|$)/u.test(after);(neg?negative:positive).push(label);}
   if(positive.length){filters[group]=[...new Set(positive)];recognized=true;const excluded='exclude_'+group;if(excluded in filters)filters[excluded]=filters[excluded].filter(x=>!positive.includes(x));}
   if(negative.length){recognized=true;filters[group]=filters[group].filter(x=>!negative.includes(x));filters['exclude_'+group]=[...new Set([...filters['exclude_'+group],...negative])];}
  }
  // Monetary values need an explicit budget phrase, currency symbol or unit.
  const numeric=text.replace(/(?<=\d),(?=\d)/g,''),number='(\\d+(?:\\.\\d+)?)\\s*(k|thousand|hazaar|hazar|हजार|हज़ार|lakh|लाख)?',amount=(n,unit)=>Number(n)*(/lakh|लाख/.test(unit||'')?100000:/k|thousand|hazaar|hazar|हजार|हज़ार/.test(unit||'')?1000:1);
  let match=numeric.match(new RegExp('(?:between|from|beech|बीच)\\s*₹?\\s*'+number+'\\s*(?:and|to|aur|se|से|और|[-–])\\s*₹?\\s*'+number,'u'));
  if(!match)match=numeric.match(new RegExp('₹?\\s*'+number+'\\s*(?:[-–]|to|se|से)\\s*₹?\\s*'+number,'u'));
  if(match){filters.min=amount(match[1],match[2]);filters.max=amount(match[3],match[4]);recognized=true;}else{
   match=numeric.match(new RegExp('(?:under|below|within|upto|up to|maximum|max|budget|less than|तक|अंदर|बजट)\\s*(?:of|hai|is|h|है|₹|rs\\.?|inr)?\\s*'+number,'u'));
   if(!match)match=numeric.match(new RegExp(number+'\\s*(?:rupees|rs\\.?|₹|रुपये)?\\s*(?:ke?\\s*(?:andar|neeche|niche)|se\\s*kam|के अंदर|से कम|तक)','u'));
   if(match){filters.max=amount(match[1],match[2]);filters.min=null;recognized=true;}else{
    match=numeric.match(new RegExp('(?:above|over|minimum|min|at least|से ऊपर)\\s*(?:₹|rs\\.?|inr)?\\s*'+number,'u'));
    if(match){filters.min=amount(match[1],match[2]);filters.max=null;recognized=true;}else{match=numeric.match(new RegExp('(?:₹|rs\\.?|inr)\\s*'+number,'u'));if(!match)match=numeric.match(/(\d+(?:\.\d+)?)\s*(k|thousand|hazaar|hazar|हजार|हज़ार|lakh|लाख)(?=\s|$|[,.!])/u);if(match){filters.max=amount(match[1],match[2]);recognized=true;}}
   }
  }
  if(/\b(cheaper|cheapest|affordable|sasta|saste|kam price|low price)\b|सस्ता|सस्ते/u.test(text)){filters.sort='low';recognized=true;if(/\b(cheaper|aur sasta|aur saste|isse sasta)\b|और सस्त/u.test(text)){const basis=context.lowestPrice||filters.max;if(basis){filters.max=Math.max(0,Math.floor(basis-1));filters.min=null;}}}
  if(/\b(expensive|highest price|price high|mehenga|mahanga)\b|महंगा/u.test(text)){filters.sort='high';recognized=true;}
  const words=new Set((context.keywords||[]).map(normal));const selected=Object.values(groups).flatMap(g=>Object.values(g).flat()).map(normal);const terms=text.split(/[^\p{L}\p{N}]+/u).filter(w=>w.length>2&&words.has(w)&&!selected.includes(w));if(terms.length){filters.query=[...new Set(terms)].join(' ');recognized=true;}
  return {filters,recognized,help:/^(hi|hello|hey|help|namaste|नमस्ते|हेलो)[! .]*$/u.test(text)};
 }
 global.UMFinderLanguage={parse,normal,groups};
})(globalThis);
