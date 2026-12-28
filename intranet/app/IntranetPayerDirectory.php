<?php
declare(strict_types=1);
require_once __DIR__.'/ManualInvoiceEntitySnapshot.php';

/** Private INTRANET provider. No HTTP entry point or access to the fiscal ledger. */
final class IntranetPayerDirectory
{
    public const SQL="SELECT e.ID AS entity,e.ID_RESP AS responsible,e.CIF AS nif,e.RAO AS company,e.ADRECA AS address,
                e.CP AS zip,e.POBLACIO AS city,r.NOM AS name,r.COGNOMS AS surname,r.CORREU AS email,r.DATAI AS valid_from,r.DATAF AS valid_until
             FROM entitats e JOIN entitats_resp r ON r.ID_RESP=e.ID_RESP
             WHERE r.DATAI<=CURRENT_TIMESTAMP AND (r.DATAF IS NULL OR r.DATAF>=CURRENT_TIMESTAMP)
            ";

    public static function revision(array $row): string
    {
        return hash('sha256',json_encode(array_map(static fn($v)=>(string)$v,$row),JSON_THROW_ON_ERROR));
    }

    public const FISCAL_EDIT_MESSAGE = 'Les dades fiscals d’aquesta entitat s’han de modificar a Alumnes → Generar i editar entitats.';

    public static function fiscalEditBlocked(array $current,array $profile,bool $hasFiscal): bool
    {
        if (!$hasFiscal) return false;
        foreach (['nif','address','zip','city'] as $field) {
            if ((string)$current[$field] !== $profile[$field]) return true;
        }
        return false;
    }

    public function __construct(private PDO $db,private Closure $authorize,private ?Closure $allocate=null) {}

    public function canCreate(): bool
    {
        return $this->allocate!==null;
    }

    private function query(string $sql,array $args=[]): PDOStatement
    {
        $q=$this->db->prepare($sql);
        if (!$q || !$q->execute($args)) throw new RuntimeException('Directory unavailable');
        return $q;
    }

    private static function check(bool $ok): void
    {
        if (!$ok) throw new DomainException('Directory review');
    }

    private function current(int $id): array
    {
        $rows=$this->query(self::SQL.' AND e.ID=? LIMIT 2 FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
        self::check(count($rows)===1);
        return $rows[0];
    }

    /** Reuse the canonical entity owner validation, including NIF/CP and
     * the Spanish legacy schema boundary. No foreign identifier is truncated. */
    public static function newEntityProfile(array $profile):array
    {
        $normalized=ManualInvoiceEntitySnapshot::input([
            'billing'=>['name'=>$profile['company'],'nif'=>$profile['nif'],'address'=>$profile['address'],
                'cp'=>$profile['zip'],'city'=>$profile['city'],'province'=>$profile['province']??'',
                'country'=>$profile['country']??'','id_type'=>'NIF','id_country'=>''],
            'contact'=>['name'=>$profile['name'],'surname'=>$profile['surname'],'email'=>$profile['email']]
        ]);
        $b=$normalized['billing'];
        return array_replace($profile,['company'=>$b['name'],'nif'=>$b['nif'],'address'=>$b['address'],
            'zip'=>$b['cp'],'city'=>$b['city'],'province'=>$b['province'],'country'=>$b['country']],$normalized['contact']);
    }

    private function assertScope(string $key,array $job,array $profile):void
    {
        $db=$this->db;
        self::check(getenv('SIF_ENV')==='development' && getenv('INTRA_PAYER_DIRECTORY_WRITE_DEV')==='1'
            && !$db->inTransaction() && $db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            && $db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'
            && ($profile['sync']??null)===true && ($job['request_key']??null)===$key
            && preg_match('/^[a-f0-9]{32}$/D',$key)===1 && trim($job['actor']??'')!==''
            && (int)($job['enrollment_id']??0)>0 && (int)($job['idpag']??0)>0 && !empty($job['authorization_uuid']));
    }

    private static function digest(array $job,array $profile):string
    {
        ksort($profile);
        return hash('sha256',json_encode([$job['actor'],$job['authorization_uuid'],(int)$job['enrollment_id'],
            (int)$job['idpag'],$profile],JSON_THROW_ON_ERROR));
    }

    /** Independent immutable receipt recovery; no write, no new allocation,
     * no inference from the current mutable entity card. */
    public function confirmedReceipt(string $key,array $job,array $profile):?string
    {
        $this->assertScope($key,$job,$profile);
        ksort($profile);
        $db=$this->db;
        self::check((int)$this->query("SELECT GET_LOCK('prisma_intra_manual_entity_writer',10)")->fetchColumn()===1);
        try {
            self::check($db->beginTransaction());
            try {
                self::check(($this->authorize)($db,$job,$profile)===true&&$db->inTransaction());
                $storage=$this->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
                    AND table_schema='intra_dev' AND ENGINE='InnoDB'
                    AND table_name IN ('entitats','entitats_resp','intra_payer_directory_receipt','intra_manual_invoice_entity_fiscal')")->fetchColumn();
                self::check((int)$storage===4);
                $previous=$this->query('SELECT digest FROM intra_payer_directory_receipt WHERE request_key=?',[$key])->fetchColumn();
                if ($previous===false) return null;
                self::check(is_string($previous)&&hash_equals($previous,self::digest($job,$profile)));
                return $key;
            } finally { if ($db->inTransaction()) $db->rollBack(); }
        } finally { $this->query("SELECT RELEASE_LOCK('prisma_intra_manual_entity_writer')"); }
    }

    public function __invoke(string $key,array $job,array $profile): string
    {
        $this->assertScope($key,$job,$profile);
        ksort($profile);
        $db=$this->db;
        foreach (['entity','responsible'] as $k) {
            self::check(is_string($profile[$k]??null) && ($profile[$k]===''||preg_match('/^[1-9][0-9]{0,9}$/D',$profile[$k])===1));
        }
        $fields=['company','nif','address','zip','city','name','surname','email'];
        foreach ($fields as $k) {
            self::check(is_string($profile[$k]??null)&&trim($profile[$k])!==''&&!preg_match('/[[:cntrl:]<>]/u',$profile[$k]));
        }
        self::check(filter_var($profile['email'],FILTER_VALIDATE_EMAIL)!==false);
        $digest=self::digest($job,$profile);
        // Serialize with the manual invoice entity writer before opening a transaction.
        self::check((int)$this->query("SELECT GET_LOCK('prisma_intra_manual_entity_writer',10)")->fetchColumn()===1);
        try {
        // Preserve transactional isolation for directory updates and responsible allocation.
        self::check($db->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE')!==false);
        self::check($db->beginTransaction());
        try {
            self::check(($this->authorize)($db,$job,$profile)===true && $db->inTransaction());
            $storage=$this->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
                AND table_schema='intra_dev' AND ENGINE='InnoDB'
                AND table_name IN ('entitats','entitats_resp','intra_payer_directory_receipt','intra_manual_invoice_entity_fiscal')")->fetchColumn();
            self::check((int)$storage===4);
            $previous=$this->query('SELECT digest FROM intra_payer_directory_receipt WHERE request_key=? FOR UPDATE',[$key])->fetchColumn();
            if ($previous!==false) {
                self::check(hash_equals($previous,$digest));
                $db->rollBack();
                return $key;
            }
            $id=(int)$profile['entity'];
            // CIF identifies the fiscal recipient, not a unique centre. Updates bind to ID and revision.
            $values=array_map(static fn($k)=>$profile[$k],$fields);
            $company=array_slice($values,0,5);
            $person=array_slice($values,5);
            if ($id===0) {
                // Allocation belongs to the existing directory. Never use MAX(ID_RESP)+1.
                self::check($profile['responsible']==='' && $this->allocate!==null);
                // Validate again under the canonical lock; the preview already
                // normalized the fields, so no change in a confirmed payload.
                self::check(self::newEntityProfile($profile)===$profile);
                $resp=($this->allocate)($db,$key);
                self::check(is_int($resp)&&$resp>0&&$db->inTransaction());
                foreach (['entitats','entitats_resp'] as $table) {
                    self::check($this->query("SELECT ID_RESP FROM $table WHERE ID_RESP=? LIMIT 1 FOR UPDATE",[$resp])->fetchColumn()===false);
                }
                $this->query('INSERT INTO entitats (RAO,CIF,ADRECA,CP,POBLACIO,ID_RESP) VALUES (?,?,?,?,?,?)',[...$company,$resp]);
                $id=(int)$db->lastInsertId();
                self::check($id>0);
                // The canonical INTRA fiscal extension is part of the same
                // transaction and the same payer receipt, never a SIF invoice.
                self::check($this->query('INSERT INTO intra_manual_invoice_entity_fiscal
                    (ID_ENTITAT,PROVINCIA,PAIS,IDENT_TIPUS,IDENT_PAIS) VALUES (?,?,?,?,NULL)',
                    [$id,$profile['province'],$profile['country'],'NIF'])->rowCount()===1);
                $replace=true;
            } else {
                $row=$this->current($id);
                $resp=(int)$row['responsible'];
                self::check($resp>0 && hash_equals(self::revision($row),$profile['revision']??'')
                    && ($profile['responsible']===''||(int)$profile['responsible']===$resp));
                // The payer form cannot edit the complementary fiscal snapshot.
                // Route fiscal identity/address changes through the full entity editor.
                $fiscal=$this->query('SELECT PROVINCIA AS province,PAIS AS country FROM intra_manual_invoice_entity_fiscal WHERE ID_ENTITAT=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
                if (self::fiscalEditBlocked($row,$profile,$fiscal!==false)
                    ||($fiscal!==false&&((string)$fiscal['province']!==($profile['province']??null)||(string)$fiscal['country']!==($profile['country']??null)))) {
                    throw new DomainException(self::FISCAL_EDIT_MESSAGE);
                }
                $replace=[$row['name'],$row['surname'],$row['email']]!==$person;
                if ($replace) {
                    $dates=$this->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE()
                        AND table_name='entitats_resp' AND column_name IN ('DATAI','DATAF')
                        AND data_type IN ('datetime','timestamp')")->fetchColumn();
                    self::check((int)$dates===2);
                    self::check(count($this->query('SELECT ID FROM entitats WHERE ID_RESP=? LIMIT 2 FOR UPDATE',[$resp])->fetchAll())===1);
                    $periods=$this->query('SELECT DATAI FROM entitats_resp WHERE ID_RESP=? AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) FOR UPDATE',[$resp])->fetchAll();
                    self::check(count($periods)===1 && $row['valid_until']===null);
                    self::check($this->query('UPDATE entitats_resp SET DATAF=CURRENT_TIMESTAMP - INTERVAL 1 SECOND
                        WHERE ID_RESP=? AND DATAI=? AND DATAI<=CURRENT_TIMESTAMP - INTERVAL 1 SECOND AND DATAF IS NULL',
                        [$resp,$row['valid_from']])->rowCount()===1);
                }
                $this->query('UPDATE entitats SET RAO=?, CIF=?, ADRECA=?, CP=?, POBLACIO=? WHERE ID=? AND ID_RESP=?',[...$company,$id,$resp]);
            }
            if ($replace) {
                $this->query('INSERT INTO entitats_resp (ID_RESP,NOM,COGNOMS,CORREU,DATAI) VALUES (?,?,?,?,CURRENT_TIMESTAMP)',[$resp,...$person]);
            }
            $after=$this->current($id);
            foreach ($fields as $k) self::check((string)$after[$k]===$profile[$k]);
            self::check((int)$after['responsible']===$resp);
            if ($profile['entity']==='') {
                $saved=$this->query('SELECT PROVINCIA,PAIS,IDENT_TIPUS,IDENT_PAIS FROM intra_manual_invoice_entity_fiscal WHERE ID_ENTITAT=?',[$id])->fetch(PDO::FETCH_ASSOC);
                self::check($saved!==false&&[$saved['PROVINCIA'],$saved['PAIS'],$saved['IDENT_TIPUS'],$saved['IDENT_PAIS']]
                    ===[$profile['province'],$profile['country'],'NIF',null]);
            }
            $this->query('INSERT INTO intra_payer_directory_receipt (request_key,digest,entity_id) VALUES (?,?,?)',[$key,$digest,$id]);
            self::check($db->commit());
            return $key;
        } finally {
            if ($db->inTransaction()) $db->rollBack();
        }
        } finally {
            try { $this->query("SELECT RELEASE_LOCK('prisma_intra_manual_entity_writer')"); }
            catch (Throwable) { error_log('INTRA_PAYER_ENTITY_ADVISORY_RELEASE_UNCERTAIN'); }
        }
    }
}
