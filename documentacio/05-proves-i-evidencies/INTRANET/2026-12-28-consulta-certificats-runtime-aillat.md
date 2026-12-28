# Consulta certificats · regressió de resolució GTAF i proves aïllades

28/12/2026 · AL-007 / AL-026 · continuació #2495, integrada a main 3277fdd463929f2b0376a38c767b5fcd071368c1.

## Implementació
La plantilla original instanciava Date(DATA_RESOL) de manera incondicional, però la columna és nullable a curs i jornades. Activitats amb FISS o sense reconeixement GTAF podien fallar tot i matrícula elegible. Ara la data només es construeix quan s'imprimeix el GTAF (APROFITAMENT omet aquesta menció, com abans). Si GTAF s'ha d'imprimir, data vàlida i curs escolar complet són necessaris; no s'inventa cap resolució. Textos i formats amb dades vàlides, ACL, flags, connexions i OBS CERT intactes.

## Evidència
- 81 contractes estàtics Node, 0 FAIL, i async-race PASS sobre main revisat.
- CI #2495: lint global interromput per error sintàctic a intranet/cli/preflight-dev-login-only.php:168; channel-scope aturat per web/tests/pagament_grup_automatic_error_codes_test.php absent; UC019 offline aturat per web/inc/LegacyPaymentToken.php absent; boundary falla en UC058. No són fitxers modificats per #2495. No es modifica l'abast dels altres circuits.
- Workflow intranet-academic-certificates separat: PHP lint, proves pures i runtime Dompdf, MySQL 8.4 efímer amb definicions originals MyISAM de WEB i identitats fictícies. Usa ConnexioWeb i LegacyConnexioWeb amb comptes de lectura i escriptura de prova separats, SELECT via vista al mateix registre físic, UPDATE limitat a OBS CERT. Prova curs actiu/final, jornada futura/final, solapament de claus, dret REGAL no provat, DNI aliè, reconeixement amb i sense data, formats originals i CAS davant canvi documental. Execució en CI pendent en obrir PR; no representa DEV.
- PHP CLI/MySQL local no disponibles; no es declara passada una prova no executada.
- NV: DEV autenticat, grants físics DEV, contrast PDF visual i descàrrega OBS CERT real. No GO operatiu; cap flag activat, cap desplegament ni dades reals tocades.
