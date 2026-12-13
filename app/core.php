<?php
declare(strict_types=1);
$config = require __DIR__.'/'.(is_file(__DIR__.'/config.php')?'config.php':'config.example.php');
date_default_timezone_set($config['timezone']);
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','path'=>'/']);
session_start();
if (isset($_GET['lang']) && in_array($_GET['lang'],['en','ar'],true)) $_SESSION['lang']=$_GET['lang'];
$lang=$_SESSION['lang']??'en';
function tr(string $en,string $ar):string {global $lang;return $lang==='ar'?$ar:$en;}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function db():PDO{global $config;static $p=null;if(!$p){$p=new PDO('mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$config['database'].';charset=utf8mb4',$config['user'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);}return $p;}
function q(string $sql,array $args=[]):PDOStatement{$s=db()->prepare($sql);$s->execute($args);return $s;}
function rows(string $sql,array $args=[]):array{return q($sql,$args)->fetchAll();}
function one(string $sql,array $args=[]):?array{return q($sql,$args)->fetch()?:null;}
function val(string $sql,array $args=[]):mixed{return q($sql,$args)->fetchColumn();}
function ins(string $sql,array $args=[]):int{q($sql,$args);return (int)db()->lastInsertId();}
function now():string{return date('Y-m-d H:i:s');}
function go(string $page='home',array $extra=[]):never{header('Location: ?'.http_build_query(['page'=>$page]+$extra));exit;}
function csrf():string{return $_SESSION['csrf']??=bin2hex(random_bytes(32));}
function token():string{return '<input type="hidden" name="csrf" value="'.e(csrf()).'">';}
function checkcsrf():void{if(!hash_equals(csrf(),(string)($_POST['csrf']??'')))throw new DomainException(tr('Session expired. Please try again.','انتهت الجلسة، حاول مرة أخرى.'));}
function user():?array{static $loaded=false,$u=null;if(!$loaded){$loaded=true;if(isset($_SESSION['uid']))$u=one('SELECT u.*,m.full_name,m.status member_status FROM users u LEFT JOIN members m ON m.id=u.member_id WHERE u.id=? AND u.status="active" AND (u.role<>"member" OR m.status="active")',[$_SESSION['uid']]);}return $u;}
function can(string $cap):bool{$u=user();if(!$u)return false;if($u['must_change'])return false;if($u['role']==='admin')return true;return (bool)val('SELECT enabled FROM permissions WHERE role=? AND capability=?',[$u['role'],$cap]);}
function requirecap(string $cap):void{if(!can($cap))throw new DomainException(tr('Access denied.','غير مصرح لك.'));}
function admin():void{if(!user()||user()['role']!=='admin'||user()['must_change'])throw new DomainException(tr('Administrator access required.','هذه العملية للمدير فقط.'));}
function staff(string $cap):void{requirecap($cap);if(user()['role']==='member')throw new DomainException(tr('Staff access required.','هذه العملية للموظفين فقط.'));}
function audit(string $action,string $type,int|string $id,?int $actor=null):void{q('INSERT INTO audit_log(user_id,action,record_type,record_id,created) VALUES(?,?,?,?,?)',[$actor??(user()['id']??null),$action,$type,(string)$id,now()]);}
function notify(int $mid,string $en,string $ar):void{q('INSERT INTO notifications(member_id,message_en,message_ar,created) VALUES(?,?,?,?)',[$mid,$en,$ar,now()]);}
function settings():array{return one('SELECT * FROM settings WHERE id=1');}
function atomic(callable $fn):mixed{$p=db();$p->beginTransaction();try{q('SELECT id FROM settings WHERE id=1 FOR UPDATE');$r=$fn();$p->commit();return $r;}catch(Throwable $x){$p->rollBack();throw $x;}}
function fail(string $en,string $ar):never{throw new DomainException(tr($en,$ar));}
function field(string $k,int $max=255,bool $required=true):string{$v=trim((string)($_POST[$k]??''));if(($required&&$v==='')||strlen($v)>$max*4)fail('Invalid or missing field: '.$k,'حقل غير صالح أو ناقص: '.$k);return $v;}
function num(string $k,int $min=1,int $max=1000000):int{$v=filter_var($_POST[$k]??null,FILTER_VALIDATE_INT);if($v===false||$v<$min||$v>$max)fail('Invalid number: '.$k,'رقم غير صالح: '.$k);return $v;}
function money(string $k,bool $zero=true):string{$v=trim((string)($_POST[$k]??''));if(!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D',$v)||(!$zero&&(float)$v<=0))fail('Invalid amount.','مبلغ غير صالح.');return number_format((float)$v,2,'.','');}
function choice(string $k,array $allowed):string{$v=field($k);if(!in_array($v,$allowed,true))fail('Invalid choice.','اختيار غير صالح.');return $v;}
function passwordField(string $k='password'):string{$v=(string)($_POST[$k]??'');if(strlen($v)<8||strlen($v)>72)fail('Password must contain 8–72 bytes.','كلمة المرور يجب أن تكون من 8 إلى 72 بايت.');return $v;}
function flash(string $msg,string $kind='ok'):void{$_SESSION['flash']=[$kind,$msg];}
function statusText(string $s):string{return tr($s,(['active'=>'نشط','inactive'=>'غير نشط','pending'=>'قيد الموافقة','available'=>'متاح','borrowed'=>'مستعار','reserved'=>'محجوز','lost'=>'مفقود','damaged'=>'تالف','returned'=>'تم الإرجاع','waiting'=>'انتظار','ready'=>'جاهز','fulfilled'=>'مكتمل','cancelled'=>'ملغى','expired'=>'منتهي','completed'=>'مكتمل','rejected'=>'مرفوض','overdue'=>'متأخر','admin'=>'مدير','librarian'=>'أمين المكتبة','member'=>'عضو'][$s]??$s));}
function badge(string $s):string{return '<span class="status s-'.e($s).'">'.e(statusText($s)).'</span>';}
function overdueDays(string $due,?string $end=null):int{$a=new DateTimeImmutable(substr($due,0,10));$b=new DateTimeImmutable(substr($end??now(),0,10));return max(0,(int)$a->diff($b)->format('%r%a'));}
function reconcile(?int $book=null):void{ // called under global write lock
 $args=$book?[$book]:[];$filter=$book?' AND r.book_id=?':'';
 foreach(rows('SELECT r.* FROM reservations r JOIN members m ON m.id=r.member_id JOIN books b ON b.id=r.book_id WHERE r.status IN ("ready","waiting") AND ((r.status="ready" AND r.expires<=?) OR m.status<>"active" OR b.active=0)'.$filter,[now(),...$args]) as $r){$status=$r['status']==='ready'&&$r['expires']<=now()?'expired':'cancelled';q('UPDATE reservations SET status=? WHERE id=?',[$status,$r['id']]);if($r['copy_id'])q('UPDATE copies SET status="available" WHERE id=? AND status="reserved"',[$r['copy_id']]);notify((int)$r['member_id'],'Reservation '.$status.'.','تم إنهاء الحجز.');audit('reservation_'.$status,'reservation',$r['id']);}
 $books=$book?[$book]:array_column(rows('SELECT DISTINCT book_id FROM reservations WHERE status="waiting"'),'book_id');
 foreach($books as $bid){while(($r=one('SELECT r.* FROM reservations r JOIN members m ON m.id=r.member_id JOIN books b ON b.id=r.book_id WHERE r.book_id=? AND r.status="waiting" AND m.status="active" AND b.active=1 ORDER BY r.created,r.id LIMIT 1',[$bid]))&&($c=one('SELECT id FROM copies WHERE book_id=? AND status="available" ORDER BY id LIMIT 1',[$bid]))){$exp=date('Y-m-d H:i:s',time()+3600*(int)settings()['hold_hours']);q('UPDATE reservations SET status="ready",copy_id=?,expires=? WHERE id=?',[$c['id'],$exp,$r['id']]);q('UPDATE copies SET status="reserved" WHERE id=?',[$c['id']]);$title=val('SELECT title FROM books WHERE id=?',[$bid]);notify((int)$r['member_id'],"$title is ready for pickup until $exp.","الكتاب $title جاهز للاستلام حتى $exp.");audit('reservation_ready','reservation',$r['id']);}}
}
function loanRows(string $where='1',array $args=[]):array{return rows('SELECT l.*,c.barcode,b.title,b.category_id,m.full_name,m.member_code,COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.loan_id=l.id),0) paid FROM loans l JOIN copies c ON c.id=l.copy_id JOIN books b ON b.id=c.book_id JOIN members m ON m.id=l.member_id WHERE '.$where.' ORDER BY l.id DESC',$args);}
function balance(array $l):float{return max(0,(float)$l['overdue_fine']+(float)$l['condition_fine']-(float)$l['paid']);}
function catalog(string $search='',string $field='all',bool $inactive=false):array{$map=['title'=>'b.title','author'=>'a.name','isbn'=>'b.isbn','category'=>'cat.name','copy'=>'cp.barcode'];$parts=[];$args=[];if($search!=='') {foreach($field==='all'?$map:[$map[$field]??'b.title'] as $col){$parts[]="$col LIKE ?";$args[]='%'.$search.'%';}}return rows('SELECT b.*,cat.name category,(SELECT GROUP_CONCAT(aa.name ORDER BY aa.name SEPARATOR ", ") FROM book_authors ba JOIN authors aa ON aa.id=ba.author_id WHERE ba.book_id=b.id) authors,(SELECT COUNT(*) FROM copies WHERE book_id=b.id AND status="available") available,(SELECT COUNT(*) FROM copies WHERE book_id=b.id AND status="borrowed") borrowed,(SELECT COUNT(*) FROM copies WHERE book_id=b.id AND status="reserved") reserved FROM books b JOIN categories cat ON cat.id=b.category_id WHERE '.($inactive?'1':'b.active=1').($parts?' AND EXISTS (SELECT 1 FROM books bx LEFT JOIN book_authors ba ON ba.book_id=bx.id LEFT JOIN authors a ON a.id=ba.author_id LEFT JOIN copies cp ON cp.book_id=bx.id WHERE bx.id=b.id AND ('.implode(' OR ',$parts).'))':'').' ORDER BY b.title',$args);}
