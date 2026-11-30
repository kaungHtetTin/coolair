<?php
declare(strict_types=1);
putenv('DB_PATH=:memory:');
require dirname(__DIR__).'/bootstrap/app.php';
use Mini\Database as DB;
use App\Services\InitialSuperadmin;
foreach (glob(BASE_PATH.'/migrations/*.php') as $file) foreach ((require $file)['up'] as $sql) DB::connection()->exec($sql);
function adminSeedCheck(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
function adminSeedReject(array $input): void { try {InitialSuperadmin::seed($input);}catch(RuntimeException){adminSeedCheck(DB::fetchValue('SELECT COUNT(*) FROM users')===0,'Invalid credentials cannot create an account.');return;}throw new RuntimeException('Invalid credentials accepted.'); }
adminSeedReject(['password'=>'short']);adminSeedReject(['username'=>'']);adminSeedReject(['password'=>str_repeat('a',201)]);
$created=InitialSuperadmin::seed();$user=DB::fetch('SELECT * FROM users WHERE id=?',[$created['id']]);
adminSeedCheck($user['role']==='superadmin' && $user['username']==='superadmin' && $user['active']===1,'Fresh seed creates an active Superadmin.');
adminSeedCheck(strlen($created['generated_password'])>=10 && password_verify($created['generated_password'],$user['password']),'Generated password is usable and stored as a hash.');
adminSeedCheck(InitialSuperadmin::seed(['username'=>'different','password'=>'different-password'])===null,'Rerun does not return credentials or create an extra account.');
adminSeedCheck(DB::fetchValue('SELECT password FROM users WHERE id=?',[$user['id']])===$user['password'],'Existing password is preserved.');
adminSeedCheck(!str_contains(DB::fetchValue('SELECT detail FROM audit LIMIT 1'),$created['generated_password']),'Audit never contains the generated password.');
DB::statement('DELETE FROM audit');DB::statement('DELETE FROM users');
$configured=InitialSuperadmin::seed(['name'=>'Main Administrator','username'=>'initial-admin','password'=>'PrivateSeedPassword123!']);
$user=DB::fetch('SELECT * FROM users WHERE id=?',[$configured['id']]);
adminSeedCheck($configured['generated_password']===null && $user['name']==='Main Administrator' && $user['username']==='initial-admin' && password_verify('PrivateSeedPassword123!',$user['password']),'Configured credentials are honored without disclosing the password.');
DB::statement('DELETE FROM audit');DB::statement('DELETE FROM users');
putenv('SEED_SUPERADMIN=false');ob_start();require BASE_PATH.'/database/superadmin-seed.php';$output=ob_get_clean();
adminSeedCheck($output==='' && DB::fetchValue('SELECT COUNT(*) FROM users')===0,'Seeding can be disabled.');
putenv('SEED_SUPERADMIN=true');putenv('SEED_SUPERADMIN_USERNAME=environment-admin');putenv('SEED_SUPERADMIN_PASSWORD=EnvironmentPassword123!');
ob_start();require BASE_PATH.'/database/seed.php';$output=ob_get_clean();
adminSeedCheck(str_contains($output,'environment-admin') && !str_contains($output,'EnvironmentPassword123!'),'Main seeder creates the configured account without printing its password.');
adminSeedCheck(DB::fetchValue('SELECT role FROM users')==='superadmin' && DB::fetchValue('SELECT COUNT(*) FROM catalog')===66,'Main seed includes Superadmin and catalog.');
ob_start();require BASE_PATH.'/database/seed.php';$output=ob_get_clean();
adminSeedCheck(DB::fetchValue('SELECT COUNT(*) FROM users')===1 && str_contains($output,'existing accounts preserved'),'Main seeder is idempotent.');
echo "Passed initial Superadmin seed: generated/configured credentials, password hashing and privacy, validation, optional opt-out, main seed integration and account preservation.\n";
