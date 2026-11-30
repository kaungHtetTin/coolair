<?php
declare(strict_types=1);
namespace App\Services;
use Mini\Database as DB;

final class InitialSuperadmin
{
    public static function seed(array $options=[]): ?array {
        return DB::transaction(function () use ($options) {
            // Initial setup only: never reset credentials or add privileged accounts on a seed rerun.
            if (DB::fetchValue('SELECT COUNT(*) FROM users')) return null;
            $username=trim((string)($options['username']??'superadmin'));
            $name=trim((string)($options['name']??'Superadmin'));
            $configured=(string)($options['password']??'');
            if ($username==='' || mb_strlen($username)>100 || $name==='' || mb_strlen($name)>100) throw new \RuntimeException('Seed Superadmin name and username must be between 1 and 100 characters.');
            if ($configured!=='' && (strlen($configured)<10 || strlen($configured)>200)) throw new \RuntimeException('Seed Superadmin password must be between 10 and 200 characters.');
            $password=$configured!==''?$configured:bin2hex(random_bytes(12));
            $id=DB::insert('users',['name'=>$name,'username'=>$username,'password'=>password_hash($password,PASSWORD_DEFAULT),'role'=>'superadmin','active'=>1]);
            Business::audit('created','user',$id,['source'=>'initial_seed','username'=>$username,'role'=>'superadmin']);
            return ['id'=>$id,'username'=>$username,'generated_password'=>$configured===''?$password:null];
        });
    }
}
