# UC-013 — paquet PAY i recuperació d’emissió d’entitat

> **Actualització posterior:** [les 27 fallades pendents es reconcilien a la bateria completa](2026-10-26-reconciliacio-bateria-completa.md), 292 PASS / 0 FAIL en 51 fitxers. Es conserva a continuació el diagnòstic d’aquest tall anterior.

26/10/2026. Continuació tècnica de l’encàrrec vigent. DOCUMENTAT i IMPLEMENTAT en branca; PROVAT localment amb les evidències d’aquest dossier. No desplegat. Mateixes DEC-FRAC-2026-10-11-04/05, DEC-SIF-2026-10-12 i tarifa contractual vigent. No s’introdueix cap regla fiscal o comercial nova; PENDENT VALIDACIÓ FISCAL dels supòsits reals.

## Bloqueig de paquet corregit

El codi font dels increments anteriors existia al checkout però nou dependències executables no eren a `sif/config/pay-domain-deployment.json`. Un paquet generat amb aquest manifest podia perdre la preparació, l’aprovació i l’execució fiscal del canvi de curs o la projecció del cobrament d’alumne. L’inspector genèric comprova els fitxers declarats, però aquesta comprovació, per si sola, no detecta un servei absent de la declaració.

Ara el manifest inclou, sense duplicats, els fitxers canònics revisats:

- `src/Repository/UsocCourseChangePricingReader.php`.
- `src/Service/UsocCourseChangeCapabilities.php` i `UsocCourseChangeCommandService.php`.
- `src/Service/UsocCourseChangeExecutionScopeGuard.php` i `UsocCourseChangeFiscalApprovalService.php`.
- `src/Service/UsocCourseChangeFiscalService.php` i `UsocCourseChangeFundTransferService.php`.
- `src/Service/UsocCourseChangeServiceFactory.php` i `UsocStudentLegacyPaymentSyncService.php`.

La procedència, l’abast i les proves de cada servei es conserven als dossiers de preparació, desbloqueig, acadèmic/Moodle, checkout i tram fiscal de la intranet. Són desenvolupaments canònics d’aquest encàrrec; no es modifica ni es copia en bloc `original/` o `codi-drive/`. Aquest canvi de manifest no aplica migracions ni crea un desplegament.

`run-uc013-release-package-no-db.php` construeix un arbre temporal només amb els PHP `src/` declarats al manifest. En un procés nou carrega les classes USOC amb l’autoload del paquet i construeix la factoria fiscal en els dos modes, amb un PDO sentinella que prohibeix consultes. Cada una de les nou omissions es reprodueix retirant el fitxer del paquet: la comprovació ha de fallar. Així, la presència accidental d’un fitxer al checkout no pot ocultar l’omissió del paquet.

## Emissió i recuperació provades amb el contracte vigent

S’han actualitzat `RedsysUsocInvoiceServiceTest` i `UsocEntityInvoiceServiceTest`: els recorreguts que necessiten una font WEB utilitzen la fixture MySQL real amb classificació ENTITY_FINANCING i quota contractual aprovada. S’elimina la dependència d’un PDO incomplet que no podia respondre les consultes noves. Els imports sintètics passen de l’antic 75/25 al contracte vigent 10 EUR alumne / 90 EUR entitat sobre 100 EUR nets; no són una nova aprovació de tarifa. Es mantenen els sentinelles dels rebuigs que han de succeir abans de llegir WEB.

Les proves conserven el rebuig d’intenció bancària amb import o divisa incompatibles, de quota alterada i de receptor fiscal diferent, més el replay que preserva ENTITY_PARTIAL, FINANCING_RECONCILED i REVIEW_REQUIRED.

Nova prova de fallada real amb MySQL: un trigger sintètic interromp l’actualització d’`usoc_financing_case` després del commit de la factura d’entitat. Es comprova que hi ha una sola factura d’entitat i encara no és vinculada al cas; un reintent amb NIF diferent és rebutjat; el reintent original reutilitza exactament la factura i completa l’expedient, sense cap cobrament inventat. No s’ha canviat ni relaxat el servei productiu per fer passar aquestes proves.

El workflow `uc013-intranet-offline.yml` executa les dues bateries d’emissió, la comprovació nova del paquet mitjançant el glob no-db i les proves prèvies del callback/worker/notificació.

## Diagnòstic ampliat i evidències separades

[Diagnòstic inicial de les 51 classes de prova USOC](../../05-proves-i-evidencies/uc013-2026-10-26/diagnostic-usoc-ampliat-abans.json): **253 PASS / 34 FAIL**, amb ordres i errors conservats per fitxer. No s’oculta ni es substitueix per una selecció verda. Aquest increment resol les set fallades de les dues bateries d’emissió i afegeix la prova de recuperació.

Les altres 27 fallades inicials no s’han resolt en aquest increment: contractes estàtics de secretaria/cutover/canvi/baixa que encara esperen fonts antigues o codi a `codi-drive/`, una fixture de handoff sense l’expedient que ara serialitza el checkpoint i una fixture de caducitat UC-112 amb dependències sense inicialitzar. Aquests diagnòstics no autoritzen afeblir els controls actuals de classificació, tarifa, actor, concurrència o caducitat. Tampoc demostren per si sols que no hi hagi cap defecte productiu; cal reconciliar les proves amb el recorregut canònic.

[Verificació acotada final](../../05-proves-i-evidencies/uc013-2026-10-26/resultats-paquet-recuperacio-emissio.json): 5 proves d’emissió d’alumne, 11 d’entitat i 17 del flux checkout/callback/worker/notificació, comprovació del paquet aïllat, inspector de fitxers/sintaxi, propietat de consumidors i controls de sintaxi/YAML. L’informe inclou les ordres, resultats, baseline i hashes abans/després; el conjunt de fonts s’ha de mantenir estable durant l’execució.

Sense connexions a bases reals, hosting, TPV, campus, SMTP o AEAT. No s’han activat flags, fet merge ni desplegat. El paquet PAY comprovat és una peça de codi; no certifica la intranet completa, la configuració efectiva ni el tancament global de la UC-013.
