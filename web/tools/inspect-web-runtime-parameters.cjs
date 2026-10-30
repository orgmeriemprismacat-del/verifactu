'use strict';
/**
 * Read-only ENV catalog for the reviewed canonical WEB release projection.
 * PHP is used only for token_get_all; application code and credentials are
 * never executed or loaded. This is not a builder or a hosting preflight.
 */
const fs=require('node:fs');
const path=require('node:path');
const crypto=require('node:crypto');
const {execFileSync}=require('node:child_process');
const {classify,sourcePath}=require('./audit-public-private-layout.cjs');
const root=path.resolve(__dirname,'../..');
const sha=b=>crypto.createHash('sha256').update(b).digest('hex');
const baseKeys=['SIF_ENV','WEB_DB_HOST','WEB_DB_PORT','WEB_DB_NAME',
 'WEB_DB_USER','WEB_DB_PASSWORD','WEB_DEV_PREFLIGHT_TOKEN'];
const dynamicKeys={
 'web/app/inc/CourseRedsysGatewayGuard.php':['REDSYS_GATEWAY_URL','SIF_REDSYS_PAYMENT_URL'],
 'web/app/inc/Uc107RecoveryPrivateClient.php':['UC107_RECOVERY_PORTAL_HMAC_SECRET','UC107_RECOVERY_SECRETARY_HMAC_SECRET'],
 'web/app/inc/Uc107RecoverySignedProtocol.php':['UC107_RECOVERY_PORTAL_HMAC_SECRET','UC107_RECOVERY_SECRETARY_HMAC_SECRET'],
 'web/app/inc/Uc111PortalEvidenceSignedProtocol.php':['SIF_INTERNAL_API_SECRET','UC107_RECOVERY_PORTAL_HMAC_SECRET']
};
function projection(){
 const m=JSON.parse(fs.readFileSync(path.join(root,'sif/config/pay-domain-deployment.json')));
 const logical=[...m.webFiles,...m.webRuntimeFiles];
 // Read the reviewed verifier's exact exclusions instead of maintaining a
 // second release policy in this reporting tool.
 const verifier=fs.readFileSync(path.join(__dirname,'verify-web-dev-public-staging.cjs'),'utf8');
 const block=verifier.match(/const excluded=new Set\(\[([\s\S]*?)\]\);/);
 if(!block)throw new Error('Canonical WEB exclusion policy not found');
 const strings=block[1].split('\n').map(l=>l.replace(/\/\/.*$/,'')).join('\n');
 const excluded=[...strings.matchAll(/'([^']+)'/g)].map(m=>m[1]);
 const selected=logical.filter(f=>f!=='.htaccess'&&!excluded.includes(f));
 const sources=['web/public/.htaccess',...selected.map(f=>{
  const d=classify(f);
  if(d.target===null||!d.kind.startsWith('PUBLIC_')&&!d.kind.startsWith('PRIVATE_'))
   throw new Error('Unreviewed manifest source '+f);
  return 'web/'+sourcePath(f);
 })];
 if(new Set(sources).size!==sources.length)throw new Error('Duplicate canonical WEB source');
 return {logical,sources,excluded,declaredExcluded:excluded.filter(f=>logical.includes(f))};
}
function codeTokens(files){
 const php=process.env.PHP_BINARY||'php';
 const program=String.raw`$out=[]; foreach(array_slice($argv,1) as $f){
  $s=file_get_contents($f);$clean='';$getenv=[];$super=[];$offset=0;
  foreach(token_get_all($s) as $t){
   if(is_array($t)&&in_array($t[0],[T_STRING,T_NAME_FULLY_QUALIFIED],true)
    &&strtolower(ltrim($t[1],'\\'))==='getenv')$getenv[]=$offset;
   if(is_array($t)&&$t[0]===T_VARIABLE&&in_array($t[1],['$_ENV','$_SERVER'],true))$super[]=$offset;
   if(is_array($t)&&in_array($t[0],[T_COMMENT,T_DOC_COMMENT],true))
    $clean.=preg_replace('/[^\r\n]/',' ',$t[1]);
   else $clean.=is_array($t)?$t[1]:$t;
   $offset+=strlen(is_array($t)?$t[1]:$t);
  }
  $out[]=['file'=>$f,'code'=>$clean,'getenvOffsets'=>$getenv,'superglobalOffsets'=>$super];
 } echo json_encode($out,JSON_THROW_ON_ERROR);`;
 return JSON.parse(execFileSync(php,['-r',program,...files.map(f=>path.join(root,f))],
  {encoding:'utf8',windowsHide:true,maxBuffer:64*1024*1024}));
}
function closingParen(code,start){
 let depth=0,quote=null;
 for(let i=start;i<code.length;i++){
  const c=code[i];
  if(quote){if(c==='\\'){i++;continue;}if(c===quote)quote=null;continue;}
  if(c==='\''||c==='"'){quote=c;continue;}
  if(c==='(')depth++;
  else if(c===')'&&--depth===0)return i;
 }
 throw new Error('Unbalanced getenv expression');
}
function typeFor(name){
 if(name==='SIF_ENV')return {kind:'enum',values:['development'],scope:'WEB_DEV'};
 if(name==='PRISMA_ENV')return {kind:'environment_alias',note:'Legacy fallback in selected SIF clients; SIF_ENV takes priority'};
 if(name==='WEB_DB_PORT')return {kind:'integer',min:1,max:65535,consumerDefault:'3306'};
 if(name==='WEB_DB_NAME')return {kind:'enum',values:['web_dev'],scope:'WEB_DEV'};
 if(name==='WEB_DB_HOST')return {kind:'database_host',requiredBy:'WEB database connection'};
 if(name==='WEB_DB_USER')return {kind:'database_user',requiredBy:'WEB database connection'};
 if(name==='WEB_DB_PASSWORD')return {kind:'secret',requiredBy:'WEB database connection',noPublicValue:true};
 if(name==='WEB_DEV_PREFLIGHT_TOKEN')return {kind:'secret',minLength:32,maxLength:256,printableAscii:true};
 if(['WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED','WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED'].includes(name))
  return {kind:'boolean_flag',absentDoesNotEnable:false,
   consumerDefault:'Enabled in development; authoritative pricing also requires web_dev. Explicit 0 disables.',
   source:'web/app/inc/CourseRegistrationDevActivation.php'};
 if(/(?:_ENABLED|_CONFIRMED|_COMPAT|_ALLOW_HTTP|_SANDBOX_ONLY)$/.test(name))return {kind:'boolean_flag',absentDoesNotEnable:true};
 if(name==='WEB_DEV_SMTP_MODE')return {kind:'enum',values:['mock','sink','redirect'],consumerDefault:null,note:'Required when the DEV Comvive mail wrapper is invoked'};
 if(name==='WEB_DEV_SMTP_TEST_RECIPIENT')return {kind:'email',noCrlf:true,requiredWhen:'WEB_DEV_SMTP_MODE=redirect'};
 if(name==='SIF_AEAT_MODE')return {kind:'diagnostic_mode',note:'WEB preflight only rejects production/prod; this is not a WEB AEAT transport setting'};
 if(name==='SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS')return {kind:'integer',min:300,max:2592000,consumerDefault:null,businessApprovalRequired:true};
 if(name==='WEB_UC116_REISSUED_RECEIPT_TTL_SECONDS')return {kind:'integer',min:60,max:900,consumerDefault:null};
 if(name==='SIF_NOVICE_EVIDENCE_MAX_BYTES')return {kind:'integer',min:1,max:5242880};
 if(name==='SIF_NOVICE_EVIDENCE_ALLOWED_MIME')return {kind:'mime_list',allowed:['application/pdf','image/jpeg','image/png']};
 if(name==='GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL')return {kind:'date',format:'Y-m-d',timezone:'Europe/Madrid',calendarValid:true};
 if(name==='GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST')return {kind:'sha256_allowlist',private:true,consumerValidationRequired:true};
 if(name==='UC107_CONFIRMATION_RECOVERY_STAFF_ROLES')return {kind:'role_list',separator:',',itemPattern:'^[A-Z0-9_-]{2,50}$',maxLength:1024};
 if(name==='WEB_UC116_SIF_ROLE')return {kind:'role',pattern:'^[A-Z0-9][A-Z0-9_.:-]{0,63}$'};
 if(name==='WEB_UC020B_SIF_STAGE_ROLES')return {kind:'role_list',itemPattern:'^[A-Z][A-Z0-9_.:-]{0,63}$'};
 if(/_ROLES$/.test(name))return {kind:'role_list',consumerValidationRequired:true};
 if(['WEB_UC116_SIF_ACTOR','WEB_UC020B_SIF_STAGE_ACTOR'].includes(name))return {kind:'actor',pattern:'^[A-Za-z0-9@._:-]{1,100}$'};
 if(/_ACTOR(?:_ID)?$/.test(name))return {kind:'actor',consumerValidationRequired:true};
 if(['SIF_INTERNAL_API_KEY_ID','WEB_UC116_SIF_KEY_ID'].includes(name))return {kind:'key_id',pattern:'^[A-Za-z0-9._-]{1,64}$',note:'Common API pattern is required by its strictest reviewed consumer'};
 if(['UC107_RECOVERY_PORTAL_HMAC_SECRET','UC107_RECOVERY_SECRETARY_HMAC_SECRET','UC111_PORTAL_EVIDENCE_HMAC_SECRET'].includes(name))return {kind:'secret',minLength:32,maxLength:4096,trimNonblank:true,distinctKeyConstraints:true};
 if(/(?:HMAC_SECRET|PAYMENT_HANDOFF_SECRET|SIF_INTERNAL_API_SECRET|WEB_UC116_SIF_SECRET)$/.test(name))return {kind:'secret',minLength:32};
 if(/(?:PASSWORD|MERCHANT_KEY|LEGACY_REDSYS_KEY)$/.test(name))return {kind:'secret',consumerValidationRequired:true,noPublicValue:true};
 if(/_REVIEW_DIR$/.test(name))return {kind:'private_directory',mustBeOutsideDocumentRoot:true,symlinksForbidden:true};
 if(/_SIGNED_PATH$/.test(name))return {kind:'signed_path',startsWith:'/',consumerValidationRequired:true};
 if(name==='SIF_INTERNAL_API_BASE_URL')return {kind:'origin',developmentValue:'https://pay-dev.prisma.cat'};
 if(name==='SIF_REDSYS_EXPECTED_PAY_HOST')return {kind:'host',developmentValue:'pay-dev.prisma.cat'};
 if(name==='SIF_REDSYS_EXPECTED_GATEWAY_HOST')return {kind:'host',developmentValue:'sis-t.redsys.es'};
 if(['REDSYS_GATEWAY_URL','SIF_REDSYS_PAYMENT_URL'].includes(name))return {kind:'url',developmentValue:'https://sis-t.redsys.es:25443/sis/realizarPago',note:'Native gateway compatibility check, not permission to enable V1'};
 if(name==='SIF_REDSYS_CALLBACK_URL')return {kind:'url',developmentValue:'https://pay-dev.prisma.cat/api/redsys/callback.php'};
 if(name==='WEB_UC020B_SIF_STAGE_URL')return {kind:'url',developmentValue:'https://pay-dev.prisma.cat/api/discount-sensitive/stage-pending.php',optionalDefaultHttpsPort:true};
 if(['PRISMA_CAMPUS_EXPECTED_ORIGIN','UC111_EVIDENCE_WEB_BASE_URL'].includes(name))return {kind:'origin',https:true,consumerValidationRequired:true};
 if(name==='WEB_ALLOWED_ORIGINS')return {kind:'origin_list',separator:'comma or semicolon',consumerDefault:'known request-host origins'};
 if(/(?:_URL|_WSDL)$/.test(name))return {kind:'url',consumerValidationRequired:true};
 if(name==='WEB_UC020B_PENDING_CATALOG_JSON')return {kind:'json_document',consumerValidationRequired:true};
 return {kind:'consumer_validated_string',consumerValidationRequired:true};
}
function family(name){
 if(baseKeys.includes(name))return 'base_web_and_preflight';
 if(name==='PRISMA_ENV')return 'legacy_environment_alias';
 if(name.startsWith('WEB_DEV_SMTP_'))return 'development_mail_control';
 if(name.startsWith('WEB_CARNET_JOVE_'))return 'carnet_jove';
 if(/^WEB_(?:ACCREDITATION|AUTHOR_DETAIL|CATALOG|CONTACT|CONTESTS|DISCOUNT_INFO|GENERIC_PAGES|JORNADES|MEETINGS|PEOPLE|PROFILES|SUMMER|TASTETS|TUTOR|WORKSHOPS)/.test(name))return 'gated_public_content';
 if(name.startsWith('WEB_UC020B_'))return 'sensitive_discount_pending_enrollment';
 if(name.startsWith('WEB_UC116_'))return 'documentary_offer_acceptance';
 if(/UC107_|UC111_|PRISMA_CAMPUS_|SIF_NOVICE_/.test(name))return 'campus_recovery_and_evidence';
 if(/^REDSYS_|^SIF_GROUP_LEGACY_|^SIF_TALLER_LEGACY_|^SIF_REDSYS_MERCHANT_KEY$/.test(name))return 'native_redsys_v1_compatibility';
 if(/^SIF_INTERNAL_|^SIF_GIFT_REDEMPTION_|^SIF_REDSYS_INTENT_/.test(name))return 'web_to_canonical_pay_api';
 if(/GROUPED_PAYMENT|CHECKOUT_HMAC_SECRET|PAYMENT_HANDOFF_SECRET|UC091_GROUP_QUOTE/.test(name))return 'checkout_and_confirmation_capabilities';
 if(/^WEB_COURSE_|WEB_SIF_CREDIT/.test(name))return 'authoritative_pricing_and_promotions';
 if(/^SIF_AEAT_/.test(name))return 'diagnostic_only_aeat_guards';
 return 'conditional_payment_feature';
}
function localDefault(name,tail){
 const fallback=tail.match(/^[)\s]*(?:\?:|\?\?)\s*(['"])([^'"]*)\1/);
 if(fallback){
  const secret=typeFor(name).kind==='secret';
  return {kind:'literal_fallback',...(secret&&fallback[2]!==''?{valueRedacted:true}:{value:fallback[2]})};
 }
 const env=tail.match(/^[)\s]*\?:\s*getenv\(\s*(['"])([A-Z][A-Z0-9_]*)\1/);
 if(env)return {kind:'environment_fallback',name:env[2]};
 if(name==='WEB_DB_PORT')return {kind:'consumer_assignment_fallback',value:'3306'};
 if(name==='WEB_ALLOWED_ORIGINS')return {kind:'request_host_default',source:'PublicWebMutationAuthorization::assertSameOriginAjax'};
 return {kind:'no_inline_fallback',note:'Unset getenv is false; consumer casts, rejects or gates it'};
}
function inspect(){
 const p=projection();
 const phpFiles=p.sources.filter(f=>/^web\/(?:app|public)\//.test(f)&&f.endsWith('.php'));
 const tokenized=codeTokens(phpFiles);
 const parameters=new Map(),unresolvedDynamic=[],dynamicCalls=[],serverReads=[];
 const sourceRecords=[];
 for(const entry of tokenized){
  const file=path.relative(root,entry.file).split(path.sep).join('/'),code=entry.code;
  sourceRecords.push({file,sha256:sha(fs.readFileSync(entry.file))});
  for(const offset of entry.getenvOffsets){
   // PHP token offsets count UTF-8 bytes; JS string offsets use UTF-16 units.
   const index=Buffer.from(code).subarray(0,offset).toString('utf8').length;
   const match=/^\\?getenv\s*\(/i.exec(code.slice(index));
   if(!match)throw new Error('Unsupported getenv token at '+file);
   const open=index+match[0].length-1,end=closingParen(code,open);
   const argument=code.slice(open+1,end).trim();
   const line=code.slice(0,index).split('\n').length;
   const literal=argument.match(/^(['"])([A-Z][A-Z0-9_]*)\1$/);
   let names=literal?[literal[2]]:dynamicKeys[file];
   if(!literal){
    dynamicCalls.push({file,line,argumentKind:argument.startsWith('$')?'variable_or_conditional':'nonliteral',resolvedNames:names||[]});
    if(!names){unresolvedDynamic.push({file,line});continue;}
    if(names.some(name=>!code.includes("'"+name+"'")&&!code.includes('"'+name+'"')))
     throw new Error('Dynamic ENV name is no longer grounded in '+file);
   }
   for(const name of names){
    if(!parameters.has(name))parameters.set(name,{name,globalRequired:baseKeys.includes(name),
     family:family(name),typeProposal:typeFor(name),reads:[]});
    parameters.get(name).reads.push({file,line,kind:literal?'literal_getenv':'resolved_dynamic_getenv',
     default:localDefault(name,code.slice(end+1,end+180))});
   }
  }
  for(const offset of entry.superglobalOffsets){
   const index=Buffer.from(code).subarray(0,offset).toString('utf8').length;
   const match=/^\$_(ENV|SERVER)\s*\[\s*(['"])([^'"\r\n]+)\2\s*\]/.exec(code.slice(index));
   if(match)serverReads.push({source:'$_'+match[1],name:match[3],file,line:code.slice(0,index).split('\n').length});
  }
 }
 const catalog=[...parameters.values()].sort((a,b)=>a.name.localeCompare(b.name));
 const flagsByFile=new Map();
 for(const row of catalog)if(row.typeProposal.kind==='boolean_flag')for(const r of row.reads){
  if(!flagsByFile.has(r.file))flagsByFile.set(r.file,new Set());flagsByFile.get(r.file).add(row.name);
 }
 for(const row of catalog){
  row.consumerFiles=[...new Set(row.reads.map(r=>r.file))].sort();
  row.coLocatedFeatureGates=[...new Set(row.consumerFiles.flatMap(f=>[...(flagsByFile.get(f)||[])]))].filter(n=>n!==row.name).sort();
  row.coLocatedGatesAreNotACompleteCallGraph=true;
 }
 const examplePath='web/app/inc/development-php-process.environment.example.txt';
 const example=fs.readFileSync(path.join(root,examplePath),'utf8');
 const exampleKeys=[...example.matchAll(/^([A-Z][A-Z0-9_]*)\s*=/gm)].map(m=>m[1]);
 const iniPath='web/config/hosting/web-dev-runtime-secrets.example.ini';
 const iniText=fs.existsSync(path.join(root,iniPath))?fs.readFileSync(path.join(root,iniPath),'utf8'):'';
 const iniKeys=[...iniText.matchAll(/^([A-Z][A-Z0-9_]*)\s*=/gm)].map(m=>m[1]);
 const documentedKeys=[...iniText.matchAll(/^\s*(?:[;#]\s*)?([A-Z][A-Z0-9_]*)\s*=/gm)].map(m=>m[1]);
 const bootstrapPath='web/config/hosting/web-dev-runtime-bootstrap.php';
 const bootstrapText=fs.existsSync(path.join(root,bootstrapPath))?fs.readFileSync(path.join(root,bootstrapPath),'utf8'):'';
 const typesBlock=bootstrapText.match(/\$types\s*=\s*\[([\s\S]*?)\];/);
 const bootstrapTypes=Object.fromEntries(typesBlock?[...typesBlock[1].matchAll(/'([A-Z][A-Z0-9_]*)'\s*=>\s*'([^']+)'/g)].map(m=>[m[1],m[2]]):[]);
 for(const row of catalog)row.bootstrapType=bootstrapTypes[row.name]||null;
 return {ok:unresolvedDynamic.length===0,scope:'REVIEWED_WEB_RELEASE_RUNTIME_PARAMETER_SOURCE_INVENTORY_ONLY',
  sourceCommit:execFileSync('git',['rev-parse','HEAD'],{cwd:root,encoding:'utf8'}).trim(),
  sourceWorkingTreeModified:execFileSync('git',['status','--porcelain'],{cwd:root,encoding:'utf8'}).trim()!=='',
  closure:{manifestLogicalSources:p.logical.length,uniqueManifestLogicalSources:new Set(p.logical).size,
   configuredPayOnlyExclusions:p.excluded.length,declaredPayOnlyExclusions:p.declaredExcluded,
   reviewedWebFiles:p.sources.length,phpAppAndPublicFilesScanned:phpFiles.length,
   privateVendorSourcesScanned:false,unreviewedPublicFilesAutomaticallyScanned:false,
   excludesOriginalDatasetsAndHostingPrivateFiles:true},
  parameterCount:catalog.length,literalParameterCount:catalog.filter(x=>x.reads.some(r=>r.kind==='literal_getenv')).length,
  dynamicCalls,unresolvedDynamic,baseGloballyRequiredKeys:baseKeys,parameters:catalog,
  superglobalReads:serverReads,
  superglobalNote:'SERVER entries are request/server metadata, not automatically ENV configuration keys. No header is trusted as a runtime secret.',
  processExample:{source:examplePath,activeKeys:exampleKeys,
   catalogKeysAbsentFromActiveExample:catalog.filter(p=>!exampleKeys.includes(p.name)).map(p=>p.name),
   exampleKeysOutsideCatalog:exampleKeys.filter(n=>!parameters.has(n))},
  hostingIniExample:{source:iniPath,activeKeys:iniKeys,
   documentedKeys,
   catalogKeysAbsentFromActiveExample:catalog.filter(p=>!iniKeys.includes(p.name)).map(p=>p.name),
   catalogKeysNotDocumented:catalog.filter(p=>!documentedKeys.includes(p.name)).map(p=>p.name)},
  bootstrapCatalog:{source:bootstrapPath,sha256:sha(Buffer.from(bootstrapText)),typeMap:bootstrapTypes,
   catalogKeysMissingFromBootstrap:catalog.filter(p=>!bootstrapTypes[p.name]).map(p=>p.name),
   bootstrapKeysOutsideCatalog:Object.keys(bootstrapTypes).filter(n=>!parameters.has(n))},
  nonEnvironmentConfiguration:[
   {kind:'SMTP constructor arguments',sources:['web/app/MailSMTP.php','web/app/MailSMTPComvive.php','web/app/MailSMTPFile.php'],
    note:'username/password and mail identities are constructor arguments; hosts/ports are fixed by each wrapper. Only MailSMTPComvive consumes WEB_DEV_SMTP_MODE and WEB_DEV_SMTP_TEST_RECIPIENT. There is no universal SMTP_HOST/SMTP_USER/SMTP_PASSWORD ENV bundle.'},
   {kind:'PHP mail transport',sources:['web/app/Mail.php','web/app/inc/NewsletterConfirmation.php','web/public/ajax/mailingNou.php'],
    note:'Mail::sendMessage calls mb_send_mail; newsletter consumers instantiate Mail. Hosting PHP/mail transport is separate from SMTP-wrapper constructor credentials and is not intercepted by the Comvive DEV mode.'},
   {kind:'Database-managed legacy invitation key',sources:['web/app/inc/GroupedPaymentAccessToken.php','web/app/inc/GroupedPaymentLegacyCompatibility.php'],
    note:'params.keyEncriptar is an existing private business configuration source, not an invented runtime ENV key.'}
  ],
  sharedKeyConstraints:[
   {keys:['UC107_RECOVERY_PORTAL_HMAC_SECRET','UC107_RECOVERY_SECRETARY_HMAC_SECRET'],relationship:'must differ when both configured',source:'web/app/inc/Uc107RecoverySignedProtocol.php'},
   {keys:['UC111_PORTAL_EVIDENCE_HMAC_SECRET','SIF_INTERNAL_API_SECRET'],relationship:'must differ when both configured',source:'web/app/inc/Uc111PortalEvidenceSignedProtocol.php'},
   {keys:['UC111_PORTAL_EVIDENCE_HMAC_SECRET','UC107_RECOVERY_PORTAL_HMAC_SECRET'],relationship:'must differ when both configured',source:'web/app/inc/Uc111PortalEvidenceSignedProtocol.php'},
   {keys:['SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET','UC017_GIFT_CHECKOUT_HMAC_SECRET'],relationship:'preferred SIF-prefixed key, then legacy fallback when preferred is blank',source:'web/app/GiftCheckoutToken.php'}
  ],
  sourceRecords,limitations:[
   'Catalog membership is source-grounded, not evidence that any feature is enabled or configured on hosting.',
   'Only seven base/bootstrap keys are globally required. Optional feature values may remain absent; this inventory never supplies defaults or activates flags.',
   'Absence is not universally OFF: the two CourseRegistrationDevActivation flags intentionally default ON in DEV, without Redsys or fiscal activation.',
   'Native Redsys compatibility consumers do not make V1 credentials global requirements of canonical PAY.',
   'Type proposals marked consumerValidationRequired need the feature consumer contract; this tool does not invent bounds.',
   'A co-located feature gate is a source hint, not proof that all callers use that gate.'
  ],hostingVerified:false,activationAuthorized:false,actualEnvironmentValuesRead:false};
}
if(require.main===module){try{const result=inspect();console.log(JSON.stringify(result,null,2));process.exitCode=result.ok?0:1;}
 catch(error){console.error(error.message);process.exitCode=1;}}
module.exports={inspect};
