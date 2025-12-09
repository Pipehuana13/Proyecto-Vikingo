<?php
require_once __DIR__ . '/../../config/db_connect.php';
header('Content-Type: application/json; charset=utf-8');

$fecha = $_GET['fecha'] ?? date('Y-m-d');
$hora  = $_GET['hora']  ?? null;

// helpers
function t(mysqli $c,$n){$q=$c->prepare("SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?");$q->bind_param('s',$n);$q->execute();$q->store_result();$ok=$q->num_rows>0;$q->free_result();$q->close();return $ok;}
function c(mysqli $c,$t,$n){$q=$c->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?");$q->bind_param('ss',$t,$n);$q->execute();$q->store_result();$ok=$q->num_rows>0;$q->free_result();$q->close();return $ok;}
function norm($s){$s=trim(mb_strtolower($s,'UTF-8'));$s=str_replace(['á','é','í','ó','ú','ä','ë','ï','ö','ü','ñ'],['a','e','i','o','u','a','e','i','o','u','n'],$s);return preg_replace('/\s+/u',' ',$s);}
function capGuess($n){return strpos($n,'karaoke')!==false?60:(strpos($n,'terraza')!==false?20:20);}

// esquema
$hasSect=t($conn,'sectores'); $hasRes=t($conn,'reservas');
$hasFecha=$hasRes&&c($conn,'reservas','fecha'); $hasHora=$hasRes&&c($conn,'reservas','hora'); $hasFH=$hasRes&&c($conn,'reservas','fecha_hora');
$hasEstado=$hasRes&&c($conn,'reservas','estado'); $hasInt=$hasRes&&c($conn,'reservas','integrantes');
$hasTxt=$hasRes&&c($conn,'reservas','sector');
$hasId=$hasRes&&(c($conn,'reservas','id_sector')||c($conn,'reservas','sector_id'));
$idCol=c($conn,'reservas','id_sector')?'id_sector':(c($conn,'reservas','sector_id')?'sector_id':null);

// capacidades
$totales=['Comedor'=>20,'Karaoke 1er piso'=>60,'Terraza'=>20,'Karaoke 2do piso'=>60]; $mapId=[];
if($hasSect){
  $capCol=null; foreach(['capacidad','cupos','cupos_totales','mesas','mesas_totales','max_mesas','total_mesas','cupo_total'] as $cc){ if(c($conn,'sectores',$cc)){$capCol=$cc;break;}}
  $sql="SELECT id,nombre".($capCol?",$capCol cap":"")." FROM sectores";
  if($r=$conn->query($sql)){ $tmp=[]; while($row=$r->fetch_assoc()){ $nm=trim($row['nombre']); $tmp[$nm]=$capCol&&$row['cap']!==null?(int)$row['cap']:capGuess(norm($nm)); $mapId[(int)$row['id']]=$nm; } if($tmp)$totales=$tmp; $r->free(); }
}

// ocupación
$ocup=[]; $people=$hasInt?"COALESCE(r.integrantes,0)":"COUNT(*)";
$where=[];$types='';$params=[];
if($hasFecha){ $where[]="r.fecha=?"; $types.='s'; $params[]=$fecha; if($hora&&$hasHora){$where[]="r.hora=?";$types.='s';$params[]=$hora;} }
elseif($hasFH){ $where[]="DATE(r.fecha_hora)=?"; $types.='s'; $params[]=$fecha; if($hora){$where[]="TIME(r.fecha_hora)=?"; $types.='s'; $params[]=$hora.':00';} }
if($hasEstado){ $where[]="r.estado<>'cancelada'"; }
$WHERE=$where?('WHERE '.implode(' AND ',$where)):'';

try{
  if($hasTxt){
    $sql="SELECT r.sector nombre,COALESCE(SUM($people),0) ocup FROM reservas r $WHERE GROUP BY r.sector";
    $st=$conn->prepare($sql); if($types)$st->bind_param($types,...$params); $st->execute(); $rs=$st->get_result();
    while($row=$rs->fetch_assoc()){ $k=trim($row['nombre']); if($k==='')continue; if(!isset($totales[$k])) $totales[$k]=capGuess(norm($k)); $ocup[$k]=(int)$row['ocup']; } $st->close();
  } elseif($hasId && $mapId){
    $sql="SELECT r.$idCol sid,COALESCE(SUM($people),0) ocup FROM reservas r $WHERE GROUP BY r.$idCol";
    $st=$conn->prepare($sql); if($types)$st->bind_param($types,...$params); $st->execute(); $rs=$st->get_result();
    while($row=$rs->fetch_assoc()){ $sid=(int)$row['sid']; if(!isset($mapId[$sid]))continue; $k=$mapId[$sid]; if(!isset($totales[$k])) $totales[$k]=capGuess(norm($k)); $ocup[$k]=(int)$row['ocup']; } $st->close();
  }
}catch(Throwable $e){}

// salida
$out=[]; foreach($totales as $name=>$cap){ $used=$ocup[$name]??0; $out[$name]=max(0,(int)$cap-(int)$used); }
echo json_encode($out, JSON_UNESCAPED_UNICODE);
