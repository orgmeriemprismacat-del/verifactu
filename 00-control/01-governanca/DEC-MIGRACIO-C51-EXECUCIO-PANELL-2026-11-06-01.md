# Execució C51 amb selector PHP del panell i CLI

**ID:** DEC-MIGRACIO-C51-EXECUCIO-PANELL-2026-11-06-01. **Data:** 06/11/2026. **Estat:** ACORDADA pel que fa a la interfície sol·licitada; implementació tècnica en revisió a #1410, no integrada a main ni desplegada.

**Aprovació i font:** la responsable indica en aquest encàrrec «genera la migracio per poder executar amb cli, desde phpmyadmin i per php». Prèviament acredita que el panell selecciona un fitxer PHP sense arguments ni stdout; aporta el diagnòstic C51_PANEL_CAPABILITIES_R2: PHP CLI 8.4.27, PDO MySQL, mbstring, Phar, ZIP, proc_open i Python 3.11.2; PyMySQL absent. No es demanen credencials pel xat ni una nova aprovació general dels set objectes SIF ja acordats.

**Problema:** la guia de transport completa requeria ordres manuals Bash i client mysql per al pas de permisos INTRA, inadequats per al selector descrit. El PHP de laboratori sense PDO tampoc correspon al PHP operatiu del hosting. Aquella guia es conserva com a antecedent; per a aquest selector el procediment nou la complementa i substitueix només la manera d’invocar-la.

**Regla i abast:** complement privat d’invocació. El selector inicia PHP CLI; PHP inicia internament Bash i Python, amb stdout/stderr i resultat JSON privats. No requereix SSH ni executar manualment cap .sh. No és una implementació exclusivament PHP: Bash executable és un requisit explícit i comprovat per 00-inici.php. La distribució inclou PyMySQL 1.1.2 amb SHA i llicència. No altera el runtime congelat 1ab5b6493a00a7bcecf24f4ee03998f1e399c534, perfil current91-c51, les 149 fonts SQL SIF, MigrationRunner ni UC011.

**Reutilització:** font sense BD verificada amb el mode existent SOURCE_BINDINGS_VERIFIED_ONLY del postflight UC011, que retorna abans de PDO, més readSources per als 33 documentals. Es conserva intacte l’assaig LAB que prohibeix carregar PDO. Els scripts estructurals, còpies, actualitzacions, reconciliació IDPAG, generador de permisos, importador UC011, projecció documental i postflight continuen sent els canònics. El pont PDO de permisos executa els mateixos bytes ROLLBACK/COMMIT, comprovant SHA, BD/UUID, engines, visibilitat de triggers i transaccions; no inventa grants ni usuaris.

**Proteccions:** preflight abans d’aplicar, gates d’escriptura, revisió del pla concret dels set objectes, hashes dels plans, lots limitats amb represa i replay UC011. Les invocacions tenen un journal tècnic privat; mai substitueix ni modifica el ledger de migracions. Una execució indeterminada bloqueja la següent; no s’afegeix cap reset o reparació automàtica. Tercer estat divergent en REVIEW; no hi ha SQL sobre destins reals per l’agent, activació, desplegament ni merge.

**Alternatives:** no exigir SSH o ordres manuals que la responsable no pot executar; no convertir transformacions complexes en SQL genèric ni crear un ledger paral·lel; no relaxar guards o modificar la càpsula immutable per adaptar-la al hosting.

**Traçabilitat:** scripts/migration/c51-panel/, GUIA-MIGRACIO-C51-PANELL-2026-11-06.md i dossier de proves del mateix dia. Dependències: #1410 i runtime qualificat; UC011 #870 conserva el propietari; suplement del gestor d’accessos INTRA separat; acord DEC-MIGRACIO-SIF-DEV-SUBSTITUCIONS-ACOTADES-2026-11-06-01 vigent.

**Estat independent:** DOCUMENTAT i IMPLEMENTAT en aquesta continuació; PROVAT localment amb set proves sintètiques, PHP 8.4.27 i un MySQL 8.0.40 descartable. VERIFICAT només per a l’abast detallat al dossier. DESPLEGAT: no. Dades reals migrades: no acreditat. Cap canvi de criteri fiscal.

**Punts oberts d’aplicació:** connexions i permisos reals, Bash al hosting, modes de sessió exigits, escriptors aturats, plans i permís específic del destí, capacitat/temps del panell i postflights amb exports actuals. L’informe local no els converteix en PASS.
