import fs from 'node:fs/promises';
export async function load(url,context,next){if(url.endsWith('.wasm'))return {format:'module',shortCircuit:true,source:`import fs from 'node:fs/promises'; export default await WebAssembly.compile(await fs.readFile(new URL(${JSON.stringify(url)})));`};return next(url,context);}
