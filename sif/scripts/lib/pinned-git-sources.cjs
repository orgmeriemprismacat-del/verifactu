'use strict';
// A clean git status is necessary but not sufficient: ignored or substituted
// files must never be promoted as though their bytes came from HEAD.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {execFileSync} = require('node:child_process');
const fail = reason => { throw new Error('FTP_SOURCE_NOT_PINNED_TO_COMMIT: ' + reason); };
const safe = relative => typeof relative === 'string' && relative.length > 0 &&
  !relative.startsWith('/') && !relative.includes('\\') && !relative.includes('\0') &&
  relative.split('/').every(part => part !== '' && part !== '.' && part !== '..');
function blobSha(data) {
  return crypto.createHash('sha1')
    .update(Buffer.from('blob ' + data.length + '\0'))
    .update(data).digest('hex');
}
function open(repoRoot) {
  const root=fs.realpathSync(repoRoot);
  const head=execFileSync('git',['rev-parse','HEAD'],{
    cwd:root,encoding:'utf8',windowsHide:true,timeout:30000}).trim();
  if (!/^[a-f0-9]{40}$/.test(head)) fail('expected a SHA-1 Git HEAD commit');
  const raw=execFileSync('git',['ls-tree','-r','-z','HEAD'],{
    cwd:root,encoding:'buffer',windowsHide:true,timeout:60000,maxBuffer:64*1024*1024});
  const tracked=new Map();
  let start=0;
  while(start<raw.length) {
    const end=raw.indexOf(0,start);
    if(end<0) fail('truncated Git tree listing');
    const line=raw.subarray(start,end).toString('utf8');
    const sep=line.indexOf('\t');
    if(sep<1) fail('malformed Git tree listing');
    const [mode,kind,sha]=line.slice(0,sep).split(' ');
    const relative=line.slice(sep+1);
    if (!safe(relative)||tracked.has(relative)) fail('unsafe or duplicate path from Git');
    tracked.set(relative,{mode,kind,sha});
    start=end+1;
  }
  function assertCommittedFile(relative,bytes) {
    if (!safe(relative)||!Buffer.isBuffer(bytes)) fail('invalid requested source');
    const entry=tracked.get(relative);
    if (!entry||entry.kind!=='blob'||!['100644','100755'].includes(entry.mode)||
        !/^[a-f0-9]{40}$/.test(entry.sha)) fail('untracked/symlink/non-file: '+relative);
    const filename=path.join(root,...relative.split('/'));
    if (!fs.existsSync(filename)||fs.lstatSync(filename).isSymbolicLink()||
        !fs.lstatSync(filename).isFile()||
        !fs.realpathSync(filename).startsWith(root+path.sep)) {
      fail('unsafe source filesystem path: '+relative);
    }
    if (blobSha(bytes)!==entry.sha) fail('source bytes differ from Git HEAD: '+relative);
    return entry.sha;
  }
  return {head,assertCommittedFile,trackedFiles:tracked.size};
}
module.exports={open,blobSha};
