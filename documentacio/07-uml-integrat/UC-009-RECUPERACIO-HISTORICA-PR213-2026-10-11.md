# UC-009: recuperació documental de PR històrica #213 (11/10/2026)

Aquests 16 fitxers són còpies exactes (Git blobs originals) de l'auditoria AEAT UC-009 de 08/10/2026 (#213). **Les referències a CI, ACCEPTACIÓ, PASS, PRE i PRODUCCIÓ són històriques i no acrediten l'estat actual** de `main` el 11/10 ni cap enviament real al servei de l'AEAT. Abans d'autoritzar cap desplegament, cal comprovar l'entorn, el certificat AEAT, la cadena fiscal, RELEASE_ID, la migració, el transport i els tests amb MySQL i el worker real.

La PR #313 porta una reconciliació posterior de RELEASE_ID, ledger i worker, però l'arbre de #213 només conserva **6 SHA idèntics a #313 de 45 fitxers**. Per tant #213 i #313 romanen obertes en DRAFT fins separar els deltes funcionals i les migracions amb seguretat. Aquest paquet només incorpora Markdown, mai PHP/SQL, secrets o operació real.
