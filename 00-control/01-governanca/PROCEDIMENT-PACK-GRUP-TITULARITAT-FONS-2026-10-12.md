# PACK/GRUP — Continuïtat del circuit per ordre de pagament

**ID:** DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01  
**Actualització:** 12/10/2026. **Responsable:** Meriem.  
**Estat:** ACORDADA la continuïtat operativa; DESCARTADA la proposta d'imposar una nova aprovació documental a cada cobrament.

## Instrucció expressa

«NO PERO HAURAS DE FER COM FINS ARA. ARA MATEIX HO FEM PER UN ORDRE I JA ESTÀ».

La responsable rebutja afegir el circuit manual proposat a la primera versió de #713. Cal conservar el funcionament actual per ordre de pagament. No exigir un expedient ni una validació comptable nova per cada cobrament ordinari PACK/GRUP.

## Abast i límits

- Conservar l'ordre de pagament com a unitat del cobrament compartit, amb les seves inscripcions i assignacions.
- En Redsys, conservar DS_ORDER i la seva vinculació server-side amb l'intent congelat, IDPAG i operació comercial; els reintents de la mateixa ordre no generen un segon cobrament.
- Mantenir un CHARGE per rebut i distribució quantitativa per factura, línia i inscripció segons el contracte integrat; els fraccionaments legítims conserven les ordres corresponents.
- Recuperar i adaptar el mecanisme actual del repositori abans d'afegir cap procediment operatiu nou.
- Aquesta instrucció no proporciona una identitat nova de titular ni autoritza inventar-la: una ordre identifica el cobrament, però no acredita per si sola un titular diferent del pagador.
- No convertir el destinatari fiscal, l'alumne, el responsable del grup o un camp del navegador en prova automàtica de titularitat.
- No insertar ACCOUNTING_APPROVED/PROVIDER_VERIFIED ficticis per satisfer el lector actual. Si l'adapter exigeix un tipus d'evidència que el circuit existent no aporta, cal reconciliar el contracte tècnic amb el funcionament actual, sense imposar silenciosament un tràmit nou.
- La instrucció no autoritza activació PRE/PROD, desplegament ni devolucions a un destinatari nou.

## Què es retira de la proposta anterior

Es retira com a requisit general el backoffice d'expedients, la designació d'un nou aprovador i l'aprovació documental de cada rebut. La proposta anterior es conserva a l'històric Git (commit c07e18c4b3284e689286afab06a675dcdf75007b); no és una regla aprovada ni s'ha implementat.

## Traçabilitat i següent treball tècnic

Regles preservades: DEC-INT-PACK-GRUP-2026-10-12-01, DEC-FRAC-2026-10-11-01..06. #701 aporta liquidació i workers; SharedReceiptVerifiedOwnerResolver pressuposa files d'acreditació externes. #533 diagnostica procedència. #707 és la candidata de cobrament manual compartit.

Cal revisar l'origen de les dades del circuit actual per ordre i reconciliar la dependència del resolver amb aquest origen. Aquesta actualització documental no afirma que el connector ja estigui adaptat ni que s'hagi resolt la identitat dels titulars.

**DOCUMENTAT:** instrucció i retirada de la proposta en aquesta branca.  
**IMPLEMENTAT:** cap canvi de runtime en aquesta PR.  
**PROVAT / VERIFICAT al hosting / DESPLEGAT:** no.  
No s'han modificat flags, permisos, dades ni migracions.
