# UC-031 — Desenvolupament complet del recorregut de subsanació

**Estat d'integració actualitzat:** [DESENVOLUPAMENT COMPLET integrat a main](06-integracio-main-2026-10-28.md), merge `ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc` de #1392, amb arbre i fonts verificats. **SUPERADA PER aquest tancament** la qualificació d'integració pendent del dictamen històric següent; el contracte tècnic, les proves i els límits d'entorn es conserven.

## Dictamen de la candidata — històric conservat

**DESENVOLUPAMENT COMPLET EN LA CANDIDATA #1392, pendent d'integració i de verificació d'entorn.** Aquest lliurament completa el codi després de l'auditoria inicial; no declara que la PR ja sigui main ni que s'hagi enviat cap registre a AEAT. L'abast és la correcció del registre perquè reflecteixi una factura expedida immutable correcta, incloent-hi rebuig conegut, aprovació, execució, recuperació i continuació serial.

Autorització expressa: «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET». [Decisió, fonts i límits](../../../00-control/01-governanca/DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01.md). No autoritza merge, desplegament, FTP, migracions ni activació de flags.

## Tall i procedència

Base canònica: **main `ebc252d5fbe687741405b14262c1feddb821b272`**, arbre `60d4e64bfb154c302c0308201e93bf0f9b494949`. Auditoria inicial publicada a #1392, commit `00cb2042be913e8a36f488fee5cc5377a535c1e3`. Els seus resultats 3 PASS / 2 FAIL / 1 observació són una fotografia històrica vàlida, conservada sense substituir-ne el log.

Les correccions continuen als fronts propietaris **#1316, #1296, #922 i #924**. La mateixa PR #1392 compon els deltes sobre main i conserva les millores canòniques posteriors als caps antics de les fonts. [Inventari final per fitxer, blobs, ports i SHA de publicació](05-consolidacio-implementacio-2026-10-28.json). Les proves acrediten aquesta composició; no s'atribueixen automàticament a l'arbre antic complet de cada branca font.

| Front continuat | Commit publicat | Blobs rellegits i coincidents |
|---|---|---:|
| #1316 — productor i consumidor | 07939f6150571881b1bd480314bac7dff0e02d6c | 30/30 |
| #1296 — cas fiscal comú | b55604b9812964e39d6291559621818c2f079a07 | 44/44 |
| #922 — certificat, cua i worker | 3c40534ac691b8ae8df6f6f97439bd180529bcb9 | 49/49 |
| #924 — mètriques i preflight | a06978916f28c56adbb6edba018fb6b2276de3cf | 52/52 |

Són commits d'un únic pare als fronts existents. Les 175 verificacions corresponen a publicacions de fitxers, amb dependències compartides repetides explícitament; no són 175 implementacions diferents. L'inventari final cobreix 185 fitxers necessaris: 136 ja consolidats, 47 adaptats i 2 vies substituïdes. Hi ha 36 deltes de codi/configuració/proves respecte de main i zero promocions literals legacy pendents.

La comparació main/codi-drive/original de l'[inventari inicial](03-inventari-consolidacio-2026-10-28.json) segueix essent la base de procedència. Cap runtime necessari ha requerit restaurar una via antiga: s'adapten serveis canònics i s'afegeixen tres classes compartides. No es modifica original ni codi-drive. Cap secret ni configuració privada s'ha incorporat. El manifest PAY afegeix les tres classes sense eliminar cap entrada canònica; no es genera una release ni un paquet FTP.

## Resolució dels defectes reproduïts

| Troballa inicial | Implementació final | Prova de tancament local |
|---|---|---|
| F-01: la font exigia SENT quan UC077 persisteix REJECTED/DEAD_LETTER | FiscalSubsanationAeatState comprova el terminal real, l'últim intent i la història coherent abans de construir la proposta | Workflow real preview → approve → execute amb REJECTED/DEAD_LETTER; mateix contingut de factura |
| F-02: el terminal rebutjat impedia arribar al corrector | Certificat auditat i atòmic, verificat pel lector compartit de capçal; el terminal original es conserva | Claim i SerialWorker reals amb transport sintètic; FIFO intercalat, HOLD i errors de certificat |
| F-03: alta inicial rebutjada seleccionava S/S | Selector servidor amb prova d'existència remota; alta rebutjada absent genera S/X; subsanació rebutjada existent genera S/S | XML/XSD i fluxos reals dels tres modes; història acceptada/rebutjada i rebuigs repetits |
| O-01: corrector X amb original PENDING/0 davant | PENDING/0 no habilita una nova subsanació; el cas comú queda en revisió | Cap nou registre, aprovació o cua a la via específica; REVIEW_REQUIRED durador al cas comú |
| Resposta antiga del consumidor | Un DEAD_LETTER/REJECTED conegut no retrocedeix a QUEUED per una resposta no terminal tardana | Consumidor real, sessió i respostes sintètiques fora d'ordre |
| Fallada de persistència del certificat | Rollback de registre/control/cua/cadena/execució/certificat; l'aprovació prèvia es conserva | Error SQL i PDO silenciós injectats; reintent crea un únic resultat complet |

**SUPERADA PER aquesta implementació en candidata** la qualificació «pendent de codi» de F-01/F-02/F-03/O-01 a #1389. El defecte continua present al main fixat mentre no s'integri la candidata. La validació fiscal dels casos operatius i les proves d'entorn segueixen diferenciades del tancament de desenvolupament.

## Regla tècnica vigent de subsanació

La selecció s'ha contrastat amb [AEAT, validacions i errors v1.2.2, 08/04/2026, §6.1](https://www.agenciatributaria.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Validaciones_Errores_Veri-Factu.pdf), especialment la taula de la pàgina 27, i amb [descripció dels serveis web v1.0.3, §9.1.2–9.1.3](https://sede.agenciatributaria.gob.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Veri-Factu_Descripcion_SWeb.pdf). La restricció local de PENDING/0 evita crear una segona alta correctora mentre l'original encara està pendent; no pretén implementar totes les operatives especials de canvi NO VERI*FACTU → VERI*FACTU.

| Història acreditada del mateix identificador fiscal | Mode recomanat | Subsanacion / RechazoPrevio |
|---|---|---|
| Últim registre ACCEPTED o ACCEPTED_WITH_ERRORS i cua SENT | SUBSANACION | S / N |
| ALTA inicial rebutjada, sense cap alta acceptada prèvia, terminal DEAD_LETTER coherent | SIN_REGISTRO_PREVIO | S / X |
| Corrector anterior rebutjat i tota la història segueix sense alta acceptada | SIN_REGISTRO_PREVIO | S / X |
| Hi ha alta acceptada i l'última SUBSANACIO ha estat rebutjada | SUBSANACION_RECHAZADA | S / S |
| PENDING/0, REVIEW, PROCESSING, error tècnic, duplicitat o prova contradictòria/incompleta | No s'aprova una nova subsanació | Conflicte/revisió |

RECHAZO_PREVIO es manté com a valor històric i àlies només en el supòsit S/S admissible; no és una opció nova de la pantalla. El factory no canvia la seva correspondència de marques: es corregeixen les proves, la selecció i l'admissibilitat. UC075 conserva la seva política separada d'anul·lació.

La prova servidor comprova: registre i cua immutables; identitat fiscal igual en la història; últim intent únic i nombre d'intents coherent; resposta del registre igual a la del ledger; estat terminal; hash de request regenerat des del XML; resposta i HTTP 200 ancorats; evidence_id; entorn AEAT coherent. Un duplicat no acredita el seu estat remot complet amb el parser actual i exigeix revisió. Les proves locals usen evidència sintètica i no certifiquen l'existència del fitxer remot d'evidència.

`subsanation_state.protocol_version=UC031_AEAT_STATE_V2` vincula la nova semàntica a l'entrada aprovada, amb `remote_presence`, modalitats, terminal i hash de la història. FROZEN_INVOICE_V1 continua essent el contracte de la font de factura. Una aprovació antiga encara no executada necessita una proposta nova: no se'n canvien les marques durant l'execució. Un resultat ja persistit continua essent un replay immutable, sense reescriptura fiscal; els nous resultats V2 amb rebuig també exigeixen el certificat original vàlid, sense reconstruir-lo si falta.

## Recorregut comprovat

| Entrada / consumidor | Servei i efecte |
|---|---|
| intranet/factura-tractament.php → ajax/alumnes/sifCasFiscal.php → SIF classify-correction.php | FiscalCorrectionCaseRuntime/Service/Repository/Source/Executor: proposta i confirmació del cas comú REGISTRATION_SUBSANATION; reutilitza el writer canònic |
| ajax/alumnes/uc076-invoice-selection.php → intranet/uc076-registre-subsanacio.php | Selecció autoritativa, context opac de sessió, CSRF i protecció d'operacions incertes |
| ajax/alumnes/uc076-registre-subsanacio.php → SifInternalApiClient → fiscal-record-correction.php | Uc076SubsanationWorkflow de canal i FiscalSubsanationWorkflow SIF: preview_record, approve_record, execute_record, get_record |
| FiscalSubsanationFrozenInvoiceSource + FiscalSubsanationAeatState | Snapshot fiscal immutable, comprovació d'història/lliurament i proposta amb fingerprint |
| FiscalRecordUc074ApprovalService + FiscalRecordService | Aprovació humana, revalidació, idempotència, creació de SUBSANACIO; no writer fiscal alternatiu |
| FiscalQueueSchedulingHead → SerialWorker / FiscalQueueRepository::claimNext | Mateixa interpretació de capçal; comprovació de certificat, FIFO, retry i bloqueigs existents |
| FiscalQueueMetricsRepository → AeatQueueOperationalAlerts / AeatOperationsReadRepository | Històric visible, recompte resolt/no resolt i enllaç verificat a la correcció; només lectures |

Es conserven HMAC, rols vigents, permisos de factures i gates de l'entorn del canal. El context de navegació o el paquet de continuació no són aprovacions. El consumidor diferencia denegacions 401/403, conflictes 409, validació 422 i indisponibilitat 503, amb missatges locals sense filtrar errors interns. Les respostes d'aprovació/execució perdudes es recuperen amb la mateixa identitat; una proposta nova no sobreescriu una operació incerta.

```mermaid
flowchart TD
    A["Registre i història immutable"] --> B{"Terminal i proves coherents?"}
    B -->|No| R["Revisió / 409 o 503"]
    B -->|Sí| C["Proposta amb mode i fingerprint"]
    C --> D["Aprovació humana persistent"]
    D --> E["Execució idempotent"]
    E --> F{"Persistència completa?"}
    F -->|No| G["Rollback; conservar aprovació"]
    G --> E
    F -->|Sí| H["Registre, cua, control, cadena i auditoria"]
    H --> I{"Predecessor rebutjat?"}
    I -->|Sí| J["Certificat atòmic de correcció"]
    I -->|No| K["Cua serial existent"]
    J --> L["Verificar prefix, aprovació i corrector"]
    L --> M{"Certificat íntegre?"}
    M -->|No| R
    M -->|Sí| K
    K --> N["Primer treball real per ID; respectar HOLD i retry"]
```

## Certificat, persistència i recuperació

El certificat és un event `sif_audit_event.ACTION=FISCAL_QUEUE_TERMINAL_RESOLVED`, contracte `UC031_TERMINAL_CORRECTION_V1`, amb resource FISCAL_QUEUE. Es desa dins de la mateixa transacció que el nou registre, el control, la cadena, la cua i FISCAL_SUBSANATION_EXECUTED. Enllaça IDs/ordres/hashes de predecessor i successor, evidència aprovada i UUID dels events d'aprovació i execució. No cal cap taula, columna o migració nova.

El lector verifica unicitat, hashes, payload immutable, XML de control, comanda aprovada, actor/entorn, causalitat i resultat d'execució. Revalida tot el prefix històric fins al predecessor, perquè alterar una acceptació anterior no pugui mantenir una falsa prova d'existència remota. Els canvis legítims posteriors del corrector a SENT/ACCEPTED no invaliden aquell prefix.

Només aquest enllaç íntegre fa que un DEAD_LETTER rebutjat deixi de bloquejar la selecció. Amb A resolt, B pendent i C corrector d'A, es processa B primer. Si B està bloquejat, C espera. Cada nou rebuig del corrector exigeix una nova aprovació i un nou certificat. No es marca l'original com SENT, no se'l reenvia, no es canvia el seu hash/payload, no es tanquen incidències i no s'allibera el HOLD global.

| Fallada / resposta | Comportament verificat |
|---|---|
| Aprovació sense execució | Cap certificat ni successor; el rebuig continua bloquejant |
| Certificat absent, duplicat, alterat o amb dependència incoherent | Cap claim; replay/get V2 rebutjats; sense backfill ni escriptures |
| Error SQL de lectura | No es converteix en READY; PDOException es propaga o l'evidència queda invàlida |
| Error SQL/INSERT silenciós durant certificat | Rollback íntegre del lot d'execució; posterior reintent segur |
| ACK perdut després del commit | Recuperació del mateix registre, ordre, hash, cua i certificat; sense duplicacions |
| Corrector en REVIEW o RETRY futur | Conserva el bloqueig i l'ordre de cua |
| HOLD persistent | Zero transport i zero intent nou en el worker sintètic |
| Nova aprovació amb dades antigues | Conflicte; cal nova proposta de la font actual |

Les mètriques conserven `counts.DEAD_LETTER` com a història i afegeixen `resolved_terminal` i `unresolved_dead_letter`; les alertes operatives usen el recompte no resolt i el capçal real. Un snapshot incoherent entre lectures falla tancat. Els callers antics sense ambdós camps compten tots els terminals com a no resolts. El detall operatiu retorna `terminal_resolution` amb IDs JSON en cadena i estat `APPROVED_CORRECTION_QUEUED`, separat de l'estat AEAT del corrector.

La factura, les línies, els diners, la matrícula i el PDF immutable no es regeneren. Aquesta subsanació no envia correu al client. Les incidències, el journal, les notificacions i l'evidència de transport continuen sota UC077/UC009/UC054. La prova de worker comprova que la incidència OPEN preexistent es conserva.

## Proves i dictamen

[Evidència final, ordres, resultats i hashes de les fonts executades](../../05-proves-i-evidencies/UC-031/2026-10-28-implementacio/README.md). La sonda inicial s'ha adaptat a les acceptacions actuals i ara retorna **6 PASS / 0 FAIL / 0 observacions, exit 0**. El log antic de fallada es manté al directori de l'auditoria inicial.

S'han executat proves del productor i del cas comú, font immutable, modes S/N/S/X/S/S, aprovacions antigues, consumidor, errors/recuperació, certificat/FIFO, read-model/mètriques/alertes, worker i rellotges de retry/recovery. PHP 8.3.6, SQLite en memòria i HTTP loopback sintètic. Algunes bateries reutilitzen tests; els recomptes es publiquen per runner, sense presentar-ne la suma com a proves úniques. La revisió estàtica, el lint, l'autoload i la paritat del manifest es documenten separadament.

| Dimensió | Estat del lliurament |
|---|---|
| DOCUMENTAT | Regla, recorregut, errors, procedència i dependències reconciliats; històric conservat |
| IMPLEMENTAT | Defectes F-01/F-02/F-03/O-01 corregits en candidata, sense pendent de codi conegut dins de l'abast |
| PROVAT LOCALMENT | PASS en les bateries focals finals; evidència per font i resultat |
| DESENVOLUPAMENT COMPLET | Sí, per a la candidata composada #1392 i el perímetre declarat |
| INTEGRAT A MAIN | No; requereix autorització expressa i integració posterior |
| VERIFICAT EN ENTORN / DESPLEGAT | NO EXECUTAT / ajornat; cap desplegament, migració o flag |

## Configuració, dades i verificació posterior

Es mantenen els seguiments d'entorn [#1309](https://github.com/orgmeriemprismacat-del/verifactu/issues/1309) i [#712](https://github.com/orgmeriemprismacat-del/verifactu/issues/712), i el paraigua fiscal [#723](https://github.com/orgmeriemprismacat-del/verifactu/issues/723). #1389 conserva el vincle entre el defecte del main revisat i la correcció publicada fins a la integració. No s'activa res per donar el codi per complet.

1. Integrar la candidata revisada i regenerar el paquet/manifests de release només en un pas autoritzat; validar que les tres classes noves arriben al runtime correcte.
2. Configurar en privat els rols i les causes aprovades de SIF i del canal, versió de política, HMAC/paths/targets i identitat/permissions reals. UC076 usa SIF_UC076_INTRANET_ENABLED, APPROVAL_ROLES, EXECUTION_ROLES i SUBSANACIO_REASON_CODES amb el prefix SIF_UC076_; els gates SIF es conserven. Aquest lot no en modifica valors ni defaults.
3. Preparar dades coherents: alta immutable, cua, ledger d'intents, XML, evidència ancorada i estat remot conegut. Els terminals antics sense prova o amb SENT/REJECTED incoherent no reben certificats automàtics; correspon conciliació operativa, sense falsificar historial.
4. Executar les proves ajornades de MySQL/InnoDB: locks, aïllament, intents concurrents, claims, rollback/durabilitat i rellotge SQL. SQLite no prova aquestes propietats. Comprovar també els índexs/esquema efectius sense executar migracions des d'aquesta tasca.
5. Verificar hosting, sessió real, RBAC/CSRF, HMAC/TLS, navegador real i rutes; després els casos fiscals acordats a AEAT TEST amb credencials/certificat d'entorn autoritzats, incloent resposta rebutjada, avisos, incertesa i recuperació. Cap resultat local s'etiqueta com a PASS d'AEAT.

CI remota no s'usa com a prova executada localment ni es força un rerun. La fotografia anterior de workflows sense passos no acredita tests; el lliurament fixa els runners locals i els seus logs. Les comprovacions de PDF/QR/SMTP dependents de l'entorn continuen ajornades i no són efectes nous d'aquesta UC.
