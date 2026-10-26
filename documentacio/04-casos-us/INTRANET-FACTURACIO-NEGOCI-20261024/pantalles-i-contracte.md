# Pantalles i reconstrucció d'«Anul·lar factura»

**Estat:** especificació de la interfície consumidora. No implementa ni completa UC-074. Cap pantalla/endpoint/flag s'ha activat. Les rutes futures no descrites com a existents són pendents d'integració, no una API nova autoritzada.

**Abast vigent (26/10/2026):** [decisió de la responsable](../../../00-control/01-governanca/DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01.md). Es desenvolupa només la revisió del tractament de factures. Les files de Consulta alumne → baixa/canvi i els seus casos d’acceptació són referència de traspàs als UC propietaris; no són criteris de tancament d’aquesta pantalla. Les verificacions amb hosting/serveis reals es faran quan es pengi el codi i no bloquegen la implementació ni les proves locals.

## Pantalles afectades i propietari de la modificació

| Pantalla/punt d'entrada | Font comprovada | Modificació necessària | UC / dependència |
| --- | --- | --- | --- |
| Factures: cercador, consulta i dades | O `alumnes-factura.php`, `js/alumnes-factura.js`; C pàgina i JS staged | Consulta immutable; distingir origen legacy/SIF i vincle autoritatiu. Eliminar «editar» de dades emeses i textos d'èxit de l'antic writer; mantenir lectura per actors sense edició. | UC-001/007; no reobrir tombstones. |
| «Anul·lar factura» | O modal privat+públic, AJAX mostrar/anul·lar i JS `mostrarModalAnulaFactura` | Substituir-lo per «Revisar tractament de la factura», amb fets, proposta, confirmació i resultat desglossat. No reutilitzar `.confirma-baixa` per a una operació fiscal. | UI d'aquest front; decisions UC-074/#1296/#1313; execució UC-005/#880, UC-075/076. |
| Consulta alumne → baixa | O/D `alumnes-mostrar-alumne.php` i JS; C pàgina amb scripts de baixa referenciats però absents | Snapshot, decisió econòmica, evidència fiscal, confirmació, estat acadèmic/Moodle i comunicació separats. Mostrar revisió fiscal sense executar baixa quan l'evidència no existeix. | UC-027/072; #905/#908/#1313, no adaptar executor aquí. |
| Consulta alumne → canvi de curs | Modal, selectors, preu i controller AJAX D; C caller absent | Preservar origen/destí, comptador/despeses/descompte justificat, pendent/excés. Mostrar fases i reprendre des de l'última confirmada, sense repetir factura/diners. | UC-026/071; UC-006 per economia i UC-005/074 per efectes fiscals. |
| Consulta de factura des d'alumne | Modals i llistat UC-007; rutes document/PDF | Mateixa font immutable i política d'accés; factura d'empresa/grup no es mostra íntegra a un participant no autoritzat. | UC-001/007. |

La pàgina C `alumnes-factura.php` ja té preflight i 503 per defecte; no s'ha saltat. La pàgina C de Consulta alumne referencia `js/alumnes-mostrar-alumne.js`, `js/alumnes-canvi-curs-sif.js` i `js/alumnes-baixa-sif.js`, absents al tall base: fitxer HTML present no equival a canal executable.

## Disseny revisable del nou diàleg

```text
Revisar tractament de la factura                       [Tancar]

1. CONSULTA (immutable)
   Número / UUID / emissió / receptor / prestació / import
   Origen i estat de registre fiscal / documents vinculats
   Inscripcions afectades i pagaments atribuïts (bloc separat)

2. FETS I CAUSA
   Operació d'origen i referència autoritativa
   Què ha passat? [descripció + evidència]
   Dades/prestació/import que es proposa corregir (si s'escau)
   [Sol·licitar proposta al circuit fiscal existent]

3. PROPOSTA (resposta del circuit propietari)
   Tractament proposat / justificació / efectes i límits
   Versió de política / font i instant de revisió
   Fiscal: ...        Economia: pendent de decisió separada
   [Confirmo expressament la proposta] (sense premarcar)
   [Confirmar classificació] (només amb autorització efectiva)

4. EXECUCIÓ I SEGUIMENT
   Classificació: aprovada / en revisió / bloquejada
   Document fiscal: pendent / emès / fallada / reintent verificat
   Diners: sense moviment / decisió separada / execució acreditada
   Acadèmia/Moodle i comunicacions: estat del cas propietari
   [Consultar estat] [Reprendre fase autoritzada]
```

En consulta no es permet editar el snapshot original ni inferir saldo retornable de l'import facturat. L'import facturat, els cobraments, saldo disponible i efecte fiscal són magnituds diferents. El botó antic «A tornar» i la data bancària no apareixen com a defaults del tractament fiscal.

### Qui calcula què

- **La UI captura fets**, no transforma `baixa`, `canvi`, diferència d'import o refund en R, subsanació o `NO_FISCAL_EFFECT`. No incorpora taula JS causa→tractament, heurística per import ni fallback quan UC-074 no respon.
- **UC-074 és l'únic propietari de classificació/aprovació.** La decisió de 18/06 enumera vies que el conjunt de serveis no exposa encara de forma unificada. `classify-correction.php` a la base observada ofereix aprovació rectificativa, no un endpoint general de proposta per a totes les vies. Cal coordinar el contracte de proposta amb aquell front; **no anunciar-lo com a disponible** ni implementar-lo en aquesta PR.
- **Una persona autoritzada confirma** la proposta vigent sobre la mateixa font. Si canvien fets, import, font o política, cal nova proposta/confirmació; no acceptar simplement un camp `confirmed=true` enviat pel navegador com a evidència fiscal.
- **UC-005 executa només la rectificativa aprovada** mitjançant preview/fingerprint i confirmació. UC-075/076 s'encarreguen dels seus registres. Una proposta de tractament no prova execució, ACK AEAT, cobrament, devolució o comunicació.

### Contractes existents que s'han de reutilitzar

| Component | Capacitat observada | Integració pendent |
| --- | --- | --- |
| `LegacyInvoiceReadContext`, política UC-007 i lector/document SIF | Sessió/lectura, accés a factura/document; el canal ha de tenir els components revisats i instal·lats. | Entrada de consulta comuna sense exigir rol d'edició. |
| `SifRectificationAccess::resolve` | Refresca rols per `consultaRolsUsuari` quan disponible, `assertCanEdit` de pàgina i actor autenticat; CSRF separat. | No acredita per si sol el mapping de rols fiscals ordinari ni substitueix el scope SIF. |
| `classify-correction.php` + `FiscalCorrectionClassifier` | API interna POST amb HMAC, nonce/scope propi; aprovació de rectificació i esdeveniment immutable UC-074. | Proposta unificada, vies addicionals i doble ruta de versió de política #1296. |
| Productor #1313 | Contracte de no-efecte amb prova fiscal i de negoci; adaptador de font de producció **Unavailable → 409**. | Verificador autoritatiu específic de l'operació i control TOCTOU; no es poden aprovar baixes només amb el JSON d'exemple. |
| `intranet/ajax/alumnes/sifRectificarFactura.php` | `preview`/`confirm`, UUID factura i `classification_event_uuid`, correcció, fingerprint per confirm; Same-Origin, CSRF i client intern signat. | #880 propietària de payload/decimals/identitat; no donar a la UI permís per alterar la classificació. |
| `rectify.php` / `RectificationCommandService` | Execució fiscal UC-005 i evidència/idempotència. | Integrar política/aprovació i checks del candidat vigent; no executar el formulari original. |
| Refund/crèdit/compensació | Serveis econòmics existents amb evidència i request-id del cas propietari. | Decisió i confirmació específiques, atribució de fons i límits; cap refund automàtic per haver emès una R. |

No es fixa aquí un JSON de proposta inventat: la pantalla haurà de consumir l'esquema versionat que acordi el front UC-074. La representació revisable ha de poder identificar factura, operació real, versió de política, font/fingerprint, motiu/evidència i tractament; aquests conceptes **no autoritzen** camps o rutes que l'API actual rebutgi.

## Permisos i seguretat de la confirmació

Àmbits aprovats: **Secretaria, Gestió i Facturació**. Abans de qualsevol ús operatiu, mapar-los als rols **reals** retornats per sessió/consulta backend, amb permís específic de pàgina i scope d'aprovació SIF. No crear literalment rols `SECRETARIA`, `GESTIO`, `FACTURACIO` ni confiar en departament, etiqueta de botó, GET, JSON o JS com a credencial. El rol de lectura UC-007 no atorga aprovació; aprovar una classificació no atorga totes les altres execucions.

Separar els permisos de proposta/consulta, aprovació UC-074, execució UC-005 i operació econòmica. POST amb CSRF+mateix origen al canal i HMAC/nonce al transport intern; refrescar rols i permisos també en confirmar, perquè poden haver estat revocats des de la proposta. Documents d'empresa/grup subjectes a política de visibilitat. Sense dades personals/secrets en query string, logs o missatges d'error.

## Estats visibles i recuperació

| Estat observat | Resposta de la UI | Efectes permesos |
| --- | --- | --- |
| Font/vincle fiscal absent o ambigu | «Cal revisar l'origen de la factura» | Només consulta; no generar una segona factura per resoldre el vincle. |
| Causa/fets incomplets o política no disponible | «Proposta pendent» / error estructurat | Cap aprovació ni mutació. |
| Actor no autoritzat (401/403) | Vista només consulta o sessió caducada | No reintentar amb un rol proporcionat pel client. |
| Proposta en revisió o via no suportada | «Revisió requerida» | No inventar R1/R3/R4/R2/R5/F3 ni una anul·lació registral. |
| Font/política/fingerprint canviat (409) | Invalidar confirmació i recarregar proposta | No reutilitzar aprovació sobre fets nous. |
| Classificació aprovada, execució pendent | Mostrar identificador i fase exacta | Només executor propietari després dels seus guards. |
| Timeout/ACK perdut | «Resultat pendent de comprovació»; consultar estat per la mateixa clau | No nova clau automàtica que dupliqui R/diners. |
| Fiscal/economia completats, Moodle falla | «Revisió acadèmica» | Reprendre només fase acadèmica; no rollback fictici de factura o refund. |
| Correu pendent/fallit | «Comunicació pendent» | Reintentar la comunicació idempotent; no repetir baixa ni moviment. |

## Acceptació pendent per connectar la pantalla

1. Consulta de factura pròpia, legacy sense mapping, grup/empresa i zero permisos d'edició: cap dada aliena exposada, cap efecte.
2. Factura emesa: cancel·lar diàleg no escriu; confirmar sense proposta o amb rols del client es denega; revocació de rol després de proposta també.
3. Rectificativa sense refund i refund sense nova rectificativa: casos separats, mai missatge «retornat» si no hi ha evidència econòmica.
4. Política/font/preu/receptor canviats entre proposta i confirmació: conflicte i nova revisió. No bypass quan UC-074/#1313 falla tancat.
5. Doble clic, concurrència, ACK perdut i error parcial: una única decisió/execució; la UI mostra la fase real i reprèn amb la mateixa clau.
6. Baixa amb factura i pagament zero: no inferir `NO_FISCAL_EFFECT`. Canvi de curs amb mateixa quantia però diferent prestació: no inferir neutralitat fiscal.
7. I/R/P/G, diverses inscripcions/IDPAG i saldo/crèdit: fonts autoritatives, import exacte, atribució dels membres i cap resta directa a `factures` o `PAGAMENT`.
8. Navegador real, sessió backend, HTTP HMAC i entorns autoritzats: **NO EXECUTAT / AJORNAT**, no cobert per l'eina estàtica d'aquest front.
