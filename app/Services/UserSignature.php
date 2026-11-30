<?php
declare(strict_types=1);
namespace App\Services;
use Mini\Database as DB;

final class UserSignature
{
    public static function normalize(mixed $data): string {
        if ($data===null || $data==='') return '';
        $image=ProofImage::decode(['data'=>$data,'name'=>'signature']);
        return 'data:'.$image['mime'].';base64,'.base64_encode($image['bytes']);
    }
    private static function image(string $data): ?array {
        if ($data==='') return null;
        $data=self::normalize($data);
        $size=getimagesizefromstring(base64_decode(explode(',',$data,2)[1]));
        $scale=min(44/$size[0],18/$size[1]);
        return ['src'=>$data,'width'=>round($size[0]*$scale,2),'height'=>round($size[1]*$scale,2)];
    }
    public static function forInvoice(array $job): array {
        $cashier=(string)(DB::fetchValue("SELECT signature_image FROM users WHERE role='superadmin' AND active=1 AND signature_image<>'' ORDER BY id LIMIT 1")?:'');
        $technician=(string)(DB::fetchValue("SELECT signature_image FROM users WHERE id=? AND active=1",[$job['assigned_to']])?:'');
        return ['cashier'=>self::image($cashier),'technician'=>self::image($technician)];
    }
}
