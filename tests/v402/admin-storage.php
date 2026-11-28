<?php
declare(strict_types=1);
namespace CoreviaV402AdminStorage;
require dirname(__DIR__,2).'/autoload.php';
use Corevia\Auth\{AdminConnections,AdminRepository};
use Corevia\Core\ConfigRepository;
use Corevia\Persistence\{DataValidation,MigrationRunner,SqlConnection};
function check(bool $condition):void{if(!$condition){throw new \RuntimeException('Admin storage acceptance failed.');}}
function rejects(callable $work):void{try{$work();}catch(\InvalidArgumentException|\LogicException){return;}throw new \RuntimeException('Expected protected operation to fail.');}
foreach(['sqlite','mysql','pgsql'] as $driver){
    $sql=AdminRepository::schema($driver);check(count($sql)===5);
    foreach($sql as $statement){check(str_contains($statement,'CREATE TABLE IF NOT EXISTS cv_admin_'));check(str_contains($statement,'ENGINE=InnoDB')===($driver==='mysql'));}
}
rejects(static fn()=>ConfigRepository::applicationFile(dirname(__DIR__,2),'../autoload.php'));
if(!class_exists(\PDO::class)||!in_array('sqlite',\PDO::getAvailableDrivers(),true)){echo "PASS explicit three-driver admin DDL and config loader bounds; SKIP SQLite storage (driver absent)\n";exit(0);}
$db=new SqlConnection(new \PDO('sqlite::memory:'));
AdminConnections::refuseExisting($db);
foreach(AdminRepository::schema() as $statement){$db->execute($statement);}
$repository=new AdminRepository($db);$repository->initialize();$repository->initialize();
check($repository->counts()['roles']===1);
rejects(static fn()=>AdminConnections::refuseExisting($db));
$repository->saveSettings(['timezone'=>'Asia/Karachi','primary'=>'#ffffff','secondary'=>'#263238','sender_email'=>'sender@example.test']);
check($repository->settings()['timezone']==='Asia/Karachi'&&$repository->settings()['sender_email']==='sender@example.test');
rejects(static fn()=>$repository->saveSettings(['primary'=>'red;@import url(https://example.invalid)']));
rejects(static fn()=>$repository->saveSettings(['smtp_password'=>'never']));

$base=dirname(__DIR__,2).'/storage/admin-storage-'.bin2hex(random_bytes(8));mkdir($base.'/config/settings',0700,true);
try{
    foreach(['mysql','pgsql'] as $driver){
        file_put_contents($base.'/config/settings/database.php','<?php return '.var_export(['default'=>$driver,'connections'=>[$driver=>['driver'=>$driver,'database'=>'fixture_only']]],true).';');
        if(in_array($driver,\PDO::getAvailableDrivers(),true)){
            $selected=AdminConnections::selection($base);
            check($selected===['metadata_driver'=>$driver,'metadata_connection'=>$driver]);
        }else{rejects(static fn()=>AdminConnections::selection($base));}
    }
}finally{unlink($base.'/config/settings/database.php');rmdir($base.'/config/settings');rmdir($base.'/config');rmdir($base);}
echo "PASS admin three-driver DDL, private SQLite initialization, unowned-schema refusal, connection selection, persistent settings and secret/config bounds\n";
