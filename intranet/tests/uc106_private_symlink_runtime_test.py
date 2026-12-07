from pathlib import Path
import os, subprocess, tempfile, shutil

source=Path(__file__).resolve().parents[2]
checks=0
def check(ok,label):
    global checks
    if not ok: raise AssertionError(label)
    checks+=1

with tempfile.TemporaryDirectory(prefix='uc106-private-link-test-') as td:
    root=Path(td)
    student=root/'campus'/'intranet-alumne'
    secretary=root/'secretary'/'intranet'
    private=root/'web-private'
    for p in [student/'inc',student/'ajax'/'cursos',secretary/'inc',private/'inc']:
        p.mkdir(parents=True, exist_ok=True)
    routes={
      'student-page':(student, source/'intranet-alumne/pagaments-cursos.php', student/'pagaments-cursos.php'),
      'student-token':(student, source/'intranet-alumne/ajax/cursos/obtenirUrlPagament.php', student/'ajax/cursos/obtenirUrlPagament.php'),
      'student-context':(student, source/'intranet-alumne/ajax/cursos/contextPagament.php', student/'ajax/cursos/contextPagament.php'),
      'secretary':(secretary, source/'intranet/enllac-pagament-curs.php', secretary/'enllac-pagament-curs.php')
    }
    for name,(public,from_file,to_file) in routes.items():
        shutil.copyfile(from_file,to_file)
    (student/'inc/CampusPaymentSession.php').write_text('<?php final class CampusPaymentSession {public static function open(): string{return "test";} public static function principal(): array{return [];}}')
    (secretary/'LegacyInvoiceReadContext.php').write_text('<?php final class LegacyInvoiceReadContext {public static function open(string $p): array{return [];}}')
    (private/'CourseCheckoutToken.php').write_text('<?php')
    (private/'inc/ExistingCoursePaymentAccess.php').write_text('<?php final class ExistingCoursePaymentAccess {}')
    (private/'inc/Uc106VerifiedCampusAccess.php').write_text('<?php final class Uc106VerifiedCampusAccess {}')
    (private/'inc/WebDatabaseConfig.php').write_text('<?php')
    link=private/'inc/PrismaPayUrls.php'
    runner=root/'runner.php'
    runner.write_text('''<?php
$_SERVER=['REQUEST_METHOD'=>getenv('UC106_METHOD'),'HTTP_SEC_FETCH_SITE'=>'same-origin'];
$_GET=['idInsc'=>'101','idPag'=>'201'];
register_shutdown_function(static function () {echo "\\nUC106_STATUS:" . (http_response_code() ?: 200) . "\\n";});
require getenv('UC106_SCRIPT');
''')
    sentinel=root/'public-trap-executed'
    for name,(public,from_file,to_file) in routes.items():
        trap=public/'inc/public-php-trap.php'
        trap.write_text('<?php file_put_contents(getenv("UC106_SENTINEL"), "EXECUTED");')
        if link.is_symlink() or link.exists():link.unlink()
        link.symlink_to(trap)
        check(link.resolve()==trap.resolve(),name+' fixture really symlinks to public PHP')
        for method,code in [('GET',503),('POST',405)]:
            if sentinel.exists():sentinel.unlink()
            env=dict(os.environ, UC106_METHOD=method, UC106_SCRIPT=str(to_file),
                UC106_SENTINEL=str(sentinel), PRISMA_COURSE_ACCESS_CODE_ROOT=str(private))
            run=subprocess.run(['php','-n',str(runner)],env=env,text=True,capture_output=True,timeout=8)
            check(run.returncode==0, name+' '+method+' subprocess success: '+run.stderr)
            check(run.stderr=='', name+' '+method+' no PHP stderr')
            check('UC106_STATUS:'+str(code) in run.stdout,name+' '+method+' code '+str(code)+' output='+run.stdout[-160:])
            check(not sentinel.exists(),name+' '+method+' public helper did not execute')
        link.unlink()
        trap.unlink()

print(f'UC106 actual 4 PHP routes: {checks} PASS / 0 FAIL (isolated public-file symlink, no DB)')
