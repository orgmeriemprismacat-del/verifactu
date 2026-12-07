# Descripció preparada de PR draft (encara no creada)

## Finalitat i abast

Reconstrueix els cinc mètodes històrics de facturació, baixa i canvi de curs de la Intranet contra original/, codi-drive/ i intranet/. Inclou matriu de quinze implementacions amb SHA exactes, graf de dependències, SQL i efectes, defectes, pla de transferència i contracte de pantalla consulta → fets → proposta UC-074 → confirmació autoritzada → execució separada.

El codi nou és exclusivament una eina CLI de lectura de fonts i el seu test. No es modifica el monòlit, cap servei SIF, cap AJAX/pantalla operativa ni el classificador UC-074. Els writers de factura continuen 410. El canal segueix NO-GO: falten recursos/callers i reconciliació amb els fronts propietaris.

## Decisions del projecte

- [x] AGENTS.md, registre canònic i protocol llegits.
- [x] Decisions 02/06 i 18/06/2026, política fiscal del 10/10 i ratificació de la responsable el 24/10 documentades.
- [x] DEC-UC074-APROVACIO-ROLS-2026-10-24-01 llegida a #1296: no és integrada a la baseline main. Secretaria/Gestió/Facturació requereixen mapping de rols reals i permisos backend.
- [x] No es modifica cap regla fiscal ni es crea un segon ID/classificador. Tractaments materials pendents d'assessorament: PENDENT VALIDACIÓ FISCAL.
- [x] Dossier propi: documentacio/04-casos-us/INTRANET-FACTURACIO-NEGOCI-20261024/README.md.

## Verificació i estat real

DOCUMENTAT: reconstrucció, matriu SHA, SQL, pantalles i dependències.
IMPLEMENTAT: extractor offline, inventari i proves; cap adaptació productiva competidora.
PROVAT: PHP 8.4.27; extractor 22 PASS; classes retirades 80 PASS i endpoints 6 PASS; baixa pure 18 PASS; canvi pure 20 PASS; wiring estàtic 6+10 PASS; lint nou 3 PASS; enllaços i hashes verificats.
VERIFICAT: fonts completes de main 175bb506144a2b13223f310a83e5a79e8eb4536f, refs #1296/#1313/#880/#905/#908 i diffs. API GitHub 403 impedeix enumeració global OPEN; una ref de PR no prova el seu estat.
DESPLEGAT: NO. MySQL, navegador, HTTP signat, concurrència, Moodle, SMTP, Redsys i AEAT: NO EXECUTAT/AJORNAT; cap migració ni flag operatiu.

## Dependències i riscos

Respecta #1296 política/documentació UC-074, #1313 NO_FISCAL_EFFECT (adaptador real actual fail-closed), #880 UC-005/087 i #905/#908 baixa. Sense editar els seus fitxers. Consulta/retirada UC-001/007 conserva propietat. Prerequisit estàtic FAIL: callers AJAX i JS de baixa/canvi absents de la carpeta canònica; discrepància de columnes dels adaptadors pendent de contrast d'entorn. No copiar el monòlit ni restaurar escriptures a factures/PAGAMENT.

NO-GO d'activació/desplegament. Només auditoria i eina de revisió; no merge, FTP, SQL o flags sense autorització expressa.
