# Intranet completa amb els canvis de VeriFactu integrats

**ID:** DEC-INTRANET-CODI-COMPLET-2026-10-14-01  
**Data:** 14/10/2026 (Europe/Madrid; 13/10/2026 UTC).  
**Estat de decisió:** ACORDADA; ratificada expressament el 07/12/2026 en la revisió de la PR #843.  
**Aprovació:** Meriem, responsable del projecte, instrucció explícita en la conversa de revisió de la intranet: «intranet ha de contenir tot el codi d'intranet pero amb els canvis de verifactu aplicats.»  
**Abast:** codi i documentació de la intranet principal de gestió; criteri transversal per a les UC que la consumeixen.

## Problema i decisió

La documentació definia `intranet/` com una carpeta de codi només modificat o nou. Això permetia confondre un conjunt de deltes amb el resultat final del traspàs.

**`intranet/` ha de contenir tot el codi necessari de la intranet principal, amb els canvis de VeriFactu integrats.** Inclou el codi existent que es conserva sense canvis, les adaptacions i els components nous, amb les dependències pròpies necessàries perquè l'aplicació funcioni.

La regla anterior «només codi desenvolupat/modificat» de la intranet queda **SUPERADA PER DEC-INTRANET-CODI-COMPLET-2026-10-14-01**. Aquesta substitució afecta la definició del destí final; manté la revisió de cada incorporació i la traçabilitat dels lots.

## Regles del traspàs

- Integrar pàgines, entrada i sessió, menús, gestió acadèmica, AJAX, classes, JavaScript, CSS, recursos estàtics i configuracions plantilla necessaris per cobrir la intranet completa.
- Contrastar les fonts existents, incloses `codi-drive/intranet-actual/`, les adaptacions de `codi-drive/intranet-nova-canvis-verifactu/`, `original/` i les PR pertinents. Triar i revisar la versió aplicable de cada peça; la ubicació o el nom d'un fitxer no acredita que sigui la versió definitiva.
- Conservar la funcionalitat vigent que no canvia amb VeriFactu. Quan un flux es modifica, integrar-ne la substitució completa, amb pantalla, consumidors, servidor i contracte SIF coherents.
- Mantenir la lògica fiscal central a `sif/`; `intranet/` conté les pantalles i els adaptadors que la consumeixen. No restaurar escriptures fiscals legacy substituïdes pel SIF per completar una dependència.
- `original/` continua immutable i `codi-drive/` continua com a referència. L'objectiu final és executar la intranet des del seu codi integrat, sense dependre d'aquestes carpetes com a arrel de codi en temps d'execució.
- Identificar origen, destí, versió, diferències, dependències, proves i estat per a cada lot. El codi conservat també necessita revisió d'entorn, permisos, URLs i dependències.
- Els portals `intranet-tutor/` i `intranet-alumne/` mantenen els destins acordats. Aquesta decisió tracta la intranet principal.
- «Tot el codi» no converteix secrets, dades reals, fitxers generats, còpies obsoletes o eines temporals en fonts desplegables.

**Exemple:** un menú o una pàgina acadèmica que no requereix canvis fiscals forma part del destí final si és necessària per a la intranet. Un endpoint de facturació substituït ha de quedar resolt amb el flux VeriFactu corresponent, no reactivat des d'una còpia antiga.

**Alternatives descartades:** mantenir permanentment només un conjunt de pegats a `intranet/`; copiar una carpeta antiga en bloc i considerar-la validada sense contrastar-ne les adaptacions.

## Estat real i criteri de completitud

El tall històric de referència de la decisió original és `main` a `55f03f318cc959b5e6a3baf0ddfbee8c8141be9d`. La reconciliació documental del 07/12/2026 parteix de `main` a `596adf51808ac3d6af894368988190d54653233a` i preserva els canvis posteriors. Base actualitzada després de la incorporació de noves decisions a `88d2ea7a5036c63f61b5c123862232e7dc3e31ac`. No revalida el traspàs executable. El [README de la intranet](../../intranet/README.md) continua identificant la migració com a parcial i conserva les evidències i els pendents dels lots anteriors.

| Dimensió | Estat d'aquesta decisió |
| --- | --- |
| DOCUMENTAT | Contracte, registre, README i protocol alineats en el mateix canvi documental |
| IMPLEMENTAT | Traspàs complet pendent; aquesta decisió no incorpora codi executable |
| PROVAT | Cap prova funcional nova ni E2E executada en aquest canvi documental |
| VERIFICAT | Abast documental contrastat amb el tall indicat; no certifica la intranet completa |
| DESPLEGAT | Cap desplegament ni activació derivats d'aquesta decisió |

Per donar el traspàs per complet cal inventariar totes les funcions i dependències, resoldre cada peça com a conservada, adaptada o substituïda amb traça, completar les proves corresponents i actualitzar els dossiers afectats. L'absència d'un fitxer al mateix camí no prova per si sola una funció perduda: cal contrastar-ne la substitució.

La prioritat inicial WEB–PAY–SIF continua segons la [matriu P1](../05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md). La resta de la intranet forma part de l'objectiu final, encara que es lliuri després. Aquesta decisió no altera esquemes de BD, regles fiscals ni flags.

## Traçabilitat

- [Registre canònic](registre-decisions.md) i [protocol de decisions](PROTOCOL-DECISIONS-2026-10-11.md).
- [Instruccions del repositori](../../AGENTS.md), [README general](../../README.md) i [README de la intranet](../../intranet/README.md).
- [Protocol per UC, regla de destinació](../04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md).
- [PR #843](https://github.com/orgmeriemprismacat-del/verifactu/pull/843): decisió original i reconciliació documental del 07/12/2026; historial Git del present document.
