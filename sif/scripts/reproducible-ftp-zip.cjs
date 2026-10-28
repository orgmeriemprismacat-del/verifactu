'use strict';
// Deterministic, uncompressed ZIP archives for FTPS. Fixed timestamps, sorted
// POSIX paths and file modes. No external zip program or network dependency.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const table = Array.from({length:256}, (_,n) => {
  let c=n;
  for (let i=0;i<8;i++) c=(c & 1) ? (0xedb88320 ^ (c >>> 1)) : (c >>> 1);
  return c>>>0;
});
function crc32(bytes) {
  let c=0xffffffff;
  for (const byte of bytes) c=table[(c^byte)&255]^(c>>>8);
  return (c^0xffffffff)>>>0;
}
function relativeFiles(folder) {
  const found=[];
  function visit(dir) {
    for (const ent of fs.readdirSync(dir,{withFileTypes:true})) {
      const filename=path.join(dir,ent.name),stat=fs.lstatSync(filename);
      if (stat.isSymbolicLink()) throw Error('SYMLINK_IN_FTP_RELEASE: '+filename);
      if (stat.isDirectory()) visit(filename);
      else if (stat.isFile()) found.push(path.relative(folder,filename).split(path.sep).join('/'));
      else throw Error('NON_REGULAR_FTP_RELEASE_FILE: '+filename);
    }
  }
  visit(folder);
  return found.sort();
}
function archiveDirectory(folder, archivePath) {
  if (!fs.statSync(folder).isDirectory() || fs.existsSync(archivePath)) throw Error('INVALID_ZIP_DESTINATION');
  const files=relativeFiles(folder);
  if (files.length > 65535) throw Error('ZIP64_REQUIRED_TOO_MANY_FILES');
  const fd=fs.openSync(archivePath,'wx');
  const central=[];
  let offset=0;
  try {
    for (const rel of files) {
      const name=Buffer.from(rel,'utf8'),body=fs.readFileSync(path.join(folder,rel));
      if (name.length>65535 || body.length>0xffffffff || offset>0xffffffff) throw Error('ZIP64_REQUIRED');
      const crc=crc32(body),local=Buffer.alloc(30);
      local.writeUInt32LE(0x04034b50,0);local.writeUInt16LE(20,4);
      local.writeUInt16LE(0x0800,6);local.writeUInt16LE(0,8);
      local.writeUInt16LE(0,10);local.writeUInt16LE(33,12);
      local.writeUInt32LE(crc,14);local.writeUInt32LE(body.length,18);
      local.writeUInt32LE(body.length,22);local.writeUInt16LE(name.length,26);
      fs.writeSync(fd,local);fs.writeSync(fd,name);fs.writeSync(fd,body);
      const record=Buffer.alloc(46);
      record.writeUInt32LE(0x02014b50,0);record.writeUInt16LE(0x0314,4);
      record.writeUInt16LE(20,6);record.writeUInt16LE(0x0800,8);
      record.writeUInt16LE(0,10);record.writeUInt16LE(0,12);record.writeUInt16LE(33,14);
      record.writeUInt32LE(crc,16);record.writeUInt32LE(body.length,20);
      record.writeUInt32LE(body.length,24);record.writeUInt16LE(name.length,28);
      record.writeUInt32LE((0o100644*65536)>>>0,38);record.writeUInt32LE(offset,42);
      central.push([record,name]);offset+=local.length+name.length+body.length;
    }
    const centralOffset=offset;
    for (const [record,name] of central) {fs.writeSync(fd,record);fs.writeSync(fd,name);offset+=record.length+name.length;}
    if (offset>0xffffffff || offset-centralOffset>0xffffffff) throw Error('ZIP64_REQUIRED');
    const end=Buffer.alloc(22);end.writeUInt32LE(0x06054b50,0);
    end.writeUInt16LE(files.length,8);end.writeUInt16LE(files.length,10);
    end.writeUInt32LE(offset-centralOffset,12);end.writeUInt32LE(centralOffset,16);
    fs.writeSync(fd,end);
  } catch (error) {fs.closeSync(fd);fs.rmSync(archivePath,{force:true});throw error;}
  fs.closeSync(fd);
  return {archive:archivePath,files:files.length,sha256:crypto.createHash('sha256').update(fs.readFileSync(archivePath)).digest('hex')};
}
function verifyArchive(folder,archivePath) {
  const buf=fs.readFileSync(archivePath),end=buf.length-22;
  if (end<0 || buf.readUInt32LE(end)!==0x06054b50 || buf.readUInt16LE(end+20)!==0) throw Error('INVALID_ZIP_EOCD');
  const count=buf.readUInt16LE(end+10),centralSize=buf.readUInt32LE(end+12);
  let cursor=buf.readUInt32LE(end+16);
  if (cursor+centralSize!==end || count!==buf.readUInt16LE(end+8)) throw Error('INVALID_ZIP_CENTRAL_DIRECTORY');
  const expected=relativeFiles(folder),received=[];
  for(let i=0;i<count;i++) {
    if(cursor+46>end || buf.readUInt32LE(cursor)!==0x02014b50) throw Error('INVALID_ZIP_CENTRAL_HEADER');
    const flags=buf.readUInt16LE(cursor+8),method=buf.readUInt16LE(cursor+10);
    const crc=buf.readUInt32LE(cursor+16),size=buf.readUInt32LE(cursor+20);
    const fnameLen=buf.readUInt16LE(cursor+28),extra=buf.readUInt16LE(cursor+30),comment=buf.readUInt16LE(cursor+32);
    const localOff=buf.readUInt32LE(cursor+42),fname=buf.subarray(cursor+46,cursor+46+fnameLen).toString('utf8');
    if(flags!==0x0800 || method!==0 || fname.includes('..') || fname.startsWith('/') ||
      buf.readUInt32LE(localOff)!==0x04034b50 || buf.readUInt16LE(localOff+26)!==fnameLen ||
      buf.subarray(localOff+30,localOff+30+fnameLen).toString('utf8')!==fname) throw Error('INVALID_ZIP_ENTRY: '+fname);
    const dataOff=localOff+30+fnameLen+buf.readUInt16LE(localOff+28),bytes=buf.subarray(dataOff,dataOff+size);
    if(bytes.length!==size || crc32(bytes)!==crc || !bytes.equals(fs.readFileSync(path.join(folder,fname)))) throw Error('ZIP_CONTENT_MISMATCH: '+fname);
    received.push(fname);cursor+=46+fnameLen+extra+comment;
  }
  if(cursor!==end || JSON.stringify(expected)!==JSON.stringify(received)) throw Error('ZIP_FILE_LIST_MISMATCH');
  return {ok:true,files:count};
}
module.exports={archiveDirectory,verifyArchive};
