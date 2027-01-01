# UC071 — Relectura de la custòdia fiscal d'un canvi anterior completat
Data: 01/01/2027. Candidat PR #3033, base de treball ac8cd90f.

## Defecte corregit
La via de custòdia del graf fiscal i la projecció reutilitzaven la verificació de l'F1 de destinació cobrable. Si una operació posterior havia rectificat íntegrament aquella F1, la relectura del segell immutable del canvi anterior fallava pel canvi legítim d'estat. No es pot convertir aquest fet en una autorització per tornar a cobrar, ni reconstruir evidència nova.

## Contracte del lector
- Només el lector de fills de la projecció/custòdia pot demanar la via històrica. L'event UC071 ha de ser COMPLETED amb tancament acadèmic, relació origen/destí i documents del segell exactes. Es mantenen la verificació de tots els fills i de les vores CONSUMES, les signatures, els ACKs de projecció i els controls del lector compartit.
- La F1 rectificada només es reconstitueix en memòria amb l'estat que tenia en el segell anterior. Es requereix la rectificativa íntegra emitida, única, DIFERENCIES i posterior a l'ALTA anterior, mateix titular fiscal, auditories UC074/005 i operació terminal correlacionada; es comprova el fingerprint fiscal immutable amb el lector existent. L'ALTA, els imports, NIF, ids i les línies del segell no canvien.
- Es comprova el digest complet anterior i, en multiàmbit V1–V5, totes les reclamacions de documents; els rectificadors originals han de continuar terminals. No s'elimina cap comprovació de reserva, fonts o línia de despesa.
- PAY i NEW mantenen la verificació estricta de destinació ISSUED sense rectificativa. No s'altera cap estat fiscal, pagament, IDPAG, titularitat econòmica, reserva FAC044, assentament o registre de factura.
- Cap canvi al disseny V9, Template.php, ni a consentiments o flags.

## Verificació aïllada
PHP 8.5 WASM: 37/38 suites sense BD; el test de publicació amb permisos POSIX/umask continua NV en aquest runtime. Nova prova executada també amb dobles PDO estrictes i repositori/empremta fiscal reals: relacions, auditories, cronologia, fingerprints alterats i rebuig de context no DEV. 22/22 Node (inclosa prova de connexió del lector històric separat de PAY); lint dels quatre PHP modificats OK. No s'han executat codi fiscal, migracions, Moodle, PAY, enviaments ni operacions sobre DEV real.

## Límits i accions pendents
La correcció habilita la lectura històrica del segell natiu sota les condicions anteriors; no acredita tots els grafs complexos, ni implementa l'emissió i cobrament parcial natius amb diverses F1 i despeses pendents. Els casos sense prova documental immutable, reserves/grafs no conciliables i signatures/propietaris no qualificats continuen en REVIEW. Cal validar el circuit complet end-to-end en MySQL DEV, PAY, Moodle, FAC044/V5 i PHP natiu amb permisos POSIX. No GO de finalització o producció.
