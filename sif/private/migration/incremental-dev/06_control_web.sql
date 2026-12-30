SELECT i.ID FROM web_dev.inscripcions i LEFT JOIN web_dev.cursos c ON c.`ANY`=i.`ANY` AND c.MES=i.MES AND c.CURS=i.CURS
GROUP BY i.ID HAVING COUNT(c.id_Curs)<>1;
SELECT f.SIF_UUID_FACTURA FROM web_dev.fact_rels f GROUP BY f.SIF_UUID_FACTURA HAVING COUNT(*)<>1;
SELECT i.ID FROM web_dev.inscripcions i JOIN web_dev.course_enrollment_pricing_snapshot s ON i.ID=s.ID_INSC
WHERE i.IDPAG<>s.IDPAG OR s.BASE_AMOUNT-s.DISCOUNT_AMOUNT<>s.NET_AMOUNT OR s.NET_AMOUNT<>i.A_PAGAR;
SELECT i.ID FROM web_dev.inscripcions i JOIN web_dev.usoc_affiliate_enrollment_price_snapshot s ON i.ID=s.ID_INSC
WHERE i.IDPAG<>s.IDPAG OR s.BASE_AMOUNT-s.DISCOUNT_AMOUNT<>s.NET_AMOUNT OR s.NET_AMOUNT<>i.A_PAGAR;
SELECT IDPAG FROM web_dev.respGrups WHERE IDPAG>0 GROUP BY IDPAG HAVING COUNT(*)>1;
SELECT s.LAST_IDPAG,m.maxim FROM web_dev.idpag_sequence s CROSS JOIN (SELECT MAX(IDPAG) maxim FROM web_dev.inscripcions) m WHERE s.LAST_IDPAG<m.maxim;
