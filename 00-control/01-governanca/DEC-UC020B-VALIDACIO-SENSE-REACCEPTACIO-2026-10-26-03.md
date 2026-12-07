# UC020b/UC116 · Validació documental sense una nova acceptació de preu

**ID:** DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03. **Data:** 26/10/2026.
**Estat:** ACORDADA per instrucció expressa de la responsable en aquesta conversa. Implementació en branca; cap autorització de merge, DDL, flags o desplegament.

## Aprovació i regla

La responsable corregeix explícitament: «el titular no ha d'acceptar la nova oferta»; «l'alumne s'inscriu a un curs com sempre i si es denega el descompte se li indica [...] contestarà el correu i diu que no el voldrà fer i després es dona de baixa». També: «els permisos els concedeixo i revoco jo»; l'alta sense IDPAG «és un error»; «justificants: ja es diu la documentació que es necessaria per cada descompte»; «retenció. s'elimia sempre».

1. La revisió manual aprova o denega el descompte. Es calcula/aplica la tarifa que correspon amb les regles existents (AP si hi té dret, altrament ordinària). **No es demana cap nova acceptació de l'alumne**, tampoc un comprovant de consentiment de preu. Es mantenen autenticació, autorització, traça, import servidor, bloqueig mentre manca projecció i recuperació idempotent.
2. La denegació i la seva explicació es comuniquen pel circuit de validació. Si l'alumne posteriorment diu que no vol fer el curs, es tramita la baixa habitual. No es crea una baixa automàtica, no s'esborra la inscripció i no s'inicia cap cobrament automàtic per la validació.
3. La responsable concedeix i revoca els permisos. Els identificadors interns no són opcions de negoci que hagi d'escollir ni s'han de presentar a la UI de validació. No s'assigna un administrador o un grant operatiu des d'aquest canvi de codi.
4. L'alta ha de tenir IDPAG com la inscripció ordinària. Es reutilitza la seqüència canònica persistent de WEB, amb exclusió i idempotència; no MAX+1. IDPAG reservat no equival a pagament ni a permís de cobrament.
5. La documentació acreditativa es recupera de les fonts ja existents, sense inventar una llista nova: `original/web/PaginaDescomptes.php` explica carnet/resolució/etc. per família nombrosa, monoparental, discapacitat i violència de gènere; la revisió continua manual. Imports de tarifes vigents, no un percentatge nou fixat per aquesta decisió.
6. Es manté el termini de tres mesos des de la resolució manual i l'eliminació dels justificants en arribar al termini. «Sempre» elimina la pretensió d'una conservació opcional indefinida. La responsable confirma expressament «Sí, l'últim dia del tercer mes» quan no existeix el dia homòleg: 31 de gener → 30 d'abril, conservant l'hora UTC de la resolució. Una projecció de preu pendent tampoc allarga la conservació; la traça de revisió i d'eliminació permet recuperar el circuit sense conservar el justificant. No s'executa cap purga real en aquesta tasca.

## Decisions i requisits superats

**SUPERADA PER aquesta decisió** l'exigència anterior d'acceptació explícita d'una nova oferta per denegació a la fitxa UC116, al circuit UC020b i als dossiers que la presentaven com a bloqueig. També queda superada l'alta nova amb IDPAG=0 proposada a #973 i els pendents de decisió que demanaven triar aquest comportament. Els informes datats es conserven com a històric; les seves proves acrediten les seves versions, no la regla nova.

La diferència `INSCRIPCIO`/`UC116_DOC` és una integració tècnica a resoldre preservant la procedència, no una decisió funcional que s'hagi de traslladar a la responsable. El consentiment per a altres finalitats, p. ex. mailing, no es modifica. Les incidències amb cobrament/factura ja existents continuen requerint la reconciliació/fiscalitat corresponent; no es fa repricing d'una factura emesa.

## Traçabilitat

Base `main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`; candidat anterior `278fe7bfc1c5c673a645cb395a423537661fca8d`; PR #1317. Codi, proves i evidència de la correcció s'han de versionar conjuntament amb aquest registre. DOCUMENTAT: sí. IMPLEMENTAT/PROVAT: s'acreditarà per commit i execució. VERIFICAT EN ENTORN / DESPLEGAT: no.
