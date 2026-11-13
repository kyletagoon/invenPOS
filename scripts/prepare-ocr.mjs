import { mkdir, readdir, copyFile } from 'node:fs/promises';
import { resolve } from 'node:path';
const root = resolve('public/ocr');
await mkdir(`${root}/core`, {recursive:true});
await mkdir(`${root}/lang`, {recursive:true});
await copyFile('node_modules/tesseract.js/dist/worker.min.js', `${root}/worker.min.js`);
for (const file of await readdir('node_modules/tesseract.js-core')) {
    if (file.endsWith('.wasm.js')) await copyFile(`node_modules/tesseract.js-core/${file}`, `${root}/core/${file}`);
}
await copyFile('node_modules/@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz', `${root}/lang/eng.traineddata.gz`);
await copyFile('node_modules/tesseract.js/LICENSE.md', `${root}/TESSERACT-LICENSE.txt`);
await copyFile('node_modules/tesseract.js-core/LICENSE', `${root}/TESSERACT-CORE-LICENSE.txt`);
console.log('Prepared self-hosted OCR worker, runtime and English language assets.');
