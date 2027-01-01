# Segon pla WEB PROD: previsualització i futur executor documental independent

Pla de Meriem verificat: `plan.json` SHA-256
`908d6e44a3447f95c948c883db86f5edb31de733ba93bd0430318913ae64aea1`.
118.986 matrícules examinades i 118.137 candidates (683 document no
classificable, 55 identitat DEV divergent, 111 absents a DEV). 238 lots
de matrícula; els 63 lots de projecció no són executables en aquest motor.
No s'apliquen domicili, model USOC, ni cap vinculació, cotització, notificació,
pagament o factura. 1.165 canvis històrics presents i coincidents no es copien;
22 projeccions requereixen prova original. No es copia cap UUID DEV.

## Preparar el preview a PAY PROD

1. A `htdocs/private/migration/tools/` de PAY PROD pujar en FTP binari només
   `web-prod-phase2-execute-cron.php` i `web-prod-phase2-execute.local.example.php`.
   Duplicar aquest darrer com a `web-prod-phase2-execute.local.php` amb mode
   `preview`, permisos 0600. No crear cap permís d'aplicació.
2. De PAY DEV copiar a la mateixa ruta privada de PAY PROD, preservant els bytes:
   `htdocs/private/migration-data/web-prod-phase2/web-prod-phase2-20270101-01/`
   amb `plan.json` i els 238 fitxers `doc-000000.json` fins `doc-000237.json`.
   No cal copiar els 63 `projection-*.json`, el `state.json` ni el report DEV.
   Els directoris privats han de tenir permisos 0700.
3. Reutilitza només els perfils GESTIO i WEB de
   `htdocs/private/migration/produccio/config.php` (0600) de PAY PROD.
   No obre SIF ni canvia el seu motor/config/estat. Si el compte WEB difereix
   del lector observat, cal recuperar la identitat **original** privada del
   primer informe (schema, server UUID, account) i verificar-la contra el pin
   del pla, no inventar un pin. El servidor i esquema del writer han de coincidir.
4. Cron CLI sense arguments cada minut:
   `htdocs/private/migration/tools/web-prod-phase2-execute-cron.php`.
   Previsualitza amb transaccions de només lectura, revalidant totes les files
   de GESTIO, les propietats i les dades originals a WEB, els valors nous i
   els checksums. No fa DML. Pot coexistir amb la migració SIF; si hi ha drift,
   es bloqueja en lloc de replanificar automàticament.
5. Resultats: `htdocs/private/migration-data/web-prod-phase2/web-prod-phase2-20270101-01/execution/report.json`
   i, quan FINISHED, `preview.json`. Enviar tots dos per revisió. Parar només
   aquest cron. No passar a apply sense autorització explícita.

## Aplicació futura (NO AUTORITZADA ara)

L'executor conté una ruta d'aplicació separada que exigeix un preview complet
lligat al codi i identitats, autorització privada explícita amb hash del pla i
del preview i caducitat, comprovant l'empremta del rebut de còpia, tall de
writers i SIF quiescent. No activar flags. Revalida cada pàgina en transacció
WEB, amb bloqueig de files i el mateix lock nominal WEB del motor SIF, sense
tocar-ne el progrés. Actualitza exclusivament `TIPUS_DOCUMENT` i
`PAIS_EMISSOR_DOCUMENT`; `antibug=antibug` conserva la marca original i
una relectura completa comprova que no hi ha cap canvi lateral. SQL warnings
o qualsevol canvi inesperat fan rollback. Reintents d'una pàgina ja confirmada
no repeteixen updates: els valors finals exactes es reconeixen com PRESENT.
No s'ha creat cap permís ni executat l'aplicació real. Validació MySQL/hosting
pendent; el preview és el primer control operatiu.

## Incidència de l'últim lot, 01/01/2027

El preview real va verificar 237/238 lots (118.500 files, 117.810
candidates) i es va aturar al lot `doc-000237.json` amb
`WEB2_ORIGINAL_OR_OWNER_DRIFT`. Cap escriptura. Estat exacte
`preview-state.json` SHA-256
`28373d5b3cd553b19a5ad548157d99a3bc94074ca720b6a957d25af38c6bd957`.
No esborrar-lo, canviar-ne l'empremta o forçar el cursor.

Pujar únicament `tools/web-prod-phase2-last-page-diagnostic.php` a
`htdocs/private/migration/tools/` de PAY PROD. Parar només el cron WEB
d'execució/preview mentre s'inspecciona. Executar el diagnòstic una vegada,
PHP CLI sense arguments. Reutilitza la configuració existent en mode preview,
el pla i el lot segellats, transaccions de només lectura, el binding original
i el lock del preview. No modifica ni substitueix l'executor ni el seu estat.
Resultat:
`htdocs/private/migration-data/web-prod-phase2/web-prod-phase2-20270101-01/execution/last-page-diagnostic.json`.
Envia aquest informe privat. Separa els candidats amb divergència dels casos
ja exclosos, els hashes de propietat i les columnes originals divergents, sense
exportar valors personals. NO_GO: no reclassifica candidats ni autoritza DML.

## Represa amb quarantena exacta

Diagnòstic real `last-page-diagnostic.json` SHA-256
`f544376280161639d08c984482b83da3fd51a0ee2c9b7fd457aaf8219659801f`.
El lot original de 486 files és íntegre a GESTIO; 325 candidates coincideixen,
159 ja exclosos coincideixen, 2 candidates han divergit a WEB PROD (ID 125548:
IDPAG i antibug; ID 125549: INSC CURS i antibug). El claim original de totes
dues continua acreditat. No revertir els seus canvis ni alterar el claim.
Només aquestes dues queden en quarantena; 118.135 candidates elegibles
en lloc de 118.137. Les 849 excepcions inicials i les projeccions segueixen fora.

1. Deixar aturat l'executor WEB original. Pujar únicament
   `tools/web-prod-phase2-recovery-cron.php` a PAY PROD. No substituir ni
   modificar l'executor original, la configuració, el pla, l'estat o el
   diagnòstic. El motor SIF continua independent.
2. Executar el fitxer nou una vegada, CLI sense arguments. La configuració
   existent ha de continuar amb mode preview. Per defecte el motor nou és
   només de lectura; no cal cap configuració nova. Reutilitza el prefix
   de 237 lots verificats i revalida el darrer lot amb les dues exclusions
   explícites. Si apareix una divergència en un altre candidat, bloqueja.
3. Resultat:
   `htdocs/private/migration-data/web-prod-phase2/web-prod-phase2-20270101-01/execution/recovery/report.json`
   i `preview.json`. Enviar tots dos quan FINISHED. És un rebut nou, no
   una escriptura ni una autorització. No s'ha de canviar el mode a apply.

El futur apply de la recuperació és un cursor independent des de 0, amb
revalidació de les 238 pàgines, el mateix lock WEB de producció, transaccions
i readback complet. El prefix només acredita l'observació, no aplicació.
Es prohibeix qualsevol UPDATE sobre els dos IDs en quarantena, fins i tot si
els valors coincideixen després. La resta de discrepàncies no s'ometen.
Requereix un nou fitxer privat de mode, permís traçable amb l'empremta del
rebut, scope de recuperació, tall de writers, SIF quiescent i comprovació
del rebut de còpia. Cap permís creat. Proves de contracte local; MySQL i
l'aplicació real pendents.
