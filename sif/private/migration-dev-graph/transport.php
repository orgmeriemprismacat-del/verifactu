<?php
declare(strict_types=1);
/** Private content-addressed transport. A bundle changes neither component
 * bytes nor authority. No archive extraction, path from data or DB writer. */
final class DevHistoricalGraphTransport
{
    const FORMAT='GZIP_COMPONENTS_V1';
    const MAX_RAW=8388608;
    const MAX_COMPRESSED=9437184;
    const MAX_COMPONENT=67108864;
    const MAX_ITEMS=128;
    private ?string $loaded=null;
    private array $contents=[];
    private array $expected=[];
    function __construct(private string $dir,array $manifest){
        EconomicFinalFiles::dir($dir);
        $format=$manifest['transport']??null;
        DevHistoricalGraph::need($format===null||$format===self::FORMAT,'GRAPH_TRANSPORT_FORMAT');
        $seen=[];
        foreach($manifest['components'] as $item){
            $sha=$item['sha']??null;$bundle=$item['bundle']??null;
            DevHistoricalGraph::need(MigrationEconomic::hex($sha)&&!isset($seen[$sha]),'GRAPH_COMPONENT_SHA');
            $seen[$sha]=true;
            DevHistoricalGraph::need($bundle===null||($format===self::FORMAT&&MigrationEconomic::hex($bundle)),'GRAPH_BUNDLE_INDEX');
            if($bundle!==null){
                $this->expected[$bundle][$sha]=true;
                DevHistoricalGraph::need(count($this->expected[$bundle])<=self::MAX_ITEMS,'GRAPH_BUNDLE_INDEX');
            }
        }
    }
    static function store(string $dir,string $raw):string{
        EconomicFinalFiles::dir($dir);
        DevHistoricalGraph::need(function_exists('gzencode')&&strlen($raw)>0&&strlen($raw)<=self::MAX_RAW,'GRAPH_BUNDLE_SIZE');
        $z=gzencode($raw,3);
        DevHistoricalGraph::need(is_string($z)&&strlen($z)<=self::MAX_COMPRESSED,'GRAPH_BUNDLE_COMPRESS');
        $sha=hash('sha256',$z);$path=$dir.'/'.$sha.'.gz';
        if(file_exists($path)||is_link($path)){EconomicFinalFiles::bytes($path,self::MAX_COMPRESSED,$sha);return $sha;}
        $tmp=tempnam($dir,'graph-pack-');DevHistoricalGraph::need(is_string($tmp),'GRAPH_BUNDLE_WRITE');
        try{DevHistoricalGraph::need(chmod($tmp,0600)&&file_put_contents($tmp,$z,LOCK_EX)===strlen($z)&&rename($tmp,$path),'GRAPH_BUNDLE_WRITE');}
        finally{if(is_file($tmp))unlink($tmp);}
        return $sha;
    }
    /** Resume only at complete component boundaries. Individual oversized
     * components remain file-addressed, never split or silently discarded. */
    static function pack(string $dir,array &$s,float $deadline):void{
        $n=count($s['components']);
        while($s['pack_cursor']<$n&&microtime(true)<$deadline){
            $raw='';$indices=[];$i=$s['pack_cursor'];
            while($i<$n&&count($indices)<self::MAX_ITEMS&&microtime(true)<$deadline){
                $sha=$s['components'][$i]['sha'];
                DevHistoricalGraph::need(MigrationEconomic::hex($sha),'GRAPH_COMPONENT_SHA');
                $body=EconomicFinalFiles::bytes($dir.'/'.$sha,self::MAX_COMPONENT,$sha);
                // Component JSON has no literal newlines (JSON encoding).
                DevHistoricalGraph::need(!str_contains($body,"\n")&&!str_contains($body,"\r"),'GRAPH_BUNDLE_COMPONENT');
                $size=strlen($body)+66;
                if($size>self::MAX_RAW){
                    if($indices)break;
                    $s['components'][$i]['bundle']=null;$s['pack_cursor']++;
                    $s['direct_components']=($s['direct_components']??0)+1;
                    continue 2;
                }
                if(strlen($raw)+$size>self::MAX_RAW)break;
                $raw.=$sha."\t".$body."\n";$indices[]=$i++;
            }
            if(!$indices)break;
            $bundle=self::store($dir,$raw);
            foreach($indices as $j)$s['components'][$j]['bundle']=$bundle;
            $s['pack_cursor']+=count($indices);$s['bundle_count']=($s['bundle_count']??0)+1;
        }
    }
    function component(array $item):array{
        $sha=$item['sha'];$bundle=$item['bundle']??null;
        if($bundle===null)return EconomicFinalFiles::json($this->dir.'/'.$sha,self::MAX_COMPONENT,$sha);
        DevHistoricalGraph::need(isset($this->expected[$bundle][$sha]),'GRAPH_BUNDLE_INDEX');
        if($this->loaded!==$bundle){
            DevHistoricalGraph::need(function_exists('gzdecode'),'GRAPH_BUNDLE_ZLIB');
            $z=EconomicFinalFiles::bytes($this->dir.'/'.$bundle.'.gz',self::MAX_COMPRESSED,$bundle);
            $raw=gzdecode($z,self::MAX_RAW);
            DevHistoricalGraph::need(is_string($raw)&&strlen($raw)<=self::MAX_RAW&&str_ends_with($raw,"\n"),'GRAPH_BUNDLE_DECOMPRESS');
            $lines=explode("\n",substr($raw,0,-1));
            DevHistoricalGraph::need(count($lines)===count($this->expected[$bundle]),'GRAPH_BUNDLE_COUNT');
            $parts=[];
            foreach($lines as $line){
                $h=substr($line,0,64);$b=substr($line,65);
                DevHistoricalGraph::need(strlen($line)>65&&$line[64]==="\t"&&isset($this->expected[$bundle][$h])&&!isset($parts[$h])&&hash_equals($h,hash('sha256',$b)),'GRAPH_BUNDLE_COMPONENT_HASH');
                $parts[$h]=$b;
            }
            $this->contents=$parts;$this->loaded=$bundle;
        }
        $a=json_decode($this->contents[$sha],true,128,JSON_THROW_ON_ERROR);
        DevHistoricalGraph::need(is_array($a),'GRAPH_COMPONENT_FORMAT');return $a;
    }
}

/** Paged PREVIEW proof, independent of transport bundle boundaries. The
 * sealed report pins each page and its exact component membership. The
 * writer loads one page at a time; it cannot discover new ready components. */
final class DevHistoricalGraphReady
{
    const FORMAT='GRAPH_READY_PAGE_V1';
    const PAGE=128;
    private array $index=[];
    private ?string $loaded=null;
    private array $records=[];
    private array $inline=[];
    function __construct(private string $dir,array $report){
        if(!isset($report['ready_pages'])){
            $this->inline=$report['ready']??[];
            DevHistoricalGraph::need(is_array($this->inline),'GRAPH_READY_INDEX');
            return;
        }
        foreach($report['ready_pages'] as $page){
            $h=$page['sha']??null;$keys=$page['components']??null;
            DevHistoricalGraph::need(MigrationEconomic::hex($h)&&is_array($keys)&&array_is_list($keys)&&count($keys)>0&&count($keys)<=self::PAGE,'GRAPH_READY_INDEX');
            foreach($keys as $key){
                DevHistoricalGraph::need(MigrationEconomic::hex($key)&&!isset($this->index[$key]),'GRAPH_READY_INDEX');
                $this->index[$key]=$h;
            }
        }
        DevHistoricalGraph::need(count($this->index)===($report['ready_count']??null),'GRAPH_READY_INDEX');
    }
    static function flush(string $dir,array &$s):void{
        $s['ready_pages']??=[];$s['ready_count']??=0;
        if(!$s['ready'])return;
        foreach(array_chunk($s['ready'],self::PAGE,true) as $page){
            $h=EconomicFinalFiles::save($dir,['format'=>self::FORMAT,'ready'=>$page]);
            $s['ready_pages'][]=['sha'=>$h,'components'=>array_keys($page)];$s['ready_count']+=count($page);
        }
        $s['ready']=[];
    }
    function has(string $h):bool{return isset($this->index[$h])||isset($this->inline[$h]);}
    function count():int{return count($this->index)+count($this->inline);}
    function get(string $key):array{
        if(isset($this->inline[$key]))return $this->inline[$key];
        $h=$this->index[$key]??null;
        DevHistoricalGraph::need(is_string($h),'GRAPH_READY_INDEX');
        if($this->loaded!==$h){
            $p=EconomicFinalFiles::json($this->dir.'/'.$h,4194304,$h);
            DevHistoricalGraph::need(($p['format']??null)===self::FORMAT&&is_array($p['ready']??null)&&count($p['ready'])>0&&count($p['ready'])<=self::PAGE,'GRAPH_READY_PAGE');
            foreach($p['ready'] as $k=>$v)DevHistoricalGraph::need(($this->index[$k]??null)===$h&&is_array($v),'GRAPH_READY_PAGE');
            $this->records=$p['ready'];$this->loaded=$h;
        }
        DevHistoricalGraph::need(isset($this->records[$key]),'GRAPH_READY_PAGE');
        return $this->records[$key];
    }
}
