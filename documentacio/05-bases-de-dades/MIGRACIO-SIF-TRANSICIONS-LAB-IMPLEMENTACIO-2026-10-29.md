# SIF: qualificació de les transicions de governança en laboratori

**Continuació17 de #1410.**
[Acord exprés i excepció limitada](../../00-control/01-governanca/EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17.md)
després de `c6bb6020`; conserva la
[proposta amb fonts, SHA, vectors i límits de represa](MIGRACIO-SIF-PROPOSTA-TRANSICIONS-TRIGGERS-2026-10-29.md).
Cap aplicació real, circuit fiscal, activació, desplegament o merge.

## Contracte i coordinació amb el que ja existeix

| Existent | Canvi d’aquest tram | Justificació i límit |
| --- | --- | --- |
| MigrationRunner, lock, ledger, inventari146/baseline58 | Ampliació delimitada1–20 amb autorització lab-only per sobre de14 | Cap executor/ledger alternatiu; revalidació i registre original només després de totes les postcondicions. |
| Guard UC010 del prefix14 | Procedència canònica dels cossos15/16/18, trigger19 i cas nul20 | Un successor legítim substitueix el contracte anterior només en l’estat registrat o vector parcial admès del primer pendent. |
| Guard additiu | Crear/verificar l’estructura exacta de `sif_seed_migration` al17 | No executar seeds, llegir-ne contingut fiscal ni fabricar registres d’aplicació. |
| Revisió privada de pla/context/fonts | Nova revisió amb codi i abast20 | Un pla antic del14 no autoritza ampliar selecció o substituir triggers. |
| Assaig històric anterior | Increment sobre el clon acreditat, amb nova revisió | Preservar dades carregades, claims i registres antics; no és una importació fiscal UC011. |

Els DROP autoritzats només són dels cinc noms i transicions15/16/18.
Crear objectes inicialment absents i el cas nul20 no permeten DROP.
No DROP CHECK/TABLE/TRUNCATE ni cap SQL a DEV/producció. Per sobre de14,
el CLI i l’API han de rebutjar el destí DEV abans de qualsevol connexió o
consulta. El named lock només serialitza runners; no prova quiescència de
l’aplicació. Els assajos fan servir MySQL sense xarxa i sockets controlats.

## Represa i comprovacions

Només vectors prefixats dels fragments originals del primer pendent.
Un cos futur prematur, predecessor divergent, col·lisió de nom, ordre/context
diferent, metadades no acreditades o progrés no contigu queda en revisió.
Cada parella DROP/CREATE té una finestra no atòmica: si queda absent un
predecessor registrat, conservar el laboratori i aturar la represa, sense
reparació manual del ledger ni nou mecanisme d’intent durable.

Un CREATE complet abans de registrar el fitxer pot reprendre després de
provar tots els efectes. El20 exigeix governança buida, singleton inicial,
predicat d’UPDATE sense candidats i trigger exacte ja vigent; cap UPDATE.
El17 crea una taula de control buida si falta; cap seed s’aplica o s’adopta.
Les variants1–14 i el mode ordinari conserven els seus contractes separats.

## Resultats i límits

[Evidència pública actual amb SHA i límits](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-prefix20-transicions-lab.json).

- Guard:156 proves pures,158 regressions del primer bloc i26 casos natius
  del prefix14/228 comprovacions correctes. Additius:66 casos natius/928
  comprovacions i26 pures;20 casos nous del ledger de seeds, sense fabricar-ne files.
- Runner/CLI:82 casos purs,13 regressions del planner i quatre lints.
  Lints per component:4 governança +3 additius +4 runner (sis fitxers de producció).
- Assaig canònic20 final: una prova, tres laboratoris nous i45 comprovacions
  natives,280,189s.95 definicions/307 CREATE-ALTER per laboratori i58 registres
  originals restaurats fidelment;20 registres naturals, total78. Represa amb
  el mateix binding després dels CREATE15/16; replay0. Sis DROP només dels
  cinc noms autoritzats. L’assaig de fallada executa un DROP autoritzat i deixa
  absent el predecessor, en revisió i ledger72 sense avançar. Cos futur
  prematur rebutjat amb ledger58; CLI20/21 i bloqueig DEV abans de connectar correctes.
- Increment real sobre la còpia acreditada del tall16: una prova506,468s,
  ledger72→78 amb sis registres només del runner. Totes les72 files prèvies
  del ledger, inclosos timestamps,205.344 files originals amb totes les columnes carregades,
  63.977 claims tècnics, singleton i comptadors carregats preservats.
  Dotze grups d’identitat a zero abans/després, wrapper de lectura sense
  escriptures, replay0 registres/0 DROP. La baseline72 queda consumida; no
  es torna a fabricar ni es repeteix aquell assaig com si fos una còpia nova.
- Regressió canònica14 amb el codi final:83,640s,58→72, interrupció/represa,
  replay/CLI correctes, límit no qualificat21. És una prova diferent del20.
- Python focal:17 proves de preparació,19 del pla de taules i12 de matriu,
  totes correctes. Preparació completa offline3.075 candidates/60 lots/37
  destins,40 pins runtime i13 contractes revalidats; payloads byte-idèntics
  als ja assajats, sense connexions.

No s’ha repetit la suite completa430 com a suite final verda: conserva el
resultat/versionat del tall16. Els intents additius amb error d’oracle de
fixture, precisió DATETIME i límit de clau MyISAM es conserven com a fallits;
només corregides les fixtures, guard sense canvis. El primer assaig20/guard500
queda històric: el resultat final utilitza070 després de restringir també
l’API de fragments executables al primer pendent, mantenint els previews futurs.

El tram no resol els68 fitxers posteriors, la semàntica de dades divergents,
els exports actuals, els permisos/cutovers INTRA o la importació/custòdia
UC011 #870. L’assaig històric cobreix tres taules poblades, no totes les95
amb dades ni els triggers del dump. Fonts personals i fingerprints privats
romanen fora de Git. El conjunt continua NO-GO per a aplicació integral.
