import assert from 'node:assert/strict';
import worker from '../dist/server/index.js';
let release,batches=0;const initialization=new Promise(resolve=>release=resolve);
const env={DB:{prepare(){return {bind(){return this;},async first(){return null;}};},async batch(){batches++;await initialization;}}};
const request=()=>new Request('https://example.test/api.php?action=image&id=invalid');
const first=worker.fetch(request(),env);
const concurrent=await Promise.race([worker.fetch(request(),env),new Promise((_,reject)=>setTimeout(()=>reject(Error('Concurrent request waited on another request-owned promise')),1000))]);
assert.equal(concurrent.status,503);assert.match(concurrent.headers.get('Content-Type'),/application\/json/);assert.equal(concurrent.headers.get('Retry-After'),'1');
release();assert.equal((await first).status,404);
assert.equal((await worker.fetch(request(),env)).status,404);assert.equal(batches,1);
console.log('PASS: concurrent requests return JSON without awaiting another invocation; later requests recover normally.');
// A slow PHP/session request must not stall the read-only reel manifest.
let unblockSession;const sessionWait=new Promise(resolve=>unblockSession=resolve);const warmEnv={DB:{prepare(query){return {bind(){return this;},async first(){return sessionWait;},async all(){return {results:query.includes('music_tracks')?[]:[{id:'REEL-ONE',reel_data:null}]};}};}}};
const stalled=worker.fetch(request(),warmEnv);const fastReels=await Promise.race([worker.fetch(new Request('https://example.test/api.php?action=reels'),warmEnv),new Promise((_,reject)=>setTimeout(()=>reject(Error('Reels waited for a busy PHP invocation')),1000))]);assert.equal(fastReels.status,200);assert.equal((await fastReels.json()).items[0].product_id,'REEL-ONE');unblockSession(null);assert.equal((await stalled).status,404);
console.log('PASS: reel manifest bypasses the busy PHP/session path.');
