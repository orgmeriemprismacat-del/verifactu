'use strict';
// Offline verifier for a previously built WEB/PAY FTPS bundle.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const {verifyArchive}=require('./reproducible-ftp-zip.cjs');
const root=path.resolve(process.argv[2] || '.codex-temp/web-pay-ftp');
const safe=p=>typeof p==='string' && !p.startsWith('/') && !p.includes('\\') &&
  p.split('/').every(x=>x && x!=='.' && x!=='..');
const digest=p=>crypto.createHash('sha256').update(fs.readFileSync(p)).digest('hex');
const listing=JSON.parse(fs.readFileSync(path.join(root,'bundle-integrity.json')));
if(listing.readyToActivate!==false || !Array.isArray(listing.files)) throw Error('INVALID_BUNDLE_INTEGRITY');
const seen=new Set();
for(const item of listing.files) {
  if(!safe(item.path)||seen.has(item.path)||!(/^[a-f0-9]{64}$/).test(item.sha256)) throw Error('UNSAFE_OR_DUPLICATE_BUNDLE_ENTRY');
  seen.add(item.path);
  const file=path.join(root,item.path);
  if(!fs.existsSync(file)||!fs.lstatSync(file).isFile()||fs.lstatSync(file).isSymbolicLink() ||
     digest(file)!==item.sha256) throw Error('BUNDLE_HASH_MISMATCH: '+item.path);
}
const actual=[];
function walk(dir){
  for(const entry of fs.readdirSync(dir,{withFileTypes:true})){
    const name=path.join(dir,entry.name),stat=fs.lstatSync(name);
    if(stat.isSymbolicLink()) throw Error('BUNDLE_SYMLINK: '+name);
    if(stat.isDirectory()) walk(name);
    else if(stat.isFile() && name!==path.join(root,'bundle-integrity.json')) actual.push(path.relative(root,name).split(path.sep).join('/'));
    else if(!stat.isFile()) throw Error('BUNDLE_NON_REGULAR_FILE: '+name);
  }
}
walk(root);
if(actual.length!==seen.size || actual.some(x=>!seen.has(x))) throw Error('EXTRA_OR_UNLISTED_BUNDLE_FILE');
const archives={};
for(const host of ['web-dev','pay-dev']){
  const file=host.toUpperCase()+'-FTPS.zip';
  if(!seen.has(file)) throw Error('MISSING_FTP_ARCHIVE: '+file);
  archives[host]=verifyArchive(path.join(root,host),path.join(root,file));
}
const manifest=JSON.parse(fs.readFileSync(path.join(root,'manifest.json')));
if(manifest.codeDependenciesComplete!==true || manifest.readyToActivate!==false) throw Error('BUNDLE_CODE_GATE_NOT_COMPLETE');
console.log(JSON.stringify({ok:true,sourceCommit:manifest.sourceCommit,files:seen.size,archives,readyToActivate:false},null,2));
