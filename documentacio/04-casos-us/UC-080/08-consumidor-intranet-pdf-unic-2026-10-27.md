# UC-080 · Consumidor d'Intranet: lliurament exclusiu del PDF fiscal

**Data/tall de fonts:** 27/10/2026. `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb`, implementació **només a [PR #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363)**, OPEN/DRAFT, sense merge ni desplegament.

## Problema funcional reproduïble a main

La política aprovada [DEC-UC078-FORMATS-2026-10-16-01](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md) indica **únicament el PDF fiscal amb QR integrat per al destinatari**; no XML AEAT/Facturae ni PNG QR independent. A `main`, però:

- `intranet/ajax/alumnes/sifDocument.php@d25ced18f9fc9e6973d2e0d614b222e5c0608f52` acceptava `application/xml`, `image/png`, `application/octet-stream` i noms de fitxer no PDF, sense revalidar l'ID retornat pel PAY.
- `intranet/js/alumnes-factura.js@daf5fe96eaaafc4fa964873181ef10512a23c21c` mostrava «Descarregar» per qualsevol tipus READY/ARCHIVED amb ID canònic, incloent XML i QR.
- `intranet/SifInternalDocumentClient.php@319f0d4235afb3638ecffacb35dd73e966627150` enviava `Accept` admetent també XML/PNG/BIN.
- La política propietària del SIF amb els guards PDF-only i UUID pertany a **PR #1362 UC-078, encara DRAFT/no main**. El consumidor d'Intranet no pot concedir un tipus contrari només perquè el SIF històric o un error de routing el retorni com a 200.

## Correcció selectiva implementada

| Destí | Blob SHA nou en #1363 | Contracte preservat |
| --- | --- | --- |
| `intranet/ajax/alumnes/sifDocument.php` | `94832b60873c1cbf5a63280b5a09fadf943869d5` | Gate `SIF_UC080_DOCUMENT_ENABLED` OFF per defecte; mateix origen/sessió, POST, JSON i ID estricte; 200 **només** `Content-Type: application/pdf` amb `X-SIF-Document-Type: PDF` i `X-SIF-Document-Id` igual a l'ID demanat. Qualsevol discrepància → **502 sense bytes**; noms retornats amb extensió `.pdf` estricta o fallback `factura-document-ID.pdf`. `no-store`, `nosniff`, límit de 20 MiB i errors 403/404/409/503 preservats. |
| `intranet/js/alumnes-factura.js` | `bf2bf0c56edf8b5c0dd56fd3dae83f3185a74710` | La modal només mostra l'acció per `TIPUS` de cadena `PDF`, estat READY/ARCHIVED i ID decimal canònic. XML, QR, BIN, `CREATED` i tipus malformats mostren «No disponible». El servidor continua fent la comprovació autoritativa. |
| `intranet/SifInternalDocumentClient.php` | `1265da735442185f891752d4d5032cfa95ced904` | Canvi exclusiu del header de negociació a `Accept: application/pdf`; conserva signatura HMAC, actor, rols, límits, SSL i absència de redireccions. |

**Sense alterar la política de SIF de la PR #1362** ni els components de custòdia, emissió, PDF/QR, tokens, pagaments o AEAT. Sense tocar `original/` ni `codi-drive/`. La PR [#936](https://github.com/orgmeriemprismacat-del/verifactu/pull/936) és un front UC-001 que també inclou `intranet/SifInternalDocumentClient.php`, però el seu blob declarat `319f0d4235afb3638ecffacb35dd73e966627150` és **el mateix que el main revisat**: en reconciliar #936 s'ha de conservar el delta de `Accept` d'UC-080, sense donar-lo per integrat ara.

## Proves noves realment executades

**PHP 8.4.24, HTTP de loopback `127.0.0.1`**, amb font exacta de l'endpoint i test comprovada per Git blob:
- `intranet/tests/run-uc080-pdf-proxy-http-no-db.php@1600eeb56b0ff49215d8c5369ec83bf01c9c2766`: **38/38 PASS, 0 FAIL**, executable contra `sifDocument.php@94832b60873c1cbf5a63280b5a09fadf943869d5`. Les dependències de sessió/origen i client PAY es substitueixen per dobles explícits; s'exercita **l'endpoint real** amb servidor PHP local. Positius PDF 200/nom segur/no-store i negatius XML/QR/BIN, MIME/tipus inconsistent, ID diferent, headers absents, input incorrecte, 404/503 i bytes buits.
- **Gate OFF preservat:** GET i POST amb `SIF_UC080_DOCUMENT_ENABLED=0` sobre el PHP real → **503 i JSON sense requerir sessió, SIF o DB** en ambdós casos.
- `intranet/tests/uc080-pdf-download-ui.test.cjs@8d93a86a10b075cdc044c02f0c611f043a1f855e`: **22/22 PASS en Node 22** amb un extracte manualment reproduït del bloc de renderització revisat i una comprovació `Accept` amb stub. **No** és una execució del JS complet ni del client PHP sencer; la prova exacta del repositori està versionada al runner per executar al checkout real (GitHub Actions bloquejat).
- `php -l` de l'endpoint i runner: **PASS**; el blob local del PHP i del runner coincideix amb el Git SHA exacte.

Aquestes 38+2+22 comprovacions locals del consumidor són **addicionals** a les 291 PASS prèvies sobre el SIF, i no acrediten un sol E2E WEB/Intranet→PAY→MySQL. [Evidència JSON](../../05-proves-i-evidencies/UC-080/2026-10-27-intranet-pdf-only.json).

## Implementació vs verificació i dependències

**IMPLEMENTAT EN BRANCA:** subflux de descàrrega per actor intern: UI, proxy, signatura HMAC/client, servei SIF/ACL, fitxer immutable, auditoria de document i auditoria d'intents sense factura (DEC-UC080 aprovada). **NO INTEGRAT A MAIN.**

**DEPENDÈNCIA D'INTEGRACIÓ:** UC-078 #1362 amb el guard PDF-only/UUID a la política SIF. Sense integrar-la, la mateixa API signada de PAY encara pot concedir formats històrics a un client diferent d'Intranet; el **proxy aquí queda protegit** però la UC completa encara no és un release segur.

**FORA DEL PERÍMETRE INTERIOR I PENDENT:** canals externs d'alumne i empresa amb representació acreditada, grants/tokens temporals, caducitat i revocació. Les fonts històriques distingeixen alumne titular, participant de factura d'empresa, receptor fiscal i representant; no autoritzen desar o validar un nou token només per conèixer email, IDPAG o UUID. Requereix adaptar els canals propietaris UC-102/126 o equivalents amb proves, sense habilitar una ruta nova sense identitat verificable.

**NO EXECUTAT:** prova conjunta amb MySQL 8 real, HMAC interservei amb dos hosts, PDF final/QR òptic, navegadors de producció, configuració/flags de DEV/TEST. **NO-GO de merge/desplegament** sense autorització i sense validació de dependències. Crash físic #696 continua expressament ajornat. Cap FTP, migració, secrets, SMTP, AEAT ni dades reals.
