# DEC-LECTOR-CURS-OWNER-2026-10-16-01 · Propietat única de la reconciliació PAY/SIF

Estat: ACORDADA per petició expressa de la responsable el 16/10/2026: el lector ha de conservar unicitat IDPAG, exclusió TALLER, DecimalAmount i lectures USOC, amb una sola PR responsable. Assignació tècnica materialitzada: **#938 és l'única PR propietària de `sif/src/Repository/LegacyCourseSnapshotRepository.php`**. #933 conserva WEB i documentació UC-106; consumeix aquesta dependència, sense delta del lector.

## Consolidació

Fonts: main `c3480e175eb1b1015c6df021c577022576521187`, #933 `b4ccb0606de33b21b216fe84e86d541c5c132ed4`, #938 `5cef52de619577811d82168d93310b8a4e5d4d36`.

- Base del lector: #938, amb les tres lectures USOC (classificació, afiliació, quote aprovada), rebuig de combinació promocional no aprovada i DecimalAmount.
- Incorporat el NOT EXISTS de #933 contra qualsevol altra inscripció del mateix IDPAG, fins i tot inactiva. No UNIQUE(IDPAG) físic ni canvi dels circuits PACK/GRUP.
- Afegit explícitament `TIPUS_INSC IS NULL OR TIPUS_INSC <> 'T'` al SELECT CURS. El lector de #933 anterior encara no tenia aquesta exclusió PAY/SIF, tot i que WEB sí.
- Traslladats a #938, sense duplicar-los a #933: Uc106PersistentEnrollmentReadTest.php, Uc106UnpaidEnrollmentLookupTest.php i run-uc106-persistent-enrollment-offline.php.
- #933 restaura el lector al blob exacte de main i retira aquests tres fitxers del seu delta. No s'importen les dependències USOC a #933.
- Alternativa descartada: publicar dos lectors diferents en PR concurrents i confiar en una resolució posterior.
- SUPERADA PER aquest acord qualsevol assignació anterior de #933 com a propietària del lector. Històric de proves conservat als dossiers amb el seu SHA.

## Verificació

Node CLI `sif/tests/uc019-uc106-reader-contract.cjs`: PASS estructural de les quatre garanties.
Predicat SQL extret del lector reconciliat: 8/8 PASS en SQLite en memòria (CURS únic, germà actiu/inactiu, TALLER 0/M, CURS M, USOC únic/ambigu). No és prova MySQL ni execució de les classes PHP USOC.
PHP no disponible aquí: lint, proves PHP traslladades i runners USOC NO REEXECUTATS; MySQL, HTTP, SMTP, Redsys i E2E pendents.

## Integració i límits

DOCUMENTAT/IMPLEMENTAT en #938; verificació estructural i predicat sintètic executats. Cap merge, migració, flags ni desplegament. #938 continua DRAFT/NO-GO funcional pels bloquejos propis d'UC-019 i dependències WEB.
Abans de fusionar qualsevol d'aquestes PR, contrastar el delta del lector: #938 és el propietari; #933 no ha de reintroduir-ne una variant. No donar per integrada aquesta decisió fins que sigui a main. Les lectures USOC existents es preserven; no s'aprova cap política fiscal nova.
