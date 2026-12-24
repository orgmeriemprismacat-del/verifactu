<?php
require __DIR__.'/../app/IntranetTpvCsvReader.php';
$p = tempnam(sys_get_temp_dir(), 'tpv');
try {
 $h = fopen($p, 'wb');
 fputcsv($h, ['Fecha','Hora','Nº de terminal','Tipo operación','Número de pedido','Resultado operación y código','Importe','Moneda','Importe Euros','Titular','Descripción','Importe devuelto'], ';', '"', '');
 foreach ([['24/12/2026','11:01:14', '', 'Autorización','000123','Autorizada','12,34','','12.34','X1234567L','Curs; prova','0'],['31/02/2026','25:01:14','','Devolución','000123','Autorizada','12','','12','G12345678','Prova','0'],['24/12/2026','11:01:14','','Autorización','000124','Denegada','12','','12','G12345678','Prova','0']] as $row) fputcsv($h,$row,';','"','');
 fclose($h);
 $r = IntranetTpvCsvReader::read($p)['rows'];
 if (count($r)!==3 || $r[0]['status']!=='PARSED' || $r[0]['time']!=='11:01:14' || !in_array('INVALID_TIME',$r[1]['reasons'],true) || $r[0]['order']!=='000123' || $r[0]['eur_cents']!==1234 || $r[0]['concept']!=='Curs; prova' || $r[1]['status']!=='REVIEW' || !in_array('INVALID_DATE',$r[1]['reasons'],true) || $r[2]['status']!=='IGNORED') throw new RuntimeException('Test fallit');
 $header = IntranetTpvCsvReader::read($p)['header'];
 [$header[0], $header[1]] = [$header[1], $header[0]];
 file_put_contents($p, implode(';', $header)."\n");
 try { IntranetTpvCsvReader::read($p); throw new RuntimeException('Capçalera incorrecta acceptada'); }
 catch (InvalidArgumentException $e) { if ($e->getMessage() !== 'Capçalera CSV inesperada.') throw $e; }
 echo "OK: 3 registres de prova\n";
} finally { unlink($p); }
