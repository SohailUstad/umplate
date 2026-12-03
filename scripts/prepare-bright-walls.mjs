import sharp from 'sharp';
import {createCanvas,loadImage} from '@napi-rs/canvas';
import {writeFileSync,mkdirSync} from 'node:fs';
import assert from 'node:assert/strict';
const prefix=process.argv[3]||'bright';const sources=JSON.parse(process.argv[2]||'[]');assert.equal(sources.length,10,'Provide all ten generated wall paths.');mkdirSync('outputs',{recursive:true});const proof=createCanvas(1500,600),ctx=proof.getContext('2d');
for(const [index,input] of sources){const path=`public/assets/wall-${prefix}-${String(index).padStart(2,'0')}.webp`;await sharp(input).resize({width:1200,withoutEnlargement:true}).webp({quality:85}).toFile(path);const stats=await sharp(path).stats();const luminance=.2126*stats.channels[0].mean+.7152*stats.channels[1].mean+.0722*stats.channels[2].mean;assert.ok(luminance>160,'Wall '+index+' should be bright.');const image=await loadImage(path);ctx.drawImage(image,(index-1)%5*300,Math.floor((index-1)/5)*300,300,300);console.log('Prepared bright wall',index,'luminance',Math.round(luminance));}
writeFileSync('outputs/'+prefix+'-wall-contact-sheet.png',proof.toBuffer('image/png'));
