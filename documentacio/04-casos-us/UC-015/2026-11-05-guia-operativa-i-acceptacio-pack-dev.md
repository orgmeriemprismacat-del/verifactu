# UC-015 · Guia guiada i acceptació de compra PACK a DEV
**Data de revisió estàtica:** 2026-11-05. **Commit de referència:** 90f8f4ecb5b61dd425a83ca3ec3144ca64864fb1 (main observat).
**Estat:** GUIA PREPARADA I CONTRASTADA AMB EL CODI; **CAP PROVA E2E EXECUTADA**. No és un PASS, una captura real, una autorització per activar flags o una certificació de producció.

## 1. Què acredita i què no
**BC-01:** compra íntegra d'un PACK comercial actiu que genera almenys dues inscripcions del **mateix alumne**, amb **un únic destinatari fiscal**, sense factura prèvia i amb Redsys **TEST**. Ha d'acreditar l'alta, el resum i la confirmació fiscal, la intenció SIF, el callback signat, el worker, el cobrament, les assignacions, l'eventual F1, la projecció econòmica, la notificació i el PDF/QR si s'ha emès.

**Fora d'abast del PASS de BC-01:** fraccionaments, imports parcials, múltiples destinataris fiscals, factures preemeses, GRUP, REGAL, devolucions, AEAT acceptada i producció. Cada variant necessita una prova independent. El formulari inicial de PACK al web **no ofereix fraccionament** (InscripcioPack.php i enviarInscripcioPack.php). El cobrament per destinatari és una variant condicionada per SIF_UC088_RECIPIENT_PAYMENTS_ENABLED, no equivalent al flux íntegre clàssic.

## 2. Preparació (informàtica; NO la fa secretaria)
1. Escriure el codi de prova **PACK-AAAAMMDD-NN**, entorn, URL exacta del PACK, data/hora CET/CEST, responsable, navegador i referència a commit **realment desplegat** a WEB/PAY/SIF. Si no es pot identificar la versió desplegada, resultat **BLOQUEJAT**.
2. Confirmar autorització d'ús i dades de prova no reals; targeta exclusiva de Redsys TEST, mai targeta bancària real. Confirmar que WEB-DEV, PAY-DEV, SIF-DEV i Redsys TEST pertanyen al mateix circuit, que el callback/worker i la configuració SMTP de prova estan habilitats per personal autoritzat. No copiar ni revelar credencials.
3. Llegir els flags **sense modificar-los**: SIF_ENV, SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED, SIF_REDSYS_PACK_RETURN_READ_ENABLED, SIF_UC088_RECIPIENT_PAYMENTS_ENABLED i SIF_REDSYS_CALLBACK_URL (anotar només estat, no secrets). Si el flag de receptor separat està ON, no seguir aquesta variant BC-01 sense adaptar-ne la matriu.
4. Verificar esquema WEB-DEV amb el SQL de només lectura **web/database/diagnostics/2026_10_26_uc015_pack_payment_default_readonly.sql**. Exigeix PAGAMENT decimal(10,2) default 0, i A_PAGAR no nul. No executar TestDatabase::fresh(), TRUNCATE, DDL ni proves destructives en BD allotjada.
5. Anotar PACK, nombre de cursos/edicions esperat i import exacte en euros; registrar que no existeixen inscripcions o rebuts de prova previs per a aquesta operació. Preparar bústia de test i la carpeta d'evidències.

## 3. Instruccions de secretaria (sense coneixements informàtics)
Obre la URL d'inscripció del PACK acordat: **https://web-dev.prisma.cat/inscripcions/packs/SLUG-DEL-PACK** (substituir pel slug real; no inventar-lo). Fes captures amb **Windows + Maj + S** i desa-les PNG amb el codi i E01..E14. A cada pas apunta PASS / KO / BLOQUEJAT i hora. Les dades d'identitat, DNI, telèfon, correu, tokens d'URL i targetes s'han d'ocultar a la còpia compartida; conserva un original d'evidència sota custòdia autoritzada si és necessari.

| ID | Què fer | Què ha de passar | Captura |
|---|---|---|---|
| E01 | Obrir la fitxa del PACK i la seva inscripció. | PACK ofertat, títol i URL correctes. | E01_pack_i_url.png |
| E02 | Revisar **tots els cursos/edicions que integren el PACK**. No triar cursos a l'atzar. | Composició esperada (almenys dues inscripcions), sense cursos de més o de menys. | E02_composicio_edicio.png |
| E03 | Emplenar una única fitxa d'alumne de prova: nom, cognoms, document/tipus i país emissor, contacte, adreça, CP, població i altres camps obligatoris. | Cap error de validació; les inscripcions són per al mateix alumne. | E03_formulari_alumne_anon.png |
| E04 | Revisar el preu/descomptes i prémer **Enviar dades** una sola vegada. | Preu total exacte; alta en procés sense segona petició accidental. | E04_import_i_enviament.png |
| E05 | Revisar la confirmació de la inscripció del PACK i l'enllaç cap al pagament (si s'ofereix). | Alta registrada, sense afirmar encara que estigui pagada. | E05_confirmacio_alta.png |
| E06 | Obrir el pagament del PACK a PAY-DEV i revisar imports. | Total i pendent coherents amb E04; no s'ofereix fraccionament inicial de l'ecommerce. | E06_resum_pagament.png |
| E07 | A la pàgina **Confirma la facturació del pack**, diferenciar **Pagador declarat** de **Destinatari fiscal**, completar dades i prémer **Confirmar dades de facturació**. | Mostra el nombre d'inscripcions i l'import; camps fiscals coherents; cap cobrament encara. | E07_formulari_fiscal_anon.png |
| E08 | Revisar **Dades fiscals confirmades** i prémer **Continuar a efectuar el pagament**. | Receptor correcte, sense canvi no autoritzat, una sola operació. | E08_resum_fiscal_confirmat.png |
| E09 | A la pantalla **Pagament amb targeta**, comprovar **Import d'aquest rebut** i prémer **Confirmo el pagament** una sola vegada. | Import exacte. No introduir targeta si la passarel·la no és Redsys TEST. | E09_previ_redsys.png |
| E10 | Fer l'operació amb el mitjà de prova autoritzat. | Resultat propi del banc TEST, sense càrrec real. | E10_redsys_test_resultat.png |
| E11 | Tornar a PAY-DEV. A **Consulta del cobrament PACK** prémer **Tornar a comprovar l'estat** si cal. | Mostrar **Cobrament del rebut PACK confirmat** només si el SIF l'acredita; PENDING/PROCESSING/REVIEW no són PASS. | E11_estat_rebut_pack.png |
| E12 | Consultar la bústia de prova. Distingir comunicació d'alta, comunicacions internes i avisos de cobrament, segons la configuració de prova. | Notificacions esperades traçables, sense enviaments indeguts ni duplicació de cada esdeveniment. | E12_correus_test_anon.png |
| E13 | Amb secretaria/informàtica, visualitzar les inscripcions i la factura/QR si correspon. | Inscripcions exactes; el PDF fiscal no és el mateix que un rebut bancari, i tenir QR no acredita l'AEAT. | E13_inscripcions_i_document.png |
| E14 | Emplenar l'acta, relació de captures i incidències. | Tot atribuïble a una única prova, amb hores i persona responsable. | 00_acta.md / 00_acta.docx |

### Instrucció de seguretat per a secretaria
Si la pantalla diu **Pagament pendent de confirmació**, **Cobrament en procés**, **Pagament en revisió**, **No podem comprovar el cobrament** o es perd la sessió, **NO iniciar un segon cobrament ni una nova alta**. Guardar captura, apuntar l'hora i derivar la consulta a informàtica/secretaria.

## 4. Comprovacions tècniques (només informàtica)
Cada T ha de tenir una referència verificable (consulta SELECT de només lectura, registre sanejat, prova SIF, hash/versió o captura), resultat i responsable:

| ID | Control obligatori |
|---|---|
| T01 | SHA/hash/manifest dels fitxers realment desplegats a WEB-DEV, PAY-DEV i SIF-DEV, configuració i flags efectius; diferenciats de main. |
| T02 | Esquema WEB allotjat: inscripcions.PAGAMENT DECIMAL(10,2) default 0.00, A_PAGAR no nul; CHECK de BD i índexs SIF rellevants, només lectura. |
| T03 | Exactament N files actives inscripcions amb TIPUS_INSC=P, un IDPAG, composició del PACK correcta, preu i descompte per línia exactes; zero cobraments previs. |
| T04 | Marcadors RID (UUID) / RH1 (SHA-256) coherents en totes les files PACK; no publicar els tokens en els adjunts. |
| T05 | Confirmació fiscal i pagador declarat diferenciats, POST/CSRF/nonce verificats, import validat server-side i un únic DS_ORDER/intenció PACK. |
| T06 | Redsys TEST: resposta/callback signat, identificador correlacionable, worker, estats de la cua i una sola transició econòmica confirmada. La URLOK de navegador no és prova de cobrament. |
| T07 | Un sol CHARGE/UUID_PAYMENT per rebut; N assignacions coherents, sense restes no justificades; una sola F1 **quan correspongui** i sense factura nova si ja existeix una aplicable. |
| T08 | Projecció UC-047 cap a WEB sense dobles efectes ni falsa marca de pagament; saldo i estat reconciliats. |
| T09 | Outbox/notificacions de prova, correu d'alta i correu de cobrament segons esdeveniment, sense repeticions per retry. Document PDF/QR legible i receptor/llistat/import correctes, si generat. |
| T10 | Repetició controlada d'alta/idempotència i de retorn de consulta **sense nova operació bancària**; no duplicació d'IDPAG, N inscripcions, CHARGE, F1 ni notificació. |
| T11 | No fer proves invasives de callback duplicat, concurrència MySQL, COMMIT/ACK perdut o fallada postcommit sobre dades compartides: fer-ho en fixture/entorn de prova aprovat, amb evidència pròpia abans del GO. |

**Criteri:** un PASS únic BC-01 necessita E01–E14 + T01–T09 coherents; T10/T11 i altres variants consten en annex de regressió amb estat i abast. No considerar PASS si manca la prova callback/worker→SIF→factura. **BLOQUEJAT** si falta accés, flags, banc TEST, versió desplegada o evidència essencial. **KO** si hi ha desajust d'import, receptor, inscripcions, pagament o duplicació.

## 5. Fonts de codi verificades a main (lectura estàtica, no runtime)
- web/public/.htaccess (ruta /inscripcions/packs/...; pagaments traslladats a PAY, i bloqueig de handlers PAY-only a WEB).
- web/public/pagina_inscripcio_pack.php; web/app/InscripcioPack.php; web/public/ajax/enviarInscripcioPack.php (formulari, composició del PACK i alta idempotent).
- web/app/PagamentGrupAutomatic.php (pagament PACK, ruta /confirmarFacturacioPack/).
- web/public/pagina_confirmar_facturacio_pack.php (pagador fiscal diferenciat, dues pantalles i botons reals).
- web/public/pagina_efectuar_pagament_grup_automatic.php (intent SIF, DS_ORDER, Redsys TEST i retorn PACK).
- web/public/respostaPagamentPack.php; web/public/js1619773569/pay-pack-return.js; web/public/ajax/consultar_estat_pagament_pack.php (consulta del rebut, estat independent de PDF).
- web/app/inc/PackPaymentGate.php; web/app/inc/PayPackReturnContext.php; sif/src/Service/RedsysPackPaymentIntentService.php.
- [Tancament desenvolupament UC-015 26/10](2026-10-26-tancament-desenvolupament-i-acceptacio-dev.md); [issue d'acceptació #1300](https://github.com/orgmeriemprismacat-del/verifactu/issues/1300).

## 6. Limitacions de la revisió 05/11/2026
S'ha verificat la **font del repositori**, però els dominis WEB-DEV i PAY-DEV no han estat accessibles al navegador de revisió. No s'han fet captures de pantalles desplegades, ni proves MySQL allotjades, TPV TEST, callbacks, worker, correus reals o PDF fiscal. Les captures del manual lliurat separadament són **orientatives** si no provenen d'una execució E2E real. No afirmar que el commit de main és el desplegat. Registrar qualsevol diferència visible abans de signar.

**Plantilla d'acta:** [2026-11-05-acta-evidencies-pack-plantilla.md](../../05-proves-i-evidencies/UC-015/2026-11-05-acta-evidencies-pack-plantilla.md).

## 7. Annex fiscal del SIF — obligatori per acreditar la part VeriFactu
Aquesta guia E01–E14 i T01–T11 **no** prova per si sola el compliment del SIF. La matriu [F01–F14 de registre fiscal, huella/hash, encadenament, AEAT, factura PDF/QR i declaració responsable](../../05-proves-i-evidencies/UC-015/2026-11-05-matriu-evidencies-fiscals-sif-pack.md) recull les evidències complementàries, els seus estats i els criteris per no confondre prova funcional i acreditació normativa.
