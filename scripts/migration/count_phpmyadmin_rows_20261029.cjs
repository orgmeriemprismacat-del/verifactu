'use strict';
// Stream-only source row census for the exact 28/10/2026 phpMyAdmin tuple-line
// format. Never materializes billing rows, connects to SQL, or outputs PII.
// Unknown INSERT layouts fail closed rather than returning misleading counts.
const fs=require('node:fs');
const readline=require('node:readline');
const header=/^INSERT INTO \x60([A-Za-z_][A-Za-z0-9_]*)\x60 \((.*)\) VALUES\s*$/;
async function countRows(file){
 const counts=new Map();
 const input=fs.createReadStream(file,{encoding:'utf8'});
 const rl=readline.createInterface({input,crlfDelay:Infinity});
 let active=null,lineno=0;
 try{
  for await(const line of rl){
   lineno++;
   if(line.startsWith('INSERT INTO ')){
    if(active!==null)throw Error('INSERT_WHILE_PREVIOUS_UNTERMINATED:'+lineno);
    const match=header.exec(line);
    if(!match)throw Error('UNSUPPORTED_INSERT_HEADER:'+lineno);
    active=match[1];
    if(!counts.has(active))counts.set(active,0);
    continue;
   }
   if(active===null)continue;
   if(line.startsWith('(')){
    const trimmed=line.trimEnd();
    if(!trimmed.endsWith('),')&&!trimmed.endsWith(');'))
     throw Error('UNSUPPORTED_TUPLE_LINE:'+active+':'+lineno);
    counts.set(active,counts.get(active)+1);
    if(trimmed.endsWith(');'))active=null;
    continue;
   }
   if(line.trim()===''||line.trimStart().startsWith('--'))continue;
   throw Error('UNSUPPORTED_ROW_OR_STATEMENT:'+active+':'+lineno);
  }
  if(active!==null)throw Error('UNTERMINATED_INSERT:'+active);
 }finally{
  rl.close();
  input.destroy();
 }
 return Object.fromEntries([...counts].sort(([a],[b])=>a.localeCompare(b)));
}
module.exports={countRows};
