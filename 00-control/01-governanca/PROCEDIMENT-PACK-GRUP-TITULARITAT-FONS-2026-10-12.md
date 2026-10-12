# PACK/GRUP — Repartiment per inscripció i dades segons el canal

**ID:** DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01  
**Data:** 12/10/2026. **Responsable:** Meriem. **Estat:** ACORDADA la regla funcional expressa.  
**Correcció:** la interpretació anterior «per ordre de pagament» era incorrecta i queda substituïda per aquesta precisió. La proposta d'aprovació documental manual continua descartada.

## Instrucció expressa

«COM QUE PER ORDRE DE PAGAMENT? SI TENS UN PAGAMENT PER MÉS D'UNA INSCRIPCIO ES FA PER ORDRE D'INSCRIPCIÓ PER EXEMPLE. SI EL PAGAMENT EL FA UNA PERSONA PER LA PÀGINA DE PAGAMENT ES POSARÀ EL D'ALLÀ I SI ES FA PER TRANSFERENCIA, PER TRANSFERENCIA. RECORDA QUE HEM D'AFEGIR ENTRE LA PAGINA DE PAGAMENT I EFECTUAR PAGAMENT, UNA PÀGINA PER CONFIRMAR LES DADES DE FACTURACIO».

## Regla de repartiment

Un pagament que cobreix diverses inscripcions es reparteix segons l'ordre d'inscripció del circuit existent. L'ordre és el de les inscripcions, no el de DS_ORDER ni el de la creació de factures.

Exemple: dues inscripcions amb pendents de 60 i 50 EUR, en aquest ordre, i un cobrament de 80 EUR: 60 a la primera i 20 a la segona; la segona conserva 30 pendents. Un altre cobrament només cobreix els pendents restants. Exemple explicatiu del repartiment, no prova executada.

- L'ordre i els pendents es carreguen al servidor i queden congelats; no acceptar un canvi d'ordre enviat pel navegador.
- Un únic cobrament conserva un CHARGE i les assignacions per factura, línia i inscripció, amb suma exacta igual al cobrament.
- Si ja hi ha factura vàlida, imputar-hi el cobrament; emetre només pel descobert segons les decisions de fraccionament vigents.
- Reintents reutilitzen les assignacions originals; no recalcular un pagament ja registrat amb un ordre nou.
- El codi de fraccions/factures i l'atribució de lots han d'aplicar la mateixa regla; evitar que un planificador generi un repartiment proporcional incompatible.
- L'ordinal comercial és una possible representació tècnica de l'ordre, però cal contrastar-lo amb l'ordre real del circuit actual abans d'escollir la clau definitiva. No assumir ID_INSC numèric ni data com a política sense aquesta comprovació.

## Dades del pagament segons el canal

| Canal | Origen operatiu de les dades |
| --- | --- |
| Pàgina de pagament | Dades de la persona que paga recollides en aquell flux, validades i persistides al servidor |
| Transferència | Dades enregistrades per al cobrament per transferència i la seva referència |
| Reintent | Snapshot del cobrament/intenció original; no tornar a llegir valors modificables |

No imposar una aprovació comptable/documental nova a cada cobrament ordinari. Registrar explícitament el canal i l'origen de les dades.

Aquesta regla determina les dades operatives que s'utilitzen. No convertir les dades declarades a la pàgina en una certificació bancària fictícia ni inserir PROVIDER_VERIFIED/ACCOUNTING_APPROVED sense que existeixi aquella verificació. Cal adaptar el contracte tècnic del resolver a l'origen real de les dades, mantenint separats pagador registrat i destinatari fiscal. No bloquejar el circuit ordinari exigint el nou procediment manual descartat.

## Confirmació de facturació abans d'efectuar el pagament

**ID vinculat:** DEC-PAY-BILLING-CONFIRM-2026-10-12-01. **ACORDADA per instrucció expressa de Meriem.**

Flux requerit:

**Pàgina de pagament → Confirmar dades de facturació → Efectuar pagament.**

- Mostrar les dades amb què s'expedirà la factura i permetre corregir-les abans de confirmar.
- Validar les dades al servidor i persistir la versió confirmada, vinculada a l'intenció i a les inscripcions afectades.
- Distingir els camps del pagador dels del destinatari fiscal; confirmar facturació no canvia automàticament el pagador.
- El pas d'efectuar pagament comprova que existeix confirmació vigent i que coincideix amb el snapshot; una crida directa no pot saltar aquest pas.
- Un canvi material de dades abans de pagar requereix nova confirmació i reconciliació de l'intent si ja està creat; no modificar un intent congelat en vol.
- Confirmar dades no registra un cobrament ni emet una factura. El pagament continua confirmant-se pel canal corresponent.
- Preservar els tokens, la reutilització d'intents, els guards REVIEW/caducitat, el callback SIF i les decisions de fraccionament.
- La pàgina intermèdia es requereix en el flux online indicat; no inventar una visita al checkout per al cobrament manual per transferència.

## Fonts revisades i adaptació pendent

PR #701 i SharedReceiptVerifiedOwnerResolver; EconomicPaymentDistributionPlanner i SharedReceiptDistributionCoordinator; PackEnrollmentFundAllocationService, que conserva ordinals del snapshot i avui exigeix pagament complet; document UC-014 08-checkout-canonical-pay-sif-2026-10-12.md. #533 és diagnòstic i #707 tracta la ruta manual.

L'actualització requereix revisar els planificadors de fraccions, el connector de dades de pagador, el cobrament per transferència i el checkout. Aquesta PR és documental; no acredita que aquests canvis runtime ja s'hagin fet.

Regles vigents preservades: DEC-INT-PACK-GRUP-2026-10-12-01 i DEC-FRAC-2026-10-11-01..06. Es precisa el repartiment econòmic sense autoritzar una cessió, devolució a una identitat nova o activació de producció.

## Verificacions requerides quan s'implementi

- Repartiment 60+20 del rebut de 80, següent fracció, saldo zero previ, imports exactes i replay sense redistribució.
- Ordre d'inscripció contrastat amb el circuit actual; manipular-lo al navegador no té efecte.
- Mateixes dades de pagador segons pàgina online o transferència, amb origen preservat.
- Confirmació visible, correcció i nova confirmació; impedir saltar el pas i confirmar una versió obsoleta.
- Reintent del checkout amb snapshot compatible; cap ordre/cobrament/factura duplicat.
- Canvi de dades amb intent en vol i factura anterior: conservar snapshots i exigir conciliació quan correspongui.

**DOCUMENTAT:** decisions i correcció en aquesta branca. **IMPLEMENTAT:** cap canvi runtime en #713. **PROVAT / VERIFICAT al hosting / DESPLEGAT:** no. No s'han executat migracions ni modificat flags.

## Reconciliació amb el registre vigent — 12/10/2026

El text anterior conserva la regla funcional de la font #713. Per a l'entrada manual/transferència sobre factures existents, **DEC-MANUAL-SHARED-ORDER-2026-10-12-01** concreta a main l'ordre tècnic `ID_INSC` numèric ascendent i empat ID de línia/UUID de factura; no queda pendent tornar a decidir-lo per aquest canal. La representació dels altres fluxos s'ha de contrastar amb les seves fonts. #742 implementa l'adaptador/pantalla staged; #743 implementa parcialment la confirmació editable de CURS, sense acreditar la resta de canals ni proves reals. Les dades operatives del canal no acrediten titularitat bancària fictícia. #741 conserva el seguiment de deute/revocació; DEC-UC006-BAIXA-DEUTE-CURS-2026-10-12-01 precisa que el deute de baixa es refereix al mateix curs i inscripció d'origen. No esborra ni trasllada artificialment el deute.

Estat d'aquesta consolidació: DOCUMENTAT a main després de fusionar la candidata documental; no integra runtime de #742/#743 ni el revocador, no executa PHP/MySQL/E2E, migracions, flags o desplegament. DEV/TEST continua ajornat. La frase històrica «DOCUMENTAT en branca» descriu #713 abans de consolidar-se. NO-GO PRE/PROD intacte.
