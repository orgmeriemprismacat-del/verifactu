# UC020b · Binder i outbox connectats al circuit de Secretaria

26/10/2026. PR [#1317](https://github.com/orgmeriemprismacat-del/verifactu/pull/1317). **Codi implementat en branca i provat en desenvolupament; decisions/configuració privada i validació d'entorn separades.**

## SHA i fonts revalidats abans del canvi

- `main`: `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.
- Branca candidata anterior: `f991ed90ea298e9c47cd227d9ccea80f637181c7`, sense canvis locals.
- Nou codi: `f85d80836d25b4a06f1bab4bf00c5b2cae9683e2`.
- #973 `964826292b27f7c3e989a5d1dbd533c729ae760c`; #1306 `386f5b357eb4e3cdd6ad6e9f4f0a1d1cc18e052f`; #963 `cbabaa3d10c30be4e70b32dcc460872098e84fce`; #1156 `8cb306089d8b4476172d1a5b325287c3265eff58`; #1162 `bb73e3e330c904f2614a8deb45179236418a817c`; #1292 `5d960c4dfee07c889afe6f91632eac177f4a9323`. Reconsulta confirma els mateixos heads; no es tornen a importar.

Consultats AGENTS, registre/protocol, README de canals, fitxa UC020b i fitxa vigent UC116, #1304 i comentaris. [Registre tècnic de la connexió](../../../00-control/01-governanca/DEC-UC020B-CONNEXIONS-PROJECCIO-2026-10-26-02.md): proposta implementada per revisar, sense atribuir una aprovació de negoci. No es dedueix cap nou permís del «continua» de la responsable.

## Dos pendents de codi ara completats

El tall anterior contenia els serveis del binder i de l'outbox, però no els connectava a l'aplicació HTTP. En `f991ed90...`, `SensitiveDiscountProjectionApplication` no invocava `bind()` i la fàbrica no construïa `SensitiveDiscountNeutralNotificationOutboxService`. La revisió ha corregit aquesta manca sense reimplementar els serveis ni substituir fitxers antics de main.

### Import aprovat abans de consultar l'oferta

1. Secretaria registra la revisió documental amb el circuit UC116 existent.
2. Si és APPROVED, executa **Preparar import aprovat** (`bind-approved-amount`). La petició només porta acció, UUID i request de negoci, amb CSRF a Intranet i identitat HMAC a SIF. No porta cap import, decisió, categoria, destinatari o política.
3. El servidor exigeix el rol/grant configurat **per aquesta acció**, revocable i vinculat al cas. L'autorització privada es torna a comprovar sota el lock SIF del binder.
4. `SensitiveDiscountApprovedAmountQuoteSource` llegeix WEB, compara identitat/curs/edició/tipus/estat i import congelat, comprova PAGAMENT zero i ledgers SIF, i exigeix la mateixa verificació privada d'absència d'efectes. Adapta els vuit camps de l'oferta privada als cinc camps del binder existent; mai deriva elegibilitat o preu del POST.
5. El binder revalida REVIEW canònic, evidència READY/RESTRICTED, política i imports exactes abans de persistir només `RESULT_DISCOUNT_AMOUNT` a SIF. La resposta pública elimina l'import de descompte i qualsevol dada privada no necessària.
6. Ara `inspect` pot consultar l'oferta amb l'import durador ja preparat, mantenint-se sense escriptures. Després segueixen prepare → acknowledge → WEB CAS/rebut → finalitzador SIF.

Si la revisió és REJECTED, **no s'executa el binder**: es consulta la nova oferta AP/ordinària segons la regla vigent i es reconfirma pel circuit existent. El backend també rebutja bind en un cas denegat. En COMMIT incert del binder, la UI conserva l'ID i reintenta el mateix servei idempotent pel mateix expedient/import. Això no crea un nou journal de binding per request; el journal durable PRICE_PROJECTION es crea posteriorment a prepare.

### Outbox autoritzat després de DONE

La configuració privada pot afegir, opcionalment:

```php
'notification' => [
    'template_code' => 'COURSE_PRICE_UPDATED_ALUMNE',
    'template_version' => $versioAprovada,
    'approve_template' => $verificadorPrivatPerCas,
],
```

No hi ha valor per defecte per a la versió o el verificador. La closure ha de retornar literalment true per a codi/versió/cas; el fragment és forma del contracte, no configuració activa ni aprovació de text. Les set closures privades de negoci continuen obligatòries.

La fàbrica construeix el repositori d'outbox, pla neutre i verificador de rebut existents només per a l'acció explícita `reconcile-notification`, amb el seu grant. `complete/reconcile` no concedeixen aquesta acció ni encolen per defecte. El servei exigeix els dos journals DONE, el mateix cas/petició, integritat del rebut WEB i destinatari rellegit de WEB. La recuperació només de notificació no reexecuta el finalitzador ni el CAS. No fa SMTP, no dóna enllaç de pagament i no publica la causa documental.

**SUPERADA PARCIALMENT** l'afirmació dels dossiers anteriors que faltava connectar l'outbox a la fàbrica HTTP: la connexió ja existeix amb aquest contracte opcional i separat. **Continuen pendents** la plantilla/versió i l'aprovació privada per cas; no es declara cap encolat operatiu.

## Fitxers, SHA i estat

Totes les files següents: commit `f85d80836d25b4a06f1bab4bf00c5b2cae9683e2`, **IMPLEMENTAT EN BRANCA / PROVAT OFFLINE**. L'[inventari complet dels 18 fitxers](../../05-proves-i-evidencies/UC-020b/2026-10-26-binder-outbox-composition/provenance-and-results.json) inclou blob anterior/final i proves associades, també per a fixtures/configuració.

| Fitxer | Canvi i prova |
| --- | --- |
| `sif/src/Service/SensitiveDiscountApprovedAmountQuoteSource.php` | Nou adaptador d'oferta WEB/privada amb comprovacions d'integritat i ledgers; negatives de font, drift i política al runner de fàbrica. |
| `sif/src/Service/SensitiveDiscountProjectionServiceFactory.php` | Composició del binder i outbox opcional; PHP backend injectable per a proves, carregador HTTP mantingut al path privat fix. Fàbrica real **59/59**, ruta/config **19/19**. |
| `sif/src/Service/SensitiveDiscountProjectionApplication.php` | Nova acció explícita de binding; inspect continua de lectura. Fàbrica **59/59**, entry boundary **26/26**. |
| `sif/src/Service/SensitiveDiscountProjectionCaseAuthority.php` | Acció de binding autoritzable amb mapa/grant explícits; cap inferència del rol documental ni de les altres accions. Negatius de grant absent/no configurat. |
| `intranet/SifInternalUC020bProjectionClient.php` | Acció/estat nous, HMAC i request de negoci preservats. cURL simulat **25/25**. |
| `intranet/UC020bSecretaryProjectionGate.php` | POST sense imports i resposta de binding reduïda, cas/request/booleans exactes. Transport/gate **41/41**. |
| `intranet/validar-descomptes-sensibles.php`, `intranet/js/uc020b-price-projection.js` | Botó explícit abans del preview, instrucció per APPROVED/REJECTED i recuperació amb el mateix ID; botó bloquejat després de consultar. UI **46/46**, pàgina **41/41**. |
| `sif/config/uc020b-projection-hooks.example.php`, `sif/config/uc020b-projection.php` | Forma opcional de notificació i documentació del grant separat; exemple continua denegant-ho tot, sense provider real ni flags actives. |
| `sif/config/pay-domain-deployment.json` | Afegeix només el nou adaptador; totes les entrades de main preservades. Contracte natiu Node i contrast JSON passen. |
| `sif/tests/run-uc020b-factory-flow-fakepdo.php`, `sif/tests/Support/Uc020bProjectionFlowPdo.php` | Nou recorregut de composició real, sense substituir cap classe de servei. BD i polítiques sintètiques; no equival a HMAC o MySQL real. |
| `sif/tests/run-uc020b-offline-suite.php` | Nou runner registrat; **43/43** i selftest **7/7**. |

Els **49 paths protegits** d'UC107, UC116 i promocions continuen idèntics. No es modifica el binder/outbox originals ni el seu contracte d'errors/idempotència; cap taula o migració nova. [Contrast de preservació](../../05-proves-i-evidencies/UC-020b/2026-10-26-binder-outbox-composition/preservation.json).

## Execució i límits de la prova

PHP **8.4.27** en contenidor `--network none`, `SIF_ENV=test`, sense BD ni credencials de negoci; Node **24.19.0**. Polítiques de prova només en memòria del runner; cap fitxer escrit al directori privat de runtime i cap flag operativa activada.

- `php sif/tests/run-uc020b-offline-suite.php`: **43 runners / 0 FAIL**. Inclou **59 comprovacions** noves de la fàbrica real: import aprovat, quote de lectura, reconfirmació, CAS/rebut i DONE, outbox real, replay sense duplicats, grants independents, plantilla absent/denegada, errors PDO, COMMIT abans/després de quedar durable, recuperació sense segon CAS, REJECTED→AP i REJECTED→ORDINARY, drift i ofertes no vàlides.
- **27/27 runners Node**, incloent **46** casos de la UI comercial; els altres runners de font/DOM sintètic mantenen el seu abast declarat.
- **15/15 PHP lint**, tots els PHP del delta; selftest del runner **7/7**.

Els primers assajos de la fixture van detectar un intent de clonar PDO (no clonable) i tres expectatives d'error equivocades: els contractes existents retornen 409 per resultat incert o binding denegat. S'han corregit la fixture i les expectatives, sense relaxar els serveis de producció; logs inicials conservats separadament dels resultats finals. [Evidència](../../05-proves-i-evidencies/UC-020b/2026-10-26-binder-outbox-composition/).

Les suites de 16 runners/66 preview/67 saldo del [dossier 62](62-reconciliacio-main-i-respostes-finals-2026-10-26.md) i les regressions promocionals/UC107/UC116 anteriors es mantenen com a execucions datades. No es repeteixen ni se sumen avui; les fonts protegides s'han contrastat. Aquest recorregut prova la composició PHP amb dobles de BD/autoritats, no l'HTTP, HMAC real o un E2E en hosting.

## Què impedeix declarar implementació global completada

1. **Provider i consentiment autoritzats.** Falta la implementació privada real de les set closures i l'emissor autenticat. El codi de composició ara és executable/provat, però les closures sintètiques del test no són una política desplegable. No es genera un provider permissiu ni una firma de consentiment de Secretaria per inferència.
2. **Contracte provisional→checkout.** La matrícula provisional i l'operació INSCRIPCIO no són el document-only UC116_DOC exigit pel checkout UC116. No s'ha aprovat ni implementat una conversió artificial de l'origen, una alta de pagador o un canvi d'import fiscal per forçar-lo. Cal la regla de qualificació per completar aquest adaptador.
3. **Regles pendents reals de #1304.** Prova mínima/elegibilitat/exclusions/data efectiva per categoria i concessions revocables de rols/grants, inclosa la nova acció de binding; plantilla/versió/autoritat neutra i **PENDENT VALIDACIÓ FISCAL**. Les categories 5–8, TOTS amb tarifa vigent, revisió manual i fallback AP/ordinari ja estan definits; no es tornen a demanar com si fossin absents.
4. **Retenció precisada.** La [fitxa UC116 vigent](../../06-fitxes-funcionals/uc-116.md) i `DiscountEvidenceRetentionGate` ja recullen **tres mesos des de la resolució manual**. El punt obert és final de mes, excepcions/holds i detall normatiu/document mínim, no tornar a escollir la durada. La manca de regla de final de mes bloqueja els casos de purga afectats, no tot el codi de projecció.

### Aclariment de la responsable i contrast d'origen

La responsable respon: **«si no esta en les decisions documentades ni en el codi origen no deuen estar»**. No aporta cap aprovació externa addicional i remet a les fonts documentades/originals. Això no aprova un emissor de consentiment, assignacions de grants o conversió al checkout. No es torna a donar per pendent una eventual aprovació externa desconeguda: els punts no recuperats queden **PENDENT DE DECISIÓ**.

Contrast read-only sobre `0e52052b07c884cdac4d2b270843fc308f38e4cd`, vuit fitxers i blobs exactes a l'[evidència de fonts](../../05-proves-i-evidencies/UC-020b/2026-10-26-binder-outbox-composition/source-clarification.json):

| Punt | Què consta a l'origen i què falta |
| --- | --- |
| Revisió, categoria i tarifa | `original/intranet/Intranet.php`, mètode `sendMsgValidatCurosDescomptes` (línia 15548): Secretaria aporta la decisió; tipus 5–8, consulta de tarifa i fallback AP/ordinària. Ja recuperat i preservat. Els textos de carnet/acreditació no són un verificador automàtic ni una política normativa completa de prova mínima. |
| Permisos | La pàgina original usa sessió/configOk i el handler/JS transporten `idInsc` i `verificat` per GET. Aquest recorregut no especifica els nous grants per cas/acció `UC020B_*`. El codi actual els exigeix; no es dedueixen d'una casella o de l'accés a la pàgina antiga. |
| Consentiment | El handler original rep la decisió administrativa. El template anuncia que després de confirmar s'enviaran dades de pagament, però no implementa el comprovant opac vinculat a actor, request de negoci, import i revisió que exigeix el circuit actual. No es converteix un avís o l'acceptació de mailing en consentiment de preu. |
| IDPAG i checkout | `original/web/ajax/enviarInscripcio.php` (línies 205 i 595) calcula IDPAG abans de l'INSERT i el desa amb la inscripció. La validació posterior el reutilitza. No existeix en aquest origen una provisional amb IDPAG=0 que després es qualifiqui com a UC116_DOC. La recuperació d'aquest contracte nou continua pendent; no es porta l'assignació antiga MAX+1 ni es reescriu l'origen SIF. |

No s'ha canviat codi executable en aquest aclariment ni s'han repetit proves de runtime: continuen vigents les 43 suites i els blobs del commit `f85d80836...`. El recorregut llegat de GET/SMTP no s'ha reactivat. L'encàrrec de continuar la implementació no substitueix les decisions que realment no consten a aquestes fonts.

**Validació d'entorn separada i NO EXECUTADA:** MySQL 8/InnoDB/triggers/grants/dues connexions i COMMIT real; HTTP/CSRF/HMAC/TLS/navegador/SOAP; matriu física dels canals/treballadors del fence; Redsys sandbox, PAY/SIF/fraccions, SMTP sink, factura/PDF/QR/AEAT i E2E DEV/PRE. Sense merge a main, DDL, flags operatives, FTP o desplegament.
