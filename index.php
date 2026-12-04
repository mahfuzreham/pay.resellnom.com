<?php
session_start();
if(!file_exists(__DIR__.'/storage/config.php')){header('Location: install.php');exit;}
$c=require __DIR__.'/storage/config.php';
$db=new PDO("mysql:host={$c['h']};dbname={$c['n']};charset=utf8mb4",$c['u'],$c['p'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function msg($s){$_SESSION['msg']=$s;}
$page=$_GET['p']??'home';
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(isset($_POST['brand'])){$s=$db->prepare('INSERT INTO brands(name) VALUES(?)');$s->execute([trim($_POST['brand'])]);msg('Brand added.');}
  if(isset($_POST['campaign'])){$s=$db->prepare("INSERT INTO campaigns(brand_id,subject,body) VALUES(?,?,?)");$s->execute([($_POST['brand_id']?:null),$_POST['subject'],$_POST['body']]);msg('Campaign draft saved.');}
  if(isset($_POST['import'])){
   $bid=(int)$_POST['brand_id'];$type=$_POST['type'];$tmp=$_FILES['file']['tmp_name'];$nm=basename($_FILES['file']['name']);$done=0;$skip=0;
   $save=function($r)use($db,$bid,&$done,&$skip){$email=strtolower(trim($r['email']??''));if(!filter_var($email,FILTER_VALIDATE_EMAIL)){$skip++;return;}
    $q=$db->prepare("INSERT INTO contacts(email,first_name,last_name,company,phone,country) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE first_name=IF(VALUES(first_name)='',first_name,VALUES(first_name)),last_name=IF(VALUES(last_name)='',last_name,VALUES(last_name)),company=IF(VALUES(company)='',company,VALUES(company)),phone=IF(VALUES(phone)='',phone,VALUES(phone)),country=IF(VALUES(country)='',country,VALUES(country))");
    $q->execute([$email,$r['firstname']??$r['first name']??'',$r['lastname']??$r['last name']??'',$r['companyname']??$r['company']??'',$r['phonenumber']??$r['phone']??'',$r['country']??'']);
    $id=$db->query('SELECT id FROM contacts WHERE email='.$db->quote($email))->fetchColumn();$q=$db->prepare('INSERT IGNORE INTO contact_brands(contact_id,brand_id,external_id) VALUES(?,?,?)');$q->execute([$id,$bid,$r['id']??null]);if($q->rowCount())$done++;else $skip++;
   };
   if(filesize($tmp)>25*1024*1024)throw new Exception('Maximum file size is 25 MB.');
   if($type==='csv'){
    if(strtolower(pathinfo($nm,PATHINFO_EXTENSION))!=='csv')throw new Exception('Upload a CSV file.');
    $f=fopen($tmp,'r');$head=fgetcsv($f);$head=array_map(fn($x)=>strtolower(trim($x)), $head?:[]);
    while($row=fgetcsv($f)){if(count($head)!==count($row))continue;$save(array_combine($head,$row));}fclose($f);
   } else {
    if(!in_array(strtolower(pathinfo($nm,PATHINFO_EXTENSION)),['sql','txt']))throw new Exception('Upload a .sql or .txt file.');
    $sql=file_get_contents($tmp);
    // Parse INSERT rows only. Never execute user-uploaded SQL.
    preg_match_all('/INSERT\\s+INTO\\s+[\`"]?tblclients[\`"]?\\s*\\((.*?)\\)\\s*VALUES\\s*(.*?);/is',$sql,$ms,PREG_SET_ORDER);
    foreach($ms as $m){preg_match_all('/[\`"]?([a-zA-Z0-9_]+)[\`"]?/',$m[1],$cm);$cols=$cm[1];preg_match_all('/\\((?:\\\\.|[^()])*\\)/s',$m[2],$tuples);
     foreach($tuples[0] as $t){$vals=str_getcsv(substr($t,1,-1),',',"'","\\\\");if(count($vals)!==count($cols))continue;$save(array_combine($cols,$vals));}
    }
   }
   $q=$db->prepare('INSERT INTO imports(brand_id,file_name,imported,skipped) VALUES(?,?,?,?)');$q->execute([$bid,$nm,$done,$skip]);msg("Import finished: $done new brand links; $skip skipped.");
  }
 }catch(Throwable $x){msg('Import error: '.$x->getMessage());}
 header('Location: index.php?p='.$page);exit;
}
$brands=$db->query('SELECT * FROM brands ORDER BY name')->fetchAll();
$contacts=(int)$db->query('SELECT COUNT(*) FROM contacts')->fetchColumn();
$campaigns=$db->query('SELECT c.*,b.name brand FROM campaigns c LEFT JOIN brands b ON b.id=c.brand_id ORDER BY c.id DESC')->fetchAll();
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="assets/style.css"><title>Central Marketing Portal</title></head><body><nav><b>Central Marketing</b><a href="index.php">Dashboard</a><a href="?p=brands">Brands</a><a href="?p=import">Import</a><a href="?p=contacts">Contacts</a><a href="?p=campaigns">Campaigns</a></nav><main><?php if(isset($_SESSION['msg'])){echo '<p class="notice">'.e($_SESSION['msg']).'</p>';unset($_SESSION['msg']);}
if($page==='home'){echo '<h1>Dashboard</h1><div class="card">Total Contacts <strong>'.$contacts.'</strong></div><div class="card">Brands <strong>'.count($brands).'</strong></div><p>Import multi-brand WHMCS CSV and SQL data into one central contact database.</p>';}
if($page==='brands'){echo '<h1>Brands</h1><form method="post"><label>Brand name<input name="brand" required></label><button>Add Brand</button></form><ul>';foreach($brands as $b)echo '<li>'.e($b['name']).'</li>';echo '</ul>';}
if($page==='import'){echo '<h1>Import WHMCS data</h1><p>CSV and SQL backup supported. SQL files are parsed for tblclients INSERT rows only; uploaded SQL is never executed.</p><form method="post" enctype="multipart/form-data"><label>Brand<select name="brand_id" required>';foreach($brands as $b)echo '<option value="'.$b['id'].'">'.e($b['name']).'</option>';echo '</select></label><label>Type<select name="type"><option value="csv">CSV</option><option value="sql">WHMCS SQL backup</option></select></label><label>File<input type="file" name="file" accept=".csv,.sql,.txt" required></label><button name="import" value="1">Import contacts</button></form>';}
if($page==='contacts'){$rows=$db->query('SELECT c.*,GROUP_CONCAT(b.name) brands FROM contacts c LEFT JOIN contact_brands cb ON cb.contact_id=c.id LEFT JOIN brands b ON b.id=cb.brand_id GROUP BY c.id ORDER BY c.id DESC LIMIT 500')->fetchAll();echo '<h1>Contacts (latest 500)</h1><table><tr><th>Email</th><th>Name</th><th>Company</th><th>Phone</th><th>Brands</th><th>Consent</th></tr>';foreach($rows as $r)echo '<tr><td>'.e($r['email']).'</td><td>'.e($r['first_name'].' '.$r['last_name']).'</td><td>'.e($r['company']).'</td><td>'.e($r['phone']).'</td><td>'.e($r['brands']).'</td><td>'.e($r['consent']).'</td></tr>';echo '</table>';}
if($page==='campaigns'){echo '<h1>Email Campaign Drafts</h1><form method="post"><label>Brand<select name="brand_id"><option value="">All brands</option>';foreach($brands as $b)echo '<option value="'.$b['id'].'">'.e($b['name']).'</option>';echo '</select></label><label>Subject<input name="subject" required></label><label>Body<textarea name="body" rows="8" required></textarea></label><button name="campaign" value="1">Save draft</button></form><h2>Saved drafts</h2>';foreach($campaigns as $c)echo '<p><b>'.e($c['subject']).'</b> — '.e($c['brand']??'All brands').' ('.e($c['status']).')</p>';echo '<p>Bulk email delivery is not enabled in this MVP.</p>';}
?></main></body></html>