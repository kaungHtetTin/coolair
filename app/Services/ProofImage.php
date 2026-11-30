<?php
declare(strict_types=1);
namespace App\Services;

final class ProofImage
{
    public const MAX_BYTES=250000;
    public static function validate(string $bytes): array {
        if (strlen($bytes)>self::MAX_BYTES) Business::fail('Proof images must be 250 KB or less.');
        $info=@getimagesizefromstring($bytes);
        $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
        if (!$info || !isset($types[$info['mime']]) || $info[0]*$info[1]>16000000) Business::fail('Choose a valid JPEG, PNG, or WebP proof image.');
        return ['mime'=>$info['mime'],'extension'=>$types[$info['mime']]];
    }
    public static function decode(mixed $proof): array {
        if (!is_array($proof) || !is_string($proof['data']??null) || strlen($proof['data'])>334000) Business::fail('Proof images must be 250 KB or less.');
        if (!preg_match('#^data:image/(?:jpeg|png|webp);base64,(.+)$#D',$proof['data'],$matches)) Business::fail('Choose a valid JPEG, PNG, or WebP proof image.');
        $bytes=base64_decode($matches[1],true);
        if ($bytes===false) Business::fail('Choose a valid JPEG, PNG, or WebP proof image.');
        $image=self::validate($bytes);
        return $image+['bytes'=>$bytes,'filename'=>mb_substr(pathinfo(basename((string)($proof['name']??'proof')),PATHINFO_FILENAME),0,180).'.'.$image['extension']];
    }
}
