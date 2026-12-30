const {chromium}=require('playwright'),fs=require('fs'),assert=require('node:assert/strict');
// Pipe synthetic HTML from PHP or run the fixture directly with the local CLI.
const html=process.argv.includes('--stdin') ? fs.readFileSync(0,'utf8') :
    require('node:child_process').execFileSync('php',['-r',`
        require 'cur013-pending-notices-no-db.php';
        $base=sys_get_temp_dir().'/cur013-ui-'.bin2hex(random_bytes(8));
        mkdir($base,0700);
        mkdir($base.'/app',0700);
        mkdir($base.'/private',0700);
        copy('../app/PendingCourseDelivery.php',$base.'/app/PendingCourseDelivery.php');
        file_put_contents($base.'/app/IntranetPendingCourseMailComposer.php','<?php // Class already loaded by reader fixture.');
        require $base.'/app/PendingCourseDelivery.php';
        register_shutdown_function(static function() use ($base) {
            foreach (['PendingCourseDelivery.php','IntranetPendingCourseMailComposer.php'] as $name) unlink($base.'/app/'.$name);
            rmdir($base.'/app'); rmdir($base.'/private'); rmdir($base);
        });
        echo PendingCourseNotices::render($groups,'qa','fixture');
    `],{cwd:__dirname,encoding:'utf8'});
(async()=>{
const browser=await chromium.launch({executablePath:process.env.CHROMIUM || undefined});
try{
for(const width of [375,1280]){
const page=await browser.newPage({viewport:{width,height:850}});
page.setDefaultTimeout(2500);
const errors=[];
page.on('pageerror',e=>errors.push(String(e)));
const posts=[];
await page.route('https://test.invalid/**',async route=>{
 const req=route.request();
 if(req.method()==='GET') return route.fulfill({contentType:'text/html; charset=utf-8',body:'<!doctype html><meta name="avis-csrf" content="fixture">'+html});
 assert.equal(req.headers()['x-csrf-token'],'fixture');
 posts.push(req.postDataJSON());
 if(posts.length===3)return route.fulfill({status:503,body:'Unavailable'});
 await route.fulfill({json:{status:'sent'}})
});
await page.goto('https://test.invalid/tots/');
await page.addStyleTag({path:__dirname+'/../public/css/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.css'});
await page.addScriptTag({path:__dirname+'/../public/js/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.js'});
let first=page.locator('details').first(), review=first.locator('[data-review]');
assert.equal(await page.locator('details').count(),3);
for(const kind of ['tutors','students']){
 await first.locator('[data-only='+kind+']').click();
 assert.equal(await first.locator('input:checked').count(),1);
 assert.equal(await first.locator('input:checked').getAttribute('data-kind'),kind);
}
await first.locator('[data-none]').click();assert(await review.isDisabled());
await first.locator('[data-all]').click();await review.click();assert(!(await page.locator('dialog').isVisible()));
await page.locator('[type=date]').fill('2027-01-18');await page.locator('select').selectOption({label:'10:00'});
await review.click();let dialog=page.locator('dialog');
assert.equal(await dialog.locator('li').count(),2);let t=await dialog.innerText();
assert(t.includes('Confirmació d’interès')&&t.includes('Avís al tutor/a')&&t.includes('resguard')&&t.includes('Tutor/a')&&t.includes('Anna')&&!t.includes('Maria')&&!t.includes('Pol')&&t.includes('18/01/2027'));
assert.equal(posts.length,0);
await dialog.locator('[data-send]').click();
await dialog.getByText(/2 de 2/).waitFor();
assert.equal(posts.length,2);
assert(posts[0].token!==posts[1].token && posts.every(x=>x.token.length===64&&x.channel==='qa'&&!x.email&&!x.dni));
assert.equal(await first.locator('input').count(),0);
console.log('PASS',width,'two distinct signed QA POSTs');
await dialog.locator('form button').click();await page.locator('[type=search]').fill('02 / 2027');
assert.equal(await page.locator('details:visible').count(),1);assert.deepEqual(errors,[]);
const second=page.locator('details:visible');
await second.locator('[data-review]').click();
await dialog.locator('[data-send]').click();
await dialog.getByText(/Lot interromput/).waitFor();
await dialog.locator('form button').click();
await second.getByText('Pendent de comprovació').waitFor();
assert(await second.locator('[data-all]').isDisabled());
assert(await second.locator('[data-review]').isDisabled());
assert.equal(posts.length,3);
await page.close();
console.log('PASS',width,'alumnes i tutors, termini, selecció, cerca, sense xarxa');
}
}finally{await browser.close()}
})()
