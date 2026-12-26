<?php
declare(strict_types=1);

require_once __DIR__ . '/ManualInvoiceEntitySnapshot.php';

/**
 * Atomic entity + contact revision + fiscal extension + append-only audit.
 * Restricted to the dedicated INTRA DEV writer connection. Never writes SIF.
 */
final class ManualInvoiceEntityWriter
{
    public function save(PDO $db, array $input, string $actorId, bool $contactOnly = false): array
    {
        if (getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED') !== '1') {
            throw new RuntimeException('Manteniment d’entitats desactivat',503);
        }
        $actorId=trim($actorId);
        if ($actorId==='' || strlen($actorId)>120
            || preg_match('/[\x00-\x1f\x7f]/',$actorId)===1) {
            throw new RuntimeException('Identitat de gestió invàlida',403);
        }
        $allowed=['action','command_id','entity_id','expected_revision','billing','contact'];
        if (array_diff(array_keys($input),$allowed)!==[]
            || array_diff($allowed,array_keys($input))!==[]) {
            throw new InvalidArgumentException('Comanda de manteniment invàlida',422);
        }
        $action=$input['action']??null;
        $commandId=$input['command_id']??null;
        if (!in_array($action,['CREATE_ENTITY','UPDATE_ENTITY','ADD_ENTITY_CONTACT'],true)
            || !is_string($commandId)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/iD',$commandId)!==1) {
            throw new InvalidArgumentException('Comanda d’entitat no identificada',422);
        }
        $commandId=strtolower($commandId);
        if ($contactOnly && ($action !== 'UPDATE_ENTITY' || $input['billing'] !== [] || !is_array($input['contact']))) {
            throw new InvalidArgumentException('Edició exclusiva del contacte no vàlida',422);
        }
        $adding=$action==='ADD_ENTITY_CONTACT';
        if($adding && ($contactOnly||$input['billing']!==[]||!is_array($input['contact']))) {
            throw new InvalidArgumentException('Alta de responsable no vàlida',422);
        }
        $operation=$adding?'ADD':($action==='CREATE_ENTITY'?'CREATE':'UPDATE');
        $normalized=($contactOnly||$adding) ? ['billing'=>[], 'contact'=>ManualInvoiceEntitySnapshot::contact($input['contact'])] : ManualInvoiceEntitySnapshot::input([
            'billing'=>$input['billing'],'contact'=>$input['contact']
        ]);
        $id=$input['entity_id'];
        $expected=$input['expected_revision'];
        if ($action==='CREATE_ENTITY') {
            if ($id!==null || $expected!==null) {
                throw new InvalidArgumentException('Una alta no pot substituir una entitat',422);
            }
        } elseif (!is_int($id) || $id<1 || $id>2147483647
            || !is_string($expected) || preg_match('/^[a-f0-9]{64}$/D',$expected)!==1) {
            throw new InvalidArgumentException('Identificador o revisió absent per editar',422);
        }
        $digest=hash('sha256',json_encode([
            $action,$id,$expected,$normalized
        ],JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        // Serialize contact-group allocation; CIF is shared by legitimate centres.
        // Legacy writers must be disabled/checked on cutover.
        $lock=$db->query("SELECT GET_LOCK('prisma_intra_manual_entity_writer',10)")->fetchColumn();
        if ((int)$lock!==1) throw new RuntimeException('Entitats ocupades: torna-ho a provar',503);
        $attemptCommit=false;
        try {
            if ($db->inTransaction() || !$db->beginTransaction()) {
                throw new RuntimeException('Transacció d’entitats no disponible',503);
            }
            $priorStmt=$db->prepare(
                'SELECT OPERATION, ENTITY_ID, INPUT_SHA256, PREVIOUS_SHA256, RESULT_SHA256, ACTOR_ID '
                . 'FROM intra_manual_invoice_entity_audit WHERE COMMAND_ID=? FOR UPDATE'
            );
            $priorStmt->execute([$commandId]);
            $previous=$priorStmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($previous)) {
                if (!hash_equals($previous['INPUT_SHA256'],$digest)
                    || $previous['OPERATION']!==$operation
                    || $previous['ACTOR_ID']!==$actorId) {
                    throw new RuntimeException('Identificador reutilitzat amb dades diferents',409);
                }
                // Recovery must not present an old revision as the current
                // entity after another operator has changed the card.
                $now=$this->readState($db,(int)$previous['ENTITY_ID'],true);
                if($now===null || !hash_equals(
                    (string)$previous['RESULT_SHA256'], (string)$now['revision']
                )) {
                    throw new RuntimeException('La comanda original existeix, però la fitxa ha canviat: recarrega-la',409);
                }
                $contactHash=$adding?$this->assertAddedContact($db,(int)$previous['ENTITY_ID'],$previous):null;
                $db->commit();
                return [
                    'status'=>'ENTITY_REUSED',
                    'entity_id'=>(int)$previous['ENTITY_ID'],
                    'revision'=>$previous['RESULT_SHA256'],
                    'command_id'=>$commandId,
                    'idempotency_reused'=>true,
                ]+($contactHash!==null?['contact_hash'=>$contactHash]:[]);
            }
            $billing=$normalized['billing'];$contact=$normalized['contact'];
            $previousSha=null;
            if ($adding) {
                $previousState=$this->readState($db,$id,true);
                if($previousState===null||!hash_equals($expected,$previousState['revision']))
                    throw new RuntimeException('La fitxa ha canviat; torna-la a carregar.',409);
                $previousSha=$previousState['revision'];
                $billing=$previousState['billing'];
                if(($previousState['contact']['email']??null)===$contact['email'])
                    throw new RuntimeException('Aquest correu ja correspon al responsable principal.',409);
                // Contacts are entity-local; never append into the historic ID_RESP chain.
                $q=$db->prepare('SELECT NOM,COGNOMS,CORREU FROM intra_manual_invoice_entity_contact '
                    .'WHERE ID_ENTITAT=? AND CORREU=? LIMIT 2 FOR UPDATE');
                $q->execute([$id,$contact['email']]);
                $rows=$q->fetchAll(PDO::FETCH_ASSOC);
                if(count($rows)>1)throw new RuntimeException('Responsable ambigu',409);
                if($rows!==[]){
                    $c=$rows[0];
                    if(['name'=>$c['NOM'],'surname'=>$c['COGNOMS'],'email'=>$c['CORREU']]!==$contact)
                        throw new RuntimeException('Aquest correu ja està desat amb altres dades.',409);
                } else {
                    $count=$db->prepare('SELECT COUNT(*) FROM intra_manual_invoice_entity_contact WHERE ID_ENTITAT=?');
                    $count->execute([$id]);
                    if((int)$count->fetchColumn()>=50)throw new RuntimeException('Límit de responsables assolit.',409);
                    $insert=$db->prepare('INSERT INTO intra_manual_invoice_entity_contact '
                        .'(ID_ENTITAT,NOM,COGNOMS,CORREU,CREATED_BY) VALUES (?,?,?,?,?)');
                    $insert->execute([$id,$contact['name'],$contact['surname'],$contact['email'],$actorId]);
                    if($insert->rowCount()!==1)throw new RuntimeException('No s’ha desat el responsable',503);
                }
            } elseif ($action==='UPDATE_ENTITY') {
                $previousState=$this->readState($db,$id,true);
                if ($previousState===null || !hash_equals($expected,$previousState['revision'])) {
                    throw new RuntimeException('La fitxa ha canviat; torna a carregar-la abans de desar',409);
                }
                $previousSha=$previousState['revision'];
                $group=$previousState['contact_group'];
                if ($contactOnly) {
                    // Preserve all fiscal fields and extensions, even an incomplete legacy card.
                    $billing=$previousState['billing'];
                    $owners=$db->prepare('SELECT ID FROM entitats WHERE ID_RESP=? LIMIT 2 FOR UPDATE');
                    $owners->execute([$group]);
                    $ids=$owners->fetchAll(PDO::FETCH_COLUMN);
                    if (count($ids)!==1 || (int)$ids[0]!==$id) {
                        throw new RuntimeException('Responsable compartit entre entitats: revisió manual necessària',409);
                    }
                } else {
                    $stmt=$db->prepare(
                        'UPDATE entitats SET RAO=?, CIF=?, ADRECA=?, CP=?, POBLACIO=? WHERE ID=?'
                    );
                    $stmt->execute([
                        $billing['name'],$billing['nif'],$billing['address'],
                        $billing['cp'],$billing['city'],$id
                    ]);
                }
                if ($previousState['contact']!==$contact) {
                    // Preserve main's shared-contact protection for the full entity editor.
                    // UC004 already validates ownership in the contact-only branch above.
                    if (!$contactOnly) {
                        $owners=$db->prepare('SELECT ID FROM entitats WHERE ID_RESP=? LIMIT 2 FOR UPDATE');
                        $owners->execute([$group]);
                        if (count($owners->fetchAll(PDO::FETCH_COLUMN))!==1) {
                            throw new RuntimeException('Responsable compartit entre centres: cal revisar-lo abans de modificar-lo',409);
                        }
                    }
                    if ($previousState['active_contact_id']!==null) {
                        $close=$db->prepare(
                            'UPDATE entitats_resp SET DATAF=CURRENT_TIMESTAMP - INTERVAL 1 SECOND '
                            . 'WHERE ID=? AND DATAI<=CURRENT_TIMESTAMP '
                            . 'AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)'
                        );
                        $close->execute([$previousState['active_contact_id']]);
                        if ($close->rowCount()!==1) {
                            throw new RuntimeException('No s’ha pogut tancar el contacte anterior',409);
                        }
                    }
                    $this->insertContact($db,$group,$contact);
                }
            } else {
                $group=$this->reserveNewContactGroup($db);
                $stmt=$db->prepare(
                    'INSERT INTO entitats (RAO,CIF,ADRECA,CP,POBLACIO,ID_RESP) '
                    . 'VALUES (?,?,?,?,?,?)'
                );
                $stmt->execute([
                    $billing['name'],$billing['nif'],$billing['address'],
                    $billing['cp'],$billing['city'],$group
                ]);
                $id=(int)$db->lastInsertId();
                if ($id<1) throw new RuntimeException('Identificador de nova entitat no generat',503);
                $this->insertContact($db,$group,$contact);
            }
            if (!$contactOnly&&!$adding) {
            $extension=$db->prepare(
                'INSERT INTO intra_manual_invoice_entity_fiscal '
                . '(ID_ENTITAT,PROVINCIA,PAIS,IDENT_TIPUS,IDENT_PAIS) '
                . 'VALUES (?,?,?,?,NULL) ON DUPLICATE KEY UPDATE '
                . 'PROVINCIA=VALUES(PROVINCIA), PAIS=VALUES(PAIS), '
                . 'IDENT_TIPUS=VALUES(IDENT_TIPUS),IDENT_PAIS=NULL'
            );
            $extension->execute([
                $id,$billing['province'],$billing['country'],$billing['id_type']
            ]);
            }
            $saved=$this->readState($db,$id,true);
            if ($saved===null || $saved['billing']!==$billing
                || (!$adding&&$saved['contact']!==$contact)
                || ($adding&&$saved['revision']!==$previousSha)) {
                throw new RuntimeException('Persistència d’entitat inconsistent',409);
            }
            $audit=$db->prepare(
                'INSERT INTO intra_manual_invoice_entity_audit '
                . '(COMMAND_ID,OPERATION,ENTITY_ID,INPUT_SHA256,PREVIOUS_SHA256,'
                . 'RESULT_SHA256,ACTOR_ID) VALUES (?,?,?,?,?,?,?)'
            );
            $audit->execute([
                $commandId,$operation,
                $id,$digest,$previousSha,$saved['revision'],$actorId
            ]);
            $attemptCommit=true;
            if (!$db->commit()) throw new RuntimeException('ACK COMMIT incert',503);
            return [
                'status'=>$adding?'ENTITY_CONTACT_ADDED':($action==='CREATE_ENTITY'?'ENTITY_CREATED':'ENTITY_UPDATED'),
                'entity_id'=>$id,'revision'=>$saved['revision'],
                'command_id'=>$commandId,'idempotency_reused'=>false,
            ]+($adding?['contact_hash'=>ManualInvoiceEntitySnapshot::contactHash($contact)]:[]);
        } catch (Throwable $error) {
            try {if($db->inTransaction())$db->rollBack();} catch(Throwable){}
            if ($attemptCommit) {
                throw new RuntimeException(
                    'COMMIT d’entitat incert: concilia amb el mateix identificador, no generis una altra alta',503,$error
                );
            }
            throw $error;
        } finally {
            try {$db->query("SELECT RELEASE_LOCK('prisma_intra_manual_entity_writer')");}
            catch(Throwable){error_log('INTRA_MANUAL_ENTITY_ADVISORY_RELEASE_UNCERTAIN');}
        }
    }

    /**
     * Read-only recovery of a previously committed command, never a second
     * CREATE/UPDATE. The actor is compared to the durable audit, and the
     * current revision must still equal the immutable result revision.
     */
    public function confirmedCommand(PDO $db,string $commandId,string $actorId): ?array
    {
        if (!preg_match(
            '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',
            $commandId
        ) || $actorId==='' || strlen($actorId)>120) {
            throw new InvalidArgumentException('Referència d’entitat invàlida',422);
        }
        $stmt=$db->prepare(
            'SELECT OPERATION,INPUT_SHA256,PREVIOUS_SHA256,ENTITY_ID,RESULT_SHA256,ACTOR_ID FROM intra_manual_invoice_entity_audit'
            . ' WHERE COMMAND_ID=? LIMIT 2'
        );
        if (!$stmt instanceof PDOStatement || !$stmt->execute([strtolower($commandId)])) {
            throw new RuntimeException('Auditoria d’entitat indisponible',503);
        }
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>1) {
            throw new RuntimeException('Comanda d’entitat ambigua',409);
        }
        if ($rows===[]) return null; // Absence is not proof of non-commit.
        $row=$rows[0];
        if (($row['ACTOR_ID']??null)!==$actorId) {
            throw new RuntimeException('Comanda d’un altre operador',403);
        }
        $entityId=(int)($row['ENTITY_ID']??0);
        $revision=$row['RESULT_SHA256']??null;
        if ($entityId<1 || !is_string($revision)
            || preg_match('/^[a-f0-9]{64}$/D',$revision)!==1) {
            throw new RuntimeException('Resultat d’auditoria d’entitat incomplet',409);
        }
        $state=$this->readState($db,$entityId);
        if (!is_array($state) || !hash_equals($revision,(string)$state['revision'])) {
            throw new RuntimeException(
                'La fitxa ha canviat després de la comanda; cal revisió humana',409
            );
        }
        $contactHash=($row['OPERATION']??null)==='ADD'?$this->assertAddedContact($db,$entityId,$row):null;
        return ['entity_id'=>$entityId,'revision'=>$revision]+($contactHash!==null?['contact_hash'=>$contactHash]:[]);
    }

    /** The append-only contact itself must still match the original audit digest. */
    private function assertAddedContact(PDO $db,int $id,array $audit):string
    {
        $q=$db->prepare('SELECT NOM,COGNOMS,CORREU FROM intra_manual_invoice_entity_contact WHERE ID_ENTITAT=? LIMIT 51');
        $q->execute([$id]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        $matches=0;$contactHash='';
        if(count($rows)>50||!is_string($audit['PREVIOUS_SHA256']??null)||!is_string($audit['INPUT_SHA256']??null))
            throw new RuntimeException('Auditoria del responsable incompleta',409);
        foreach($rows as $row){
            $normalized=['billing'=>[],'contact'=>[
                'name'=>$row['NOM'],'surname'=>$row['COGNOMS'],'email'=>$row['CORREU']
            ]];
            $hash=hash('sha256',json_encode(['ADD_ENTITY_CONTACT',$id,$audit['PREVIOUS_SHA256'],$normalized],
                JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
            if(hash_equals($audit['INPUT_SHA256'],$hash)){$matches++;$contactHash=ManualInvoiceEntitySnapshot::contactHash($normalized['contact']);}
        }
        if($matches!==1)throw new RuntimeException('El responsable de la comanda original no consta de manera inequívoca',409);
        return $contactHash;
    }

    public function readState(PDO $db,int $id,bool $lock=false): ?array
    {
        $stmt=$db->prepare(
            'SELECT ID, RAO, CIF, ADRECA, CP, POBLACIO, ID_RESP '
            . 'FROM entitats WHERE ID=?'.($lock?' FOR UPDATE':'')
        );
        $stmt->execute([$id]);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)>1)throw new RuntimeException('Entitat duplicada',409);
        if($rows===[])return null;
        $row=$rows[0];$group=(int)$row['ID_RESP'];
        if($group<1)throw new RuntimeException('Grup de contacte invàlid',409);
        $contacts=$db->prepare(
            'SELECT ID,NOM,COGNOMS,CORREU,DATAI FROM entitats_resp '
            . 'WHERE ID_RESP=? AND DATAI<=CURRENT_TIMESTAMP '
            . 'AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) ORDER BY ID DESC LIMIT 2 '
            . ($lock?'FOR UPDATE':'')
        );
        $contacts->execute([$group]);$active=$contacts->fetchAll(PDO::FETCH_ASSOC);
        if(count($active)>1)throw new RuntimeException('Contactes actius ambigus',409);
        $contact=null;$activeId=null;$from=null;
        if($active!==[]){
            $a=$active[0];$activeId=(int)$a['ID'];$from=(string)$a['DATAI'];
            $contact=[
                'name'=>(string)$a['NOM'],'surname'=>(string)$a['COGNOMS'],
                'email'=>strtolower((string)$a['CORREU'])
            ];
        }
        $q=$db->prepare(
            'SELECT PROVINCIA,PAIS,IDENT_TIPUS,IDENT_PAIS '
            . 'FROM intra_manual_invoice_entity_fiscal WHERE ID_ENTITAT=? '
            . ($lock?'FOR UPDATE':'')
        );
        $q->execute([$id]);$fiscal=$q->fetch(PDO::FETCH_ASSOC);
        $billing=ManualInvoiceEntitySnapshot::canonicalBilling($row,is_array($fiscal)?$fiscal:[]);
        $revision=ManualInvoiceEntitySnapshot::revision(
            $id,$group,$activeId,$from,$billing,$contact
        );
        return ['entity_id'=>$id,'contact_group'=>$group,
            'active_contact_id'=>$activeId,'active_contact_from'=>$from,
            'billing'=>$billing,'contact'=>$contact,'revision'=>$revision];
    }

    private function reserveNewContactGroup(PDO $db): int
    {
        $value=$db->query(
            'SELECT GREATEST('
            . '(SELECT COALESCE(MAX(ID_RESP),0) FROM entitats),'
            . '(SELECT COALESCE(MAX(ID_RESP),0) FROM entitats_resp)) + 1'
        )->fetchColumn();
        if(!is_numeric($value) || (int)$value<1 || (int)$value>2147483647)
            throw new RuntimeException('No es pot assignar un grup de contacte',503);
        return (int)$value;
    }

    private function insertContact(PDO $db,int $group,array $contact): void
    {
        $stmt=$db->prepare(
            'INSERT INTO entitats_resp (ID_RESP,NOM,COGNOMS,CORREU,DATAI,DATAF) '
            . 'VALUES (?,?,?,?,CURRENT_TIMESTAMP,NULL)'
        );
        $stmt->execute([
            $group,$contact['name'],$contact['surname'],$contact['email']
        ]);
    }
}
