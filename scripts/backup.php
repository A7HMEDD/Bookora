<?php
if(PHP_SAPI!=='cli')exit(1);
$config=require __DIR__.'/../app/'.(is_file(__DIR__.'/../app/config.php')?'config.php':'config.example.php');
$folder=__DIR__.'/../backups';if(!is_dir($folder)&&!mkdir($folder,0700,true))exit(1);
$file=$folder.'/bookora-'.date('Y-m-d_His').'.sql';$tmp=$file.'.tmp';
$binary=getenv('BOOKORA_MYSQLDUMP')?:'mysqldump';$env=getenv();$env['MYSQL_PWD']=$config['password'];
$cmd=[$binary,'--single-transaction','--quick','--no-tablespaces','--set-gtid-purged=OFF','--host='.$config['host'],'--port='.$config['port'],'--user='.$config['user'],$config['database']];
$p=proc_open($cmd,[0=>['pipe','r'],1=>['file',$tmp,'w'],2=>STDERR],$pipes,null,$env);if(!is_resource($p)){@unlink($tmp);exit(1);}fclose($pipes[0]);$exit=proc_close($p);if($exit!==0||!filesize($tmp)){@unlink($tmp);exit(1);}chmod($tmp,0600);rename($tmp,$file);echo "Backup saved: $file\n";
