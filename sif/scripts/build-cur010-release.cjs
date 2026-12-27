#!/usr/bin/env node
// Canonical sources remain intranet/app. Generate only the reviewed PAY-private
// owner dependencies (not INTRA configuration, credentials or its legacy API).
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const root=path.resolve(__dirname,'../..');
const out=path.join(root,'sif/src/cur010-release');
const read=p=>fs.readFileSync(path.join(root,'intranet',p),'utf8');
const files={};
const app=(n,c)=>files['app/'+n+'.php']=c;
const copies=["CourseCancellationAcademicEffects","CourseCancellationBatchExecutor","CourseCancellationBatchPlan","CourseCancellationChildFacts","CourseCancellationCommercialOwner","CourseCancellationDurableOwner","CourseCancellationImpactReader","CourseCancellationNativeProducer","CourseCancellationNextEditions","CourseCancellationNoticeHandoff","CourseCancellationPayFacts","CourseCancellationPreview","CourseCancellationPreviewView","CourseCancellationQaDelivery","CourseCancellationSpecialistBridge","CourseCancellationWebAdmissionFence","CourseStatusCommunicationPlanner","CourseStatusEditionLease","Cur010ActivationNoticeSnapshot","Cur010ActivationPaymentAdapter","Cur010ActivationPendingEffects","Cur010RemoteProtocol","IntranetCourseStateManager","SifAuthenticatedActor","Usuari","Text","Date","IntranetPrivateTemplatePath"];
for(const n of copies) app(n,read('app/'+n+'.php'));
const methods=(src,names,indent='    ')=>
    names.map(n=>{
        const re=new RegExp('^'+indent+'(?:public|private) static function '+n+'\\([^]*?\\n'+indent+'}', 'm');
        const m=src.match(re);
        if(!m) throw Error('CUR010 source method missing: '+n);
        return m[0];
    }).join('\n\n');
const header='<?php\ndeclare(strict_types=1);\n// Generated selective PAY release. Do not edit; see sif/scripts/build-cur010-release.cjs.\n';
let command=read('app/IntranetCancellationCommand.php');
const constants=command.match(/^    private const TABLE[^]*?FROM inscripcions i WHERE ID=\? AND BINARY DNI=BINARY \?";/m);
if(!constants) throw Error('CUR010 canonical journal source missing');
let evidence=methods(command,['ensure','restoreIntent','automatic','zeroDecisionCurrent','approved','acknowledged','one','fingerprint','batchBinding','restoreBatchBinding','assertBatchJob','readBatchProgress']);
if(!evidence.includes("getenv('INTRA_CANCELLATION_2008_PAID')!=='1'")) throw Error('CUR010 paid gate changed; review remote binding');
evidence=evidence.replace("getenv('INTRA_CANCELLATION_2008_PAID')!=='1'","!Cur010RemotePaidGate::enabled()");
app('IntranetCancellationCommand',header+
"require_once __DIR__.'/IntranetCancellationModal.php';\n"+
"final class Cur010RemotePaidGate\n{\n"+
"    private static ?bool $paid=null;\n"+
"    public static function bind(bool $paid):void {\n"+
"        if (self::$paid!==null) throw new LogicException('CUR010 paid gate already bound');\n"+
"        self::$paid=$paid;\n    }\n"+
"    public static function enabled():bool {return self::$paid===true;}\n}\n"+
"final class IntranetCancellationCommand\n{\n"+constants[0]+"\n\n"+evidence+"\n}\n");
app('IntranetCancellationModal',header+'final class IntranetCancellationModal\n{\n'+methods(read('app/IntranetCancellationModal.php'),['cents','day'])+'\n}\n');
const state=read('app/IntranetCourseStateCommand.php');
const fields=state.match(/^    private static function fields[^\n]*\n    \{[^\n]*\}/m);
if(!fields) throw Error('CUR010 command fields missing');
app('IntranetCourseStateCommand',header+"require_once __DIR__.'/IntranetCourseStateManager.php';\nfinal class IntranetCourseStateCommand\n{\n"+fields[0]+'\n'+methods(state,['parse'])+'\n}\n');
app('MailSMTPComvive',header+'class MailSMTPComvive\n{\n'+methods(read('app/MailSMTPComvive.php'),['prepareEnvelope','qaEnvelope','signatura'],'   ')+'\n}\n');
const template=read('app/Template.php');
const templateMethods=['getTemplate_Secretaria_AnularCurs_Alumne','getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar'].map(n=>{
    const m=template.match(new RegExp('^\\tpublic function '+n+'\\([^]*?\\n\\t}', 'm'));
    if(!m)throw Error('CUR010 template method missing '+n);
    return m[0];
}).join('\n');
app('Template',header+"require_once __DIR__.'/IntranetPrivateTemplatePath.php';\nfinal class Template\n{\n"+templateMethods+'\n}\n');
for(const p of ['templates/inscripcions/pagaments/missatgeTextManeresPagar.php','templates/secretaria/previ-inici-cursos/anular-curs.php'])
    files[p]=read(p);
const manifest={version:1,files:{}};
for(const name of Object.keys(files).sort()) manifest.files[name]=crypto.createHash('sha256').update(files[name]).digest('hex');
files['release-manifest.json']=JSON.stringify(manifest,null,2)+'\n';
const check=process.argv.includes('--check');
for(const [p,c] of Object.entries(files)){
    const full=path.join(out,p);
    if(check){if(!fs.existsSync(full)||fs.readFileSync(full,'utf8')!==c) throw Error('CUR010 stale release: '+p);}
    else {fs.mkdirSync(path.dirname(full),{recursive:true});fs.writeFileSync(full,c);}
}
console.log('CUR010 private release '+(check?'verified':'generated')+' ('+Object.keys(files).length+' files)');
