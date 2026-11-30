<?php
declare(strict_types=1);
namespace App\Services;
use Mini\Database as DB;
use Mini\Production;

final class RememberLogin
{
    private const LIFETIME=30*24*60*60;
    private static function path(): string {return rtrim(parse_url(base_url(),PHP_URL_PATH)?:'','/').'/';}
    private static function name(): string {return (string)config('app.session_name').'_remember_'.substr(hash('sha256',self::path()),0,10);}
    private static function cookie(string $value,int $expiry): void {
        setcookie(self::name(),$value,['expires'=>$expiry,'path'=>self::path(),'secure'=>Production::secureCookie($_SERVER),'httponly'=>true,'samesite'=>'Lax']);
        if ($value==='') unset($_COOKIE[self::name()]); else $_COOKIE[self::name()]=$value;
    }
    private static function parts(): ?array {
        $value=$_COOKIE[self::name()]??'';
        return is_string($value) && preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/D',$value,$match)?[$match[1],$match[2]]:null;
    }
    private static function create(int $userId,string $passwordHash,int $expiry): array {
        $selector=bin2hex(random_bytes(12));$validator=bin2hex(random_bytes(32));
        DB::insert('remember_logins',['selector'=>$selector,'user_id'=>$userId,'token_hash'=>hash('sha256',$validator),'password_fingerprint'=>hash('sha256',$passwordHash),'expires_at'=>$expiry]);
        return [$selector,$selector.':'.$validator,$expiry];
    }
    public static function forgetCurrent(): void {
        $selectors=array_filter([$_SESSION['remember_selector']??null,self::parts()[0]??null]);
        foreach (array_unique($selectors) as $selector) DB::statement('DELETE FROM remember_logins WHERE selector=?',[$selector]);
        unset($_SESSION['remember_selector']);self::cookie('',time()-3600);
    }
    public static function login(int $userId,bool $remember): void {
        self::forgetCurrent();
        if (!$remember) return;
        $token=DB::transaction(function() use($userId) {
            DB::statement('DELETE FROM remember_logins WHERE expires_at<=?',[time()]);
            $hash=DB::fetchValue('SELECT password FROM users WHERE id=? AND active=1',[$userId]);
            if (!$hash) Business::fail('Please sign in to continue.',401);
            return self::create($userId,$hash,time()+self::LIFETIME);
        });
        $_SESSION['remember_selector']=$token[0];self::cookie($token[1],$token[2]);
    }
    public static function restore(): void {
        if (!empty($_SESSION['user_id']) || !isset($_COOKIE[self::name()])) return;
        $parts=self::parts();
        if (!$parts) {self::cookie('',time()-3600);return;}
        $restored=DB::transaction(function() use($parts) {
            $saved=DB::fetch('SELECT r.*,u.password,u.active FROM remember_logins r JOIN users u ON u.id=r.user_id WHERE selector=?',[$parts[0]]);
            if (!$saved) return null;
            DB::statement('DELETE FROM remember_logins WHERE selector=?',[$parts[0]]);
            if (!$saved['active'] || $saved['expires_at']<=time() || !hash_equals($saved['token_hash'],hash('sha256',$parts[1])) || !hash_equals($saved['password_fingerprint'],hash('sha256',$saved['password']))) return null;
            return ['user_id'=>$saved['user_id'],'token'=>self::create($saved['user_id'],$saved['password'],$saved['expires_at'])];
        });
        if (!$restored) {self::cookie('',time()-3600);return;}
        session_regenerate_id(true);unset($_SESSION['_token']);
        $_SESSION['user_id']=$restored['user_id'];$_SESSION['remember_selector']=$restored['token'][0];
        self::cookie($restored['token'][1],$restored['token'][2]);
        Business::audit('remembered_sign_in','session',null);
    }
    public static function revokeUser(int $userId): void {
        DB::statement('DELETE FROM remember_logins WHERE user_id=?',[$userId]);
        if (($_SESSION['user_id']??null)===$userId) {unset($_SESSION['remember_selector']);self::cookie('',time()-3600);}
    }
}
