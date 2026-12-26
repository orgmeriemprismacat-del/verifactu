# DEC-INTRA-FACTURA-MANUAL-V10-2026-12-25-01 — Paritat d'interacció factura manual V10

- **ACORDADA expressament per Meriem, 25/12/2026**: revisar la pantalla segons la maqueta acordada, corregir les diferències visuals i funcionals, integrar main, mode transitori i no activar cap flag.
- Font: [Maqueta V10 de factura manual (21/12)](https://chatgpt.com/space/page_6b21c3056378819192b3d41cb96db9d9), HTML SHA-256 `297391ae9e124d67eecc09649e7b45992799cee9d887cbae6ff640f2db210e78`; conserva DEC-INTRA-FACTURA-MANUAL-2026-12-21-02 i DEC-INTRA-DEV-RELEASE-2026-12-25-01.
- Motiu: la ruta tornava a carregar però la pantalla tenia dos títols i selectors d'origen que no reproduïen la cerca i selecció aprovades; els passos només eren visibles per a independent i les previsualitzacions vinculades eren llistes de text.

## Abast implementat

1. Shell existent, un únic títol, contenidor i paleta V10, passos sempre visibles; localitzar l'operació i accés explícit a independent amb retorn a la cerca. Cerca amb accions alineades i encapçalament diferenciat de pendents/històrics. CSS local, responsive, sense modificar el menú.
2. Nom/cognoms/DNI/telèfon/IDPAG/escola conservats; correu exacte amb paràmetres (alumne i responsable GRUP), mateix perímetre FULL de lectura, mateixa selecció completa i filtres de pendents/històrics. No fa LIKE amb el correu. El connector de lectura gestionat fa prepareIndependent() quan el lector tanca el seu propi statement, evitant un segon close() en el següent prepare/disconnect.
3. Controls natius de selecció de cobrament sincronitzats amb el select existent i els seus valors, sense modificar payloads. TPV, transferència, existent i pendent són opcions disponibles segons l'àmbit admès; històric només les opcions autoritzades. 
4. Els passos vinculats reflecteixen selecció, proposta fiscal retornada, correu seleccionat i resultat; historial i controls de recuperació existents. Previsualització vinculada/rectificativa amb destinatari, línies i total retornats pel SIF; no inventar número, QR, PDF o dades. Els passos són indicadors, no permeten saltar validacions.
5. ACL, CSRF, HMAC, lògica fiscal, escriptors, imports, registre de diners, SMTP, configuració, flags i migracions intactes.

## Diferències encara no acreditades / no implementades en aquesta PR

- Cerca positiva per número de factura i referència REGALA, així com USOC/REGAL com a àmbits propis: requereixen resolució i titularitat canònica de l'operació; no s'han creat opcions fictícies ni s'ha reassignat una factura per coincidència. Número de factura, DNI i factura relacionada continuen disponibles al selector rectificatiu.
- La interfície independent conserva data del servei i referència que exigeix el contracte del motor fiscal. La rectificació conserva classificació i accions aprovades UC005; no converteix totes les rectificatives de la maqueta en ordres disponibles. Els quatre modes vinculats s'exposen separadament (transferència i TPV en comptes d'un selector secundari).
- En mode transitori, cap acció bloquejada es converteix en execució; no hi ha simulador nou. PDF definitiu i correu depenen dels receptors i gates reals.
- Alternativa descartada: copiar HTML fictici de la maqueta o eludir gates per obtenir una pantalla visualment idèntica. Es conserva el codi funcional i la font fiscal.

## Evidència

- IMPLEMENTAT (candidat): pàgina, CSS, JS, read model i proves versionades.
- PROVAT sense BD: Node syntax i fixture de navegació, selecció de cobrament i frontera de lectura; PHP 8.5 WASM lint dels dos PHP, prova `manual-invoice-enrollment-search-no-db.php` incloent EMAIL en els dos filtres i el responsable de grup, PASS.
- NO VERIFICAT: render físic al navegador DEV, SQL MySQL real, ACL/HTTP, operacions SIF/SMTP, PDF final i FTP. Cap desplegament ni flag; no és acceptació de DEV/PRE/PROD.
